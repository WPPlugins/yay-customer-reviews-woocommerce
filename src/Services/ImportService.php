<?php
namespace YayRev\Services;

use YayRev\Models\ImportJob;
use YayRev\Repositories\ImportRepository;
use YayRev\Import\ReviewParserInterface;
use YayRev\Import\YotpoParser;
use YayRev\Import\JudgemeParser;
use YayRev\Import\GenericParser;
use YayRev\Import\CusRevParser;
use YayRev\Models\ReviewMeta;
use WP_Error;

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

            case ImportJob::SOURCE_GENERIC:
            default:
                return new GenericParser($options);
        }
    }

    /**
     * Upload and create import job
     *
     * @return ImportJob|WP_Error
     */
    public function upload(array $file, string $source, array $options = []) {
        // Validate file
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('no_file', __('No file uploaded.', 'yay-customer-reviews-woocommerce'));
        }

        // Check file type
        $mime_type = mime_content_type($file['tmp_name']);
        $allowed = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'];
        if (!in_array($mime_type, $allowed, true)) {
            return new WP_Error('invalid_type', __('Invalid file type. Please upload a CSV file.', 'yay-customer-reviews-woocommerce'));
        }

        // Create upload directory
        $upload_dir = wp_upload_dir();
        $import_dir = $upload_dir['basedir'] . '/yayrev-imports';
        if (!file_exists($import_dir)) {
            wp_mkdir_p($import_dir);
            file_put_contents($import_dir . '/.htaccess', 'deny from all');
            file_put_contents($import_dir . '/index.php', '<?php // Silence');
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
                __('CSV headers do not match expected format for this source.', 'yay-customer-reviews-woocommerce'),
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
        fgetcsv($handle);

        $count = 0;
        while (($row = fgetcsv($handle)) !== false && $count < $limit) {
            $rows[] = $row;
            $count++;
        }

        fclose($handle);

        // Auto-detect column mapping for generic source
        $detected_mapping = [];
        if ($source === ImportJob::SOURCE_GENERIC) {
            $detected_mapping = $this->detect_column_mapping($headers);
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

        // Common header name patterns for each field
        $patterns = [
            'product_id' => ['product_id', 'product id', 'productid', 'id'],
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
     * Get CSV headers from file
     */
    public function get_csv_headers(string $filepath): array {
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            return [];
        }

        $headers = fgetcsv($handle);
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
        while (fgetcsv($handle) !== false) {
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
        fgetcsv($handle);

        // Skip to offset
        for ($i = 0; $i < $offset; $i++) {
            fgetcsv($handle);
        }

        // Process batch
        $processed = $offset;
        $imported = $job->imported_count;
        $skipped = $job->skipped_count;
        $errors = $job->error_count;
        $batch_count = 0;

        while (($row = fgetcsv($handle)) !== false && $batch_count < self::BATCH_SIZE) {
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

        // Find product
        $product_id = $this->find_product($data);

        if (!$product_id) {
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
     * Find product by various identifiers
     */
    private function find_product(array $data): ?int {
        // Try SKU
        if (!empty($data['product_sku'])) {
            $product_id = wc_get_product_id_by_sku($data['product_sku']);
            if ($product_id) {
                return $product_id;
            }
        }
                
        // Try product ID
        if (!empty($data['product_id'])) {
            $product = wc_get_product((int) $data['product_id']);
            if ($product && $product->get_id()) {
                return $product->get_id();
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
        // Check by source ID
        if (!empty($data['source_id'])) {
            $existing = get_comments([
                'post_id' => $product_id,
                'type' => 'review',
                'meta_key' => '_yayrev_import_source_id',
                'meta_value' => $data['source'] . ':' . $data['source_id'],
                'count' => true,
            ]);

            if ($existing > 0) {
                return true;
            }
        }

        // Check by email + content (fuzzy)
        if (!empty($data['author_email']) && !empty($data['content'])) {
            $existing = get_comments([
                'post_id' => $product_id,
                'author_email' => $data['author_email'],
                'type' => 'review',
                'count' => true,
            ]);

            if ($existing > 0) {
                // Could do content similarity check here
                return true;
            }
        }

        return false;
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
            'comment_approved' => 1,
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

        // Import images
        if (!empty($data['images']) && $this->media_service) {
            $this->import_images($comment_id, $data['images']);
        }

        // Update product rating
        $this->update_product_rating($product_id);

        do_action('yayrev_review_imported', $comment_id, $data, $job);

        return $comment_id;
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
            $attachment_id = $this->sideload_image($url);

            if ($attachment_id) {
                $attachment_ids[] = $attachment_id;
            }
        }

        if (!empty($attachment_ids)) {
            update_comment_meta($comment_id, ReviewMeta::MEDIA_IDS, $attachment_ids);
        }
    }

    /**
     * Sideload image from URL
     */
    private function sideload_image(string $url): ?int {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // Download file
        $tmp = download_url($url, 30);

        if (is_wp_error($tmp)) {
            return null;
        }

        // Get file info
        $file_array = [
            'name' => basename(parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmp,
        ];

        // Ensure it has an extension
        if (strpos($file_array['name'], '.') === false) {
            $file_array['name'] .= '.jpg';
        }

        // Upload
        $attachment_id = media_handle_sideload($file_array, 0);

        if (is_wp_error($attachment_id)) {
            @unlink($tmp);
            return null;
        }

        return $attachment_id;
    }

    /**
     * Update product average rating
     */
    private function update_product_rating(int $product_id): void {
        $product = wc_get_product($product_id);
        if (!$product) {
            return;
        }

        // WooCommerce will recalculate on next view, but we can force it
        \WC_Comments::clear_transients($product_id);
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
