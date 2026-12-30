<?php
namespace YayRev\Services;

use YayRev\Models\ImportJob;
use YayRev\Repositories\ImportRepository;
use YayRev\Import\AbstractReviewParser;
use YayRev\Import\ReviewParserInterface;
use YayRev\Import\YotpoParser;
use YayRev\Import\JudgemeParser;
use YayRev\Import\GenericParser;
use YayRev\Import\CusRevParser;
use YayRev\Models\ReviewMeta;
use YayRev\Support\ReviewCsvSchema;
use WP_Error;
use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * ImportService - Handles review imports from various sources
 */
class ImportService {
    private ImportRepository $repository;
    private ?MediaService $media_service;

    public const HOOK_PROCESS_IMPORT = 'yayrev_process_import';
    public const BATCH_SIZE = 50;

    public function __construct(ImportRepository $repository, ?MediaService $media_service = null) {
        $this->repository = $repository;
        $this->media_service = $media_service;
    }

    /**
     * Get parser for source
     */
    public function get_parser(string $source, array $options = []): ReviewParserInterface {
        switch ($source) {
            case ImportJob::SOURCE_YOTPO:
                return new YotpoParser($options);

            case ImportJob::SOURCE_JUDGEME:
                return new JudgemeParser($options);

            case ImportJob::SOURCE_CUSREV:
                return new CusRevParser($options);

            case ImportJob::SOURCE_YAYREVIEWS:
                // Premium only — see is_yayreviews_source_available(). upload()
                // already rejects this source before a job is ever created, so
                // this branch is only reachable if Premium was deactivated
                // mid-import; fall back to a parser that fails cleanly (bad
                // mapping error) instead of a fatal "class not found". The Free
                // build strips the marked block, so it never references the class.
                return new GenericParser($options);

            case ImportJob::SOURCE_GENERIC:
            default:
                return new GenericParser($options);
        }
    }

    /**
     * Whether the "YayReviews (Another Site)" cross-site import source is
     * available. Premium-only, like Export (which produces the CSV this
     * source consumes) — enforced here server-side, not just hidden in the UI.
     */
    public function is_yayreviews_source_available(): bool {
        return class_exists('YayRev\\Premium\\Import\\YayReviewsParser');
    }

    /**
     * Upload and create import job
     *
     * @return ImportJob|WP_Error
     */
    public function upload(array $file, string $source, array $options = []) {
        if ($source === ImportJob::SOURCE_YAYREVIEWS && !$this->is_yayreviews_source_available()) {
            return new WP_Error(
                'premium_required',
                __('Importing a YayReviews CSV from another site requires YayReviews Pro.', 'yay-customer-reviews-woocommerce'),
                ['status' => 403]
            );
        }

        // Validate file
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('no_file', __('No file uploaded.', 'yay-customer-reviews-woocommerce'));
        }

        // Check file type via finfo (the fileinfo extension WP already
        // requires) rather than mime_content_type(), which depends on a
        // magic database that isn't guaranteed on every host.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowed = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'];
        if (!in_array($mime_type, $allowed, true)) {
            return new WP_Error('invalid_type', __('Invalid file type. Please upload a CSV file.', 'yay-customer-reviews-woocommerce'));
        }

        // Create upload directory
        $upload_dir = wp_upload_dir();
        $import_dir = $upload_dir['basedir'] . '/yayrev-imports';
        if (!file_exists($import_dir)) {
            wp_mkdir_p($import_dir);

            // Best-effort defense in depth (uploaded CSVs may carry reviewer
            // PII). A write failure here (permissions, read-only fs) doesn't
            // block the upload — most hosts already block direct
            // wp-content/uploads/* listing at the server level — but log it
            // so it isn't silently unnoticed.
            if (false === file_put_contents($import_dir . '/.htaccess', 'deny from all')) {
                error_log('YayReviews Import: failed to write protective .htaccess to ' . $import_dir);
            }
            if (false === file_put_contents($import_dir . '/index.php', '<?php // Silence')) {
                error_log('YayReviews Import: failed to write protective index.php to ' . $import_dir);
            }
        }

        // Move file
        $filename = 'import-' . time() . '-' . sanitize_file_name($file['name']);
        $filepath = $import_dir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            return new WP_Error('upload_failed', __('Failed to save uploaded file.', 'yay-customer-reviews-woocommerce'));
        }

        // Count rows
        $total_rows = $this->count_csv_rows($filepath);
        if ($total_rows === 0) {
            @unlink($filepath);
            return new WP_Error('empty_file', __('CSV file is empty or invalid.', 'yay-customer-reviews-woocommerce'));
        }

        // Validate headers
        $headers = $this->get_csv_headers($filepath);
        $parser = $this->get_parser($source, $options);

        if (!$parser->validate_headers($headers)) {
            @unlink($filepath);
            return new WP_Error(
                'invalid_headers',
                __('CSV headers do not match the expected format for this source. The file needs a rating column and a product SKU or slug column — product IDs are not used to match products.', 'yay-customer-reviews-woocommerce'),
                ['headers' => $headers, 'expected' => $parser->get_expected_headers()]
            );
        }

        // Create job
        $job = new ImportJob();
        $job->source = $source;
        $job->file_path = $filepath;
        $job->original_filename = $file['name'];
        $job->total_rows = $total_rows;
        $job->options = $options;
        $job->status = ImportJob::STATUS_PENDING;

        $job_id = $this->repository->create($job);

        if (!$job_id) {
            @unlink($filepath);
            return new WP_Error('create_failed', __('Failed to create import job.', 'yay-customer-reviews-woocommerce'));
        }

        $job->id = $job_id;

        // For generic imports, don't auto-schedule - user needs to set mapping first
        // Processing will start after mapping is confirmed via start_processing()
        if ($source !== ImportJob::SOURCE_GENERIC) {
            $this->schedule_processing($job_id);
        }

        return $job;
    }

    /**
     * Preview CSV data
     */
    public function preview(string $filepath, string $source, int $limit = 5): array {
        if (!file_exists($filepath)) {
            return ['error' => 'File not found'];
        }

        $headers = $this->get_csv_headers($filepath);
        $rows = [];

        $handle = fopen($filepath, 'r');
        if (!$handle) {
            return ['error' => 'Cannot open file'];
        }

        // Skip header
        ReviewCsvSchema::read_line($handle);

        $count = 0;
        while (($row = ReviewCsvSchema::read_line($handle)) !== false && $count < $limit) {
            $rows[] = $row;
            $count++;
        }

        fclose($handle);

        // Auto-detect column mapping for generic source. yayreviews reads
        // fixed column names directly (no configurable mapping), but report
        // an identity mapping anyway so the preview UI doesn't show every
        // recognized column as "unmapped".
        $detected_mapping = [];
        if ($source === ImportJob::SOURCE_GENERIC) {
            $detected_mapping = $this->detect_column_mapping($headers);
        } elseif ($source === ImportJob::SOURCE_YAYREVIEWS) {
            $detected_mapping = $this->detect_yayreviews_mapping($headers);
        } else {
            $parser = $this->get_parser($source);
            if ($parser instanceof AbstractReviewParser) {
                $detected_mapping = $parser->detect_mapping($headers);
            }
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
            'total_rows' => $this->count_csv_rows($filepath),
            'detected_mapping' => $detected_mapping,
        ];
    }

    /**
     * Auto-detect column mapping from CSV headers
     */
    private function detect_column_mapping(array $headers): array {
        $mapping = [];

        // Common header name patterns for each field. No 'product_id' entry:
        // product ID is never used to match products (see
        // ImportService::find_product()) so auto-detecting/mapping a column
        // to it would just be misleading.
        $patterns = [
            'product_sku' => ['sku', 'product_sku', 'product sku', 'productsku'],
            'product_handle' => ['handle', 'slug', 'product_handle', 'product_slug'],
            'author_name' => ['name', 'author', 'reviewer', 'author_name', 'reviewer_name', 'customer_name', 'customer', 'display_name'],
            'author_email' => ['email', 'author_email', 'reviewer_email', 'customer_email', 'mail'],
            'rating' => ['rating', 'stars', 'score', 'star_rating', 'review_score'],
            'title' => ['title', 'review_title', 'headline', 'subject'],
            'content' => ['content', 'body', 'review', 'text', 'comment', 'review_body', 'review_content', 'description'],
            'date' => ['date', 'created_at', 'review_date', 'created', 'timestamp', 'datetime'],
            'verified' => ['verified', 'verified_purchase', 'verified_buyer', 'is_verified'],
            'images' => ['images', 'image_urls', 'photos', 'attachments'],
        ];

        $headers_lower = array_map('strtolower', $headers);

        foreach ($patterns as $field => $possible_names) {
            foreach ($possible_names as $pattern) {
                $index = array_search($pattern, $headers_lower, true);
                if ($index !== false) {
                    $mapping[$field] = $headers[$index];
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Identity mapping for the yayreviews source: every canonical
     * ReviewCsvSchema column that's actually present in the header row maps
     * to itself. Matched case-insensitively, mirroring
     * YayReviewsParser::validate_headers()/get_value() so this reports the
     * same columns the parser will actually read.
     */
    private function detect_yayreviews_mapping(array $headers): array {
        $mapping = [];
        $headers_lower = array_map('strtolower', array_map('trim', $headers));

        foreach (ReviewCsvSchema::COLUMNS as $column) {
            $index = array_search($column, $headers_lower, true);
            if ($index !== false) {
                $mapping[$column] = $headers[$index];
            }
        }

        return $mapping;
    }

    /**
     * Get CSV headers from file
     */
    public function get_csv_headers(string $filepath): array {
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            return [];
        }

        $headers = ReviewCsvSchema::read_line($handle);
        fclose($handle);

        return is_array($headers) ? $headers : [];
    }

    /**
     * Count CSV rows (excluding header)
     */
    private function count_csv_rows(string $filepath): int {
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            return 0;
        }

        $count = 0;
        while (ReviewCsvSchema::read_line($handle) !== false) {
            $count++;
        }

        fclose($handle);

        // Subtract header row
        return max(0, $count - 1);
    }

    /**
     * Process import job (batch)
     */
    public function process(int $job_id, int $offset = 0): array {
        $job = $this->repository->find($job_id);

        if (!$job) {
            return ['error' => 'Job not found'];
        }

        if (!$job->can_process()) {
            return ['error' => 'Job cannot be processed', 'status' => $job->status];
        }

        // Mark as started if first batch
        if ($offset === 0) {
            $this->repository->mark_started($job_id);
        }

        $filepath = $job->file_path;
        if (!file_exists($filepath)) {
            $this->repository->mark_failed($job_id, 'Import file not found');
            return ['error' => 'File not found'];
        }

        // Get parser
        $parser = $this->get_parser($job->source, $job->options);
        $headers = $this->get_csv_headers($filepath);

        // For GenericParser, validate mapping before processing
        if ($parser instanceof GenericParser && $offset === 0) {
            $mapping_valid = $parser->validate_mapping($headers);
            if ($mapping_valid !== true) {
                $error_msg = is_string($mapping_valid) ? $mapping_valid : __('Invalid column mapping.', 'yay-customer-reviews-woocommerce');
                $this->repository->mark_failed($job_id, $error_msg);
                return ['error' => $error_msg];
            }
        }

        // Open file and skip to offset
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            $this->repository->mark_failed($job_id, 'Cannot open file');
            return ['error' => 'Cannot open file'];
        }

        // Skip header
        ReviewCsvSchema::read_line($handle);

        // Skip to offset
        for ($i = 0; $i < $offset; $i++) {
            ReviewCsvSchema::read_line($handle);
        }

        // Process batch
        $processed = $offset;
        $imported = $job->imported_count;
        $skipped = $job->skipped_count;
        $errors = $job->error_count;
        $batch_count = 0;

        while (($row = ReviewCsvSchema::read_line($handle)) !== false && $batch_count < self::BATCH_SIZE) {
            $processed++;
            $batch_count++;

            try {
                $result = $this->import_row($parser, $row, $headers, $job);

                if ($result === true) {
                    $imported++;
                } elseif ($result === false) {
                    $skipped++;
                } else {
                    // Error string returned
                    $job->add_error($processed, $result);
                    $errors++;
                }
            } catch (\Exception $e) {
                $job->add_error($processed, $e->getMessage());
                $errors++;
            }
        }

        fclose($handle);

        // Update progress
        $job->processed_rows = $processed;
        $job->imported_count = $imported;
        $job->skipped_count = $skipped;
        $job->error_count = $errors;

        $this->repository->update($job);

        // Check if complete
        $is_complete = $processed >= $job->total_rows;

        if ($is_complete) {
            $this->repository->mark_completed($job_id);
            Cache::flush();
            do_action('yayrev_import_completed', $job);
        } else {
            // Schedule next batch
            $this->schedule_processing($job_id, $processed);
        }

        return [
            'job_id' => $job_id,
            'processed' => $processed,
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'total_rows' => $job->total_rows,
            'progress' => $job->get_progress(),
            'is_complete' => $is_complete,
        ];
    }

    /**
     * Import a single row
     *
     * @return bool|string True=imported, False=skipped, String=error
     */
    private function import_row(ReviewParserInterface $parser, array $row, array $headers, ImportJob $job) {
        // Parse row
        $data = $parser->parse_row($row, $headers);

        if (!$data) {
            return false; // Skip invalid rows
        }

        // Store reviews are a Premium-only data model (custom tables); the
        // core service never touches those tables directly, it just enforces
        // the Lite/Pro boundary and hands off to Premium via a filter.
        if (($data['review_type'] ?? 'product') === 'store') {
            return $this->import_store_review_row($data, $job);
        }

        // Find product
        $product_id = $this->find_product($data);

        if (!$product_id) {
            // A row that only carried a numeric product_id (no SKU/handle)
            // never had a chance — find_product() doesn't match on it. Say
            // so explicitly rather than a generic "not found".
            if (empty($data['product_sku']) && empty($data['product_handle']) && !empty($data['product_id'])) {
                return __('Row skipped: Product ID is not used to match products (it isn\'t reliable across sites or re-imports) — provide a Product SKU or slug instead.', 'yay-customer-reviews-woocommerce');
            }
            return 'Product not found';
        }

        // Check for duplicate
        if ($this->is_duplicate($product_id, $data)) {
            return false; // Skip duplicates
        }

        // Resolve parent review (if this row is a reply)
        if (!empty($data['parent_source_id']) && $data['parent_source_id'] !== '0') {
            $parent_comment_id = $this->resolve_parent_comment_id($job, $data);
            if (!$parent_comment_id) {
                return false; // Skip reply if parent not found
            }
            $data['comment_parent'] = $parent_comment_id;
        }

        // Create review
        $review_id = $this->create_review($product_id, $data, $job);

        if (!$review_id) {
            return 'Failed to create review';
        }

        // Map source review ID to new comment ID for later replies
        $this->store_source_review_mapping($job, $data['source_id'] ?? '', $review_id);

        return true;
    }

    /**
     * Import a store-review row (Premium only).
     *
     * Enforced server-side, not just hidden in the UI: on a Lite install
     * (or if the row somehow reaches here without a matching handler) this
     * is reported as a row-level error rather than silently dropped or
     * fatal-erroring the whole batch.
     *
     * @return bool|string True=imported, False=skipped (duplicate), String=error
     */
    private function import_store_review_row(array $data, ImportJob $job) {
        if (!class_exists('YayRev\\Premium\\StoreReviews\\Repositories\\StoreReviewRepository')) {
            return __('Store review import requires YayReviews Pro.', 'yay-customer-reviews-woocommerce');
        }

        $result = apply_filters('yayrev_import_store_review_row', null, $data, $job);

        if ($result === null) {
            return __('Store review import is not available.', 'yay-customer-reviews-woocommerce');
        }

        return $result;
    }

    /**
     * Resolve parent comment ID for reply
     */
    private function resolve_parent_comment_id(ImportJob $job, array $data): ?int {
        $parent_source_id = trim((string) ($data['parent_source_id'] ?? ''));
        if ($parent_source_id === '' || $parent_source_id === '0') {
            return null;
        }

        $map = $this->get_source_review_map($job);
        if (isset($map[$parent_source_id])) {
            return (int) $map[$parent_source_id];
        }

        return null;
    }

    /**
     * Get the source review ID map from job options.
     */
    private function get_source_review_map(ImportJob $job): array {
        $map = $job->options['source_review_map'] ?? [];
        return is_array($map) ? $map : [];
    }

    /**
     * Store a source review ID -> comment ID.
     */
    private function store_source_review_mapping(ImportJob $job, string $source_id, int $comment_id): void {
        $source_id = trim($source_id);
        if ($source_id === '') {
            return;
        }

        $map = $this->get_source_review_map($job);
        $map[$source_id] = $comment_id;
        $job->options['source_review_map'] = $map;
    }

    /**
     * Find product by SKU or slug/handle.
     *
     * Deliberately does NOT match on a numeric product ID, for any import
     * source. A product ID is only ever meaningful on the site it came
     * from — it's an autoincrement value that commonly collides with a
     * completely unrelated product on any other site (including "the same
     * site, re-imported later" once products have been re-created). SKU and
     * slug are actual business identifiers; a bare numeric ID isn't safe to
     * trust for matching under any import source, cross-site or not.
     * Each parser's validate_headers() enforces this at upload time, so a
     * product_id-only file is rejected up front rather than row by row.
     */
    private function find_product(array $data): ?int {
        // Try SKU
        if (!empty($data['product_sku'])) {
            $product_id = wc_get_product_id_by_sku($data['product_sku']);
            if ($product_id) {
                return $product_id;
            }
        }

        // Try handle/slug
        if (!empty($data['product_handle'])) {
            $product = get_page_by_path($data['product_handle'], OBJECT, 'product');
            if ($product) {
                return $product->ID;
            }
        }

        return null;
    }

    /**
     * Check for duplicate review
     */
    private function is_duplicate(int $product_id, array $data): bool {
        // 'any' (not the default approved|hold): the YayReviews export
        // includes spam/trash reviews, so a re-import must see them here or
        // it recreates them every run.
        // Check by source ID
        if (!empty($data['source_id'])) {
            $existing = get_comments([
                'post_id' => $product_id,
                'type' => 'review',
                'status' => 'any',
                'meta_key' => '_yayrev_import_source_id',
                'meta_value' => $data['source'] . ':' . $data['source_id'],
                'count' => true,
            ]);

            if ($existing > 0) {
                return true;
            }
        }

        // Check by email + content. Product+email alone is NOT enough: the
        // same reviewer commonly leaves several distinct reviews on the same
        // product (different orders, or — as seen importing a real
        // cross-site export — a single admin/QA account authoring most of a
        // catalog's reviews). Without a content comparison this treated
        // every review after the first from that email on that product as a
        // duplicate, silently dropping genuinely distinct reviews.
        if (!empty($data['author_email']) && !empty($data['content'])) {
            $existing = get_comments([
                'post_id' => $product_id,
                'author_email' => $data['author_email'],
                'type' => 'review',
                'status' => 'any',
            ]);

            $normalized_new = $this->normalize_whitespace($data['content']);
            foreach ($existing as $comment) {
                if ($this->normalize_whitespace($comment->comment_content) === $normalized_new) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Collapse all whitespace (including tabs/newlines, not just leading and
     * trailing spaces) to single spaces before comparing review content for
     * duplicates — a plain trim() lets "same text, different line breaks"
     * slip past as a false negative.
     */
    private function normalize_whitespace(string $value): string {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Create WooCommerce review
     */
    private function create_review(int $product_id, array $data, ImportJob $job): int {
        $comment_data = [
            'comment_post_ID' => $product_id,
            'comment_author' => $data['author_name'] ?: __('Anonymous', 'yay-customer-reviews-woocommerce'),
            'comment_author_email' => $data['author_email'] ?: '',
            'comment_content' => $data['content'] ?: '',
            'comment_date' => $data['date'] ?: current_time('mysql'),
            'comment_date_gmt' => $data['date'] ? get_gmt_from_date($data['date']) : current_time('mysql', true),
            // Only sources that set 'status' (currently YayReviewsParser) change
            // approval away from the historical always-approved default, so
            // other parsers (Yotpo/Judge.me/CusRev/Generic) keep their exact
            // prior behavior.
            'comment_approved' => isset($data['status']) ? $this->status_to_approval($data['status']) : 1,
            'comment_type' => 'review',
        ];

        // Set comment parent for reply reviews
        if (!empty($data['comment_parent'])) {
            $comment_data['comment_parent'] = (int) $data['comment_parent'];
        }

        // Insert comment
        $comment_id = wp_insert_comment($comment_data);

        if (!$comment_id) {
            return 0;
        }

        // Add rating
        update_comment_meta($comment_id, 'rating', $data['rating']);

        // Add verified status
        if ($data['verified']) {
            update_comment_meta($comment_id, 'verified', 1);
        }

        // Add title
        if (!empty($data['title'])) {
            update_comment_meta($comment_id, '_yayrev_title', $data['title']);
        }

        // Track import source
        update_comment_meta($comment_id, '_yayrev_imported', 1);
        update_comment_meta($comment_id, '_yayrev_import_source', $data['source']);
        update_comment_meta($comment_id, '_yayrev_import_job', $job->id);

        if (!empty($data['source_id'])) {
            update_comment_meta($comment_id, '_yayrev_import_source_id', $data['source'] . ':' . $data['source_id']);
        }

        // Import images and videos (both are sideloaded into the same
        // attachment-ID meta; type is derived from the mime at render time)
        $media_urls = array_merge($data['images'] ?? [], $data['videos'] ?? []);
        if (!empty($media_urls) && $this->media_service) {
            $this->import_images($comment_id, $media_urls);
        }

        // Helpful vote counters. Score (yes - no) is what "most helpful"
        // sorting and badge auto-assignment read, and helpful_votes is the
        // legacy key — mirror VoteService::recalculate_counters() so an
        // imported review ranks like a native one. Caveat: the votes table
        // is the source of truth, so the first real vote on this review
        // recalculates from it and replaces these imported numbers.
        if (isset($data['helpful_yes']) || isset($data['helpful_no'])) {
            $helpful_yes = (int) ($data['helpful_yes'] ?? 0);
            $helpful_no = (int) ($data['helpful_no'] ?? 0);
            $meta = ReviewMeta::for_review($comment_id);
            $meta->set_helpful_yes($helpful_yes);
            $meta->set_helpful_no($helpful_no);
            $meta->set_helpful_score($helpful_yes - $helpful_no);
            $meta->set_helpful_votes($helpful_yes);
        }

        // Re-attach badges by slug (Premium only; no-op on Lite or when the
        // CSV carries no badges)
        if (!empty($data['badges'])) {
            $this->assign_badges_by_slug($comment_id, $data['badges'], 'product');
        }

        // Re-create reply thread (store/admin replies only — see
        // import_replies() — safe to recreate since they're never
        // customer-authored)
        if (!empty($data['replies'])) {
            $this->import_replies($comment_id, $product_id, $data['replies']);
        }

        // Update product rating
        $this->update_product_rating($product_id);

        do_action('yayrev_review_imported', $comment_id, $data, $job);

        return $comment_id;
    }

    /**
     * Map an export `status` value to a wp_insert_comment comment_approved value.
     */
    private function status_to_approval(string $status) {
        $map = [
            'approve' => 1,
            'approved' => 1,
            'pending' => 0,
            'spam' => 'spam',
            'trash' => 'trash',
        ];

        return $map[strtolower($status)] ?? 1;
    }

    /**
     * Assign badges to an imported review by slug (Premium only: the Free
     * build strips the marked block, leaving a no-op; the class_exists guard
     * covers Pro with the Premium module unavailable).
     */
    private function assign_badges_by_slug(int $review_id, array $slugs, string $review_type): void {
        }

    /**
     * Re-create the reply thread on an imported product review.
     *
     * Safe to recreate (unlike the review's own author) because replies are
     * never customer-authored — ReviewReplyService::create_reply() gates
     * replying to `yayrev_manage_reviews` and always sets the reply's author to
     * the site itself (comment_author = get_bloginfo('name')). We do the
     * same here rather than keeping `$reply['author']` (the *source* site's
     * store name from the CSV) — a recreated reply should read as coming
     * from whoever owns *this* site, matching how a fresh reply written here
     * would look, not the site the CSV was exported from.
     */
    private function import_replies(int $review_id, int $product_id, array $replies): void {
        $reply_author = get_bloginfo('name');
        $reply_email = get_option('woocommerce_email_from_address', get_option('admin_email'));

        foreach ($replies as $reply) {
            $content = trim((string) ($reply['content'] ?? ''));
            if ($content === '') {
                continue;
            }

            $date_gmt = !empty($reply['date']) ? $reply['date'] : current_time('mysql', true);

            wp_insert_comment([
                'comment_post_ID' => $product_id,
                'comment_parent' => $review_id,
                'comment_author' => $reply_author,
                'comment_author_email' => $reply_email,
                'comment_content' => $content,
                'comment_date' => get_date_from_gmt($date_gmt),
                'comment_date_gmt' => $date_gmt,
                'comment_type' => 'review', // Keep as review for proper threading (matches ReviewReplyService)
                'comment_approved' => 1,
            ]);
        }
    }

    /**
     * Import images from URLs
     */
    private function import_images(int $comment_id, array $image_urls): void {
        if (!$this->media_service || empty($image_urls)) {
            return;
        }

        $attachment_ids = [];

        foreach ($image_urls as $url) {
            if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            // Download and attach image
            $attachment_id = \YayRev\Support\MediaSideloader::sideload_from_url($url);

            if ($attachment_id) {
                $attachment_ids[] = $attachment_id;
            }
        }

        if (!empty($attachment_ids)) {
            update_comment_meta($comment_id, ReviewMeta::MEDIA_IDS, $attachment_ids);
        }
    }

    /**
     * Update product average rating
     */
    private function update_product_rating(int $product_id): void {
        $product = wc_get_product($product_id);
        if (!$product) {
            return;
        }

        // WooCommerce recounts the rating on wp_update_comment_count.
        wp_update_comment_count_now($product_id);
    }

    /**
     * Schedule background processing
     */
    private function schedule_processing(int $job_id, int $offset = 0): void {
        if (!function_exists('as_schedule_single_action')) {
            return;
        }

        as_schedule_single_action(
            time() + 5, // Small delay
            self::HOOK_PROCESS_IMPORT,
            [
                'job_id' => $job_id,
                'offset' => $offset,
            ],
            'yayrev'
        );
    }

    /**
     * Start processing for a pending job (used for generic imports after mapping is set)
     *
     * @return true|string True on success, error message on failure
     */
    public function start_processing(int $job_id) {
        $job = $this->repository->find($job_id);

        if (!$job) {
            return __('Import job not found.', 'yay-customer-reviews-woocommerce');
        }

        if ($job->status !== ImportJob::STATUS_PENDING) {
            return __('Job has already been started or completed.', 'yay-customer-reviews-woocommerce');
        }

        // For generic imports, validate mapping before starting
        if ($job->source === ImportJob::SOURCE_GENERIC) {
            $parser = $this->get_parser($job->source, $job->options);
            $headers = $this->get_csv_headers($job->file_path);
            $mapping_valid = $parser->validate_mapping($headers);

            if ($mapping_valid !== true) {
                return is_string($mapping_valid) ? $mapping_valid : __('Invalid column mapping.', 'yay-customer-reviews-woocommerce');
            }
        }

        // Schedule background processing
        $this->schedule_processing($job_id);

        return true;
    }

    /**
     * Cancel import job
     */
    public function cancel(int $job_id): bool {
        $job = $this->repository->find($job_id);

        if (!$job) {
            return false;
        }

        if ($job->is_complete()) {
            return false;
        }

        // Unschedule pending actions
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::HOOK_PROCESS_IMPORT, ['job_id' => $job_id], 'yayrev');
        }

        return $this->repository->mark_cancelled($job_id);
    }

    /**
     * Get import statistics
     */
    public function get_stats(): array {
        return $this->repository->get_stats();
    }
}
