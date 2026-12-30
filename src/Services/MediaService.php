<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\ReviewMeta;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * MediaService - Handle review media uploads
 */
class MediaService {
    private SettingsInterface $settings;
    private ?ReviewDisplayService $display_service = null;
    private ?RatingTypeService $rating_type_service = null;

    // Attachment meta keys
    public const META_REVIEW_ID = '_yayrev_review_id';
    public const META_UPLOAD_FLAG = '_yayrev_upload';

    public function __construct(
        SettingsInterface $settings,
        ?ReviewDisplayService $display_service = null,
        ?RatingTypeService $rating_type_service = null
    ) {
        $this->settings = $settings;
        $this->display_service = $display_service ?? new ReviewDisplayService($settings);
        $this->rating_type_service = $rating_type_service ?? new RatingTypeService($settings);
    }

    /**
     * Check if media upload is enabled
     */
    public function is_enabled(): bool {
        return (bool) $this->settings->get('media.enable_media_uploads', true);
    }

    /**
     * Get allowed media types setting
     */
    public function get_allowed_types(): string {
        return (string) $this->settings->get('media.allowed_types', 'both');
    }

    /**
     * Check if images are allowed
     */
    public function is_image_allowed(): bool {
        $allowed = $this->get_allowed_types();
        return $allowed === 'image' || $allowed === 'both';
    }

    /**
     * Check if videos are allowed
     */
    public function is_video_allowed(): bool {
        $allowed = $this->get_allowed_types();
        return $allowed === 'video' || $allowed === 'both';
    }

    /**
     * Get image settings
     */
    public function get_image_settings(): array {
        $max_size = (int) $this->settings->get('media.image_max_size', 5);
        return [
            'max_size_mb' => $max_size,
            'max_size_bytes' => $max_size * 1024 * 1024,
            'allowed_extensions' => (array) $this->settings->get('media.image_allowed_extensions', ['jpg', 'jpeg', 'png', 'gif', 'webp']),
            'max_count' => (int) $this->settings->get('media.image_max_count', 5),
        ];
    }

    /**
     * Get video settings
     */
    public function get_video_settings(): array {
        $max_size = (int) $this->settings->get('media.video_max_size', 50);
        return [
            'max_size_mb' => $max_size,
            'max_size_bytes' => $max_size * 1024 * 1024,
            'allowed_extensions' => (array) $this->settings->get('media.video_allowed_extensions', ['mp4', 'webm', 'mov']),
            'max_count' => (int) $this->settings->get('media.video_max_count', 2),
            'max_duration_seconds' => (int) $this->settings->get('media.video_max_duration', 60),
        ];
    }

    /**
     * Get all allowed extensions
     */
    public function get_allowed_extensions(): array {
        $extensions = [];

        if ($this->is_image_allowed()) {
            $extensions = array_merge($extensions, $this->get_image_settings()['allowed_extensions']);
        }

        if ($this->is_video_allowed()) {
            $extensions = array_merge($extensions, $this->get_video_settings()['allowed_extensions']);
        }

        return $extensions;
    }

    /**
     * Get accept attribute for file input
     */
    public function get_accept_attribute(): string {
        $accepts = [];

        if ($this->is_image_allowed()) {
            $accepts[] = 'image/*';
        }

        if ($this->is_video_allowed()) {
            $accepts[] = 'video/*';
        }

        return implode(',', $accepts);
    }

    /**
     * Get max file count
     */
    public function get_max_file_count(): int {
        $count = 0;

        if ($this->is_image_allowed()) {
            $count += $this->get_image_settings()['max_count'];
        }

        if ($this->is_video_allowed()) {
            $count += $this->get_video_settings()['max_count'];
        }

        return $count;
    }

    /**
     * Validate uploaded files
     *
     * @return true|WP_Error
     */
    public function validate_files(array $files) {
        if (!$this->is_enabled()) {
            return new WP_Error('media_disabled', __('Media upload is disabled.', 'yay-customer-reviews-woocommerce'));
        }

        $image_settings = $this->get_image_settings();
        $video_settings = $this->get_video_settings();

        $image_count = 0;
        $video_count = 0;
        $errors = new WP_Error();

        foreach ($files as $file) {
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $is_image = in_array($extension, $image_settings['allowed_extensions'], true);
            $is_video = in_array($extension, $video_settings['allowed_extensions'], true);

            // Check extension
            if (!$is_image && !$is_video) {
                $errors->add(
                    'invalid_extension',
                    sprintf(__('File type "%s" is not allowed.', 'yay-customer-reviews-woocommerce'), $extension)
                );
                continue;
            }

            // Check image
            if ($is_image) {
                if (!$this->is_image_allowed()) {
                    $errors->add('images_not_allowed', __('Image uploads are not allowed.', 'yay-customer-reviews-woocommerce'));
                    continue;
                }

                $image_count++;

                if ($image_count > $image_settings['max_count']) {
                    $errors->add(
                        'too_many_images',
                        sprintf(__('Maximum %d images allowed.', 'yay-customer-reviews-woocommerce'), $image_settings['max_count'])
                    );
                }

                if ($file['size'] > $image_settings['max_size_bytes']) {
                    $errors->add(
                        'image_too_large',
                        sprintf(__('Image "%s" exceeds %dMB limit.', 'yay-customer-reviews-woocommerce'), $file['name'], $image_settings['max_size_mb'])
                    );
                }
            }

            // Check video
            if ($is_video) {
                if (!$this->is_video_allowed()) {
                    $errors->add('videos_not_allowed', __('Video uploads are not allowed.', 'yay-customer-reviews-woocommerce'));
                    continue;
                }

                $video_count++;

                if ($video_count > $video_settings['max_count']) {
                    $errors->add(
                        'too_many_videos',
                        sprintf(__('Maximum %d videos allowed.', 'yay-customer-reviews-woocommerce'), $video_settings['max_count'])
                    );
                }

                if ($file['size'] > $video_settings['max_size_bytes']) {
                    $errors->add(
                        'video_too_large',
                        sprintf(__('Video "%s" exceeds %dMB limit.', 'yay-customer-reviews-woocommerce'), $file['name'], $video_settings['max_size_mb'])
                    );
                }
            }
        }

        if ($errors->has_errors()) {
            return $errors;
        }

        return true;
    }

    /**
     * Handle file uploads for a review
     *
     * @return array|WP_Error Array of attachment IDs or WP_Error
     */
    public function handle_upload(int $review_id, array $files) {
        if (!$this->is_enabled()) {
            return new WP_Error('media_disabled', __('Media upload is disabled.', 'yay-customer-reviews-woocommerce'));
        }

        // Validate files
        $validation = $this->validate_files($files);
        if (is_wp_error($validation)) {
            return $validation;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_ids = [];
        $comment = get_comment($review_id);
        $product_id = $comment ? $comment->comment_post_ID : 0;

        foreach ($files as $key => $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                continue;
            }

            // Prepare file array for wp_handle_upload
            $upload_overrides = [
                'test_form' => false,
                'mimes' => $this->get_allowed_mime_types(),
            ];

            $uploaded = \YayRev\Support\UploadFolder::run(static function () use ($file, $upload_overrides) {
                return wp_handle_upload($file, $upload_overrides);
            });

            if (isset($uploaded['error'])) {
                continue;
            }

            // Create attachment
            $attachment_data = [
                'post_mime_type' => $uploaded['type'],
                'post_title' => sanitize_file_name(pathinfo($file['name'], PATHINFO_FILENAME)),
                'post_content' => '',
                'post_status' => 'inherit',
                'post_parent' => $product_id,
            ];

            $attachment_id = wp_insert_attachment($attachment_data, $uploaded['file'], $product_id);

            if (is_wp_error($attachment_id)) {
                continue;
            }

            // Generate metadata
            $metadata = wp_generate_attachment_metadata($attachment_id, $uploaded['file']);
            wp_update_attachment_metadata($attachment_id, $metadata);

            // Set YayRev meta
            update_post_meta($attachment_id, self::META_REVIEW_ID, $review_id);
            update_post_meta($attachment_id, self::META_UPLOAD_FLAG, true);

            $attachment_ids[] = $attachment_id;
        }

        // Link to review
        if (!empty($attachment_ids)) {
            $meta = ReviewMeta::for_review($review_id);
            $existing_ids = $meta->get_media_ids();
            $all_ids = array_merge($existing_ids, $attachment_ids);
            $meta->set_media_ids($all_ids);

            do_action('yayrev_after_media_upload', $attachment_ids, $review_id);
        }

        return $attachment_ids;
    }

    /**
     * Get allowed MIME types
     */
    public function get_allowed_mime_types(): array {
        $mimes = [];

        if ($this->is_image_allowed()) {
            foreach ($this->get_image_settings()['allowed_extensions'] as $ext) {
                $mimes[$ext] = $this->get_mime_type($ext);
            }
        }

        if ($this->is_video_allowed()) {
            foreach ($this->get_video_settings()['allowed_extensions'] as $ext) {
                $mimes[$ext] = $this->get_mime_type($ext);
            }
        }

        return apply_filters('yayrev_allowed_mime_types', $mimes);
    }

    /**
     * Get MIME type for extension
     */
    private function get_mime_type(string $extension): string {
        $types = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
        ];

        return $types[$extension] ?? 'application/octet-stream';
    }

    /**
     * Get media for a review
     */
    public function get_review_media(int $review_id, bool $include_review_data = false): array {
        $meta = ReviewMeta::for_review($review_id);
        $ids = $meta->get_media_ids();

        if (empty($ids)) {
            return [];
        }

        // Get review data if needed
        $review_data = null;
        if ($include_review_data) {
            $review_data = $this->get_review_data($review_id);
        }

        $media = [];

        foreach ($ids as $id) {
            $attachment = get_post($id);
            if (!$attachment || $attachment->post_type !== 'attachment') {
                continue;
            }

            $type = wp_attachment_is('video', $id) ? 'video' : 'image';

            $item = [
                'id' => $id,
                'type' => $type,
                'url' => wp_get_attachment_url($id),
                'thumbnail' => $type === 'image'
                    ? wp_get_attachment_image_url($id, 'thumbnail')
                    : $this->get_video_thumbnail($id),
                'full' => $type === 'image'
                    ? wp_get_attachment_image_url($id, 'full')
                    : wp_get_attachment_url($id),
                'alt' => get_post_meta($id, '_wp_attachment_image_alt', true),
            ];

            if ($include_review_data && $review_data) {
                $item['review'] = $review_data;
            }

            $media[] = $item;
        }

        return $media;
    }

    /**
     * Get review data for gallery display (formatted according to display settings)
     */
    public function get_review_data(int $review_id): ?array {
        $comment = get_comment($review_id);
        if (!$comment) {
            return null;
        }

        $rating = get_comment_meta($review_id, 'rating', true);
        $title = get_comment_meta($review_id, ReviewMeta::TITLE, true);
        $is_verified = get_comment_meta($review_id, 'verified', true);
        $variation_attributes = $this->settings->get('general.show_purchased_option', true) ? get_comment_meta($review_id, ReviewMeta::PURCHASE_ATTRIBUTES_LABEL, true) : '';

        // Get review badges
        $badges = [];
        // Format author name according to display settings (handles anonymous, name format)
        $formatted_author = $this->display_service->get_review_display_name($review_id);

        // Add review count if enabled
        $review_count = '';
        if ($this->display_service->should_show_review_count()) {
            $count = $this->display_service->get_reviewer_review_count($comment->comment_author_email);
            if ($count > 0) {
                $review_count = $this->display_service->format_review_count($count);
            }
        }

        // Format avatar (gravatar vs initials)
        $avatar = yayrev_avatar_data([
            'email'     => $comment->comment_author_email,
            'name'      => $formatted_author,
            'size'      => 48,
            'style'     => $this->display_service->get_avatar_style(),
            'color_key' => (string) $comment->comment_author,
            'anonymous' => $this->display_service->is_review_anonymous((int) $review_id),
        ]);

        // Format date according to settings
        $formatted_date = $this->format_review_date($comment->comment_date_gmt);

        // Get custom rating type for this product
        $product_id = (int) $comment->comment_post_ID;
        $rating_type = $this->rating_type_service->get_for_product($product_id);
        $rating_type_data = $this->rating_type_service->get_lightbox_payload($rating_type, (int) $rating);

        // Store replies, oldest first
        $replies_data = $this->get_store_replies_data($review_id);

        return [
            'id' => $review_id,
            'author' => $formatted_author,
            'reviewCount' => $review_count,
            'avatar' => $avatar,
            'date' => $formatted_date,
            // Localizable markup for the gallery lightbox (browser-timezone
            // rewrite via time-localizer.js); 'date' kept as plain fallback.
            'dateHtml' => yayrev_time_tag($comment->comment_date_gmt, ['text' => $formatted_date]),
            'rating' => $rating,
            'ratingType' => $rating_type_data,
            'title' => $title ?: '',
            'content' => $comment->comment_content,
            'verified' => (bool) $is_verified,
            'badges' => $badges,
            'replies' => $replies_data,
            'variationAttributes' => (string) $variation_attributes,
        ];
    }

    /**
     * Store replies for the lightbox, oldest first: the same data the product
     * page's reply cards show (review-display/store-reply.php).
     *
     * @return array<int, array{id: int, author: string, content: string, date: string, dateHtml: string}>
     */
    private function get_store_replies_data(int $review_id): array {
        $replies = get_comments([
            'parent' => $review_id,
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'ASC',
        ]);

        return array_map(function ($reply) {
            return [
                'id' => (int) $reply->comment_ID,
                'author' => $reply->comment_author,
                'content' => wp_kses_post($reply->comment_content),
                'date' => $this->format_review_date($reply->comment_date_gmt),
                'dateHtml' => yayrev_time_tag($reply->comment_date_gmt),
            ];
        }, $replies);
    }

    /**
     * Format review date based on display settings
     */
    private function format_review_date(string $date): string {
        $date_format = $this->settings->get('display.date_format', 'relative');

        return yayrev_format_date($date, $date_format);
    }

    /**
     * Get video thumbnail (poster frame)
     */
    private function get_video_thumbnail(int $attachment_id): string {
        // Check for custom thumbnail
        $thumbnail_id = get_post_meta($attachment_id, '_thumbnail_id', true);
        if ($thumbnail_id) {
            return wp_get_attachment_image_url($thumbnail_id, 'thumbnail');
        }

        // Return empty string - browser will extract thumbnail via Canvas API
        return '';
    }

    /**
     * Delete media for a review
     */
    public function delete_review_media(int $review_id, array $attachment_ids = []): bool {
        $meta = ReviewMeta::for_review($review_id);
        $current_ids = $meta->get_media_ids();

        // If no specific IDs, delete all
        if (empty($attachment_ids)) {
            $attachment_ids = $current_ids;
        }

        foreach ($attachment_ids as $id) {
            // Verify this attachment belongs to this review
            $stored_review_id = get_post_meta($id, self::META_REVIEW_ID, true);
            if ((int) $stored_review_id !== $review_id) {
                continue;
            }

            wp_delete_attachment($id, true);
            do_action('yayrev_media_deleted', $id);
        }

        // Update review meta
        $remaining_ids = array_diff($current_ids, $attachment_ids);
        $meta->set_media_ids(array_values($remaining_ids));

        return true;
    }

    /**
     * Get all media for a product (from all reviews)
     *
     * @param int $min_rating Only reviews rated at least this (0 = all).
     * @param int $rating     Only reviews rated exactly this (0 = all).
     */
    public function get_product_media(int $product_id, int $limit = 0, bool $include_review_data = true, int $min_rating = 0, int $rating = 0): array {
        global $wpdb;

        // product_id = 0 aggregates media across ALL products (all-reviews widget).
        $args          = [ReviewMeta::MEDIA_IDS];
        $product_where = '';
        if ($product_id > 0) {
            $product_where = ' AND c.comment_post_ID = %d';
            $args[]        = $product_id;
        }

        $rating_join  = '';
        $rating_where = '';
        if ($min_rating > 0 || $rating > 0) {
            $rating_join = "INNER JOIN {$wpdb->commentmeta} rm ON c.comment_ID = rm.comment_id AND rm.meta_key = 'rating'";
        }
        if ($min_rating > 0) {
            $rating_where .= ' AND CAST(rm.meta_value AS UNSIGNED) >= %d';
            $args[]        = $min_rating;
        }
        if ($rating > 0) {
            $rating_where .= ' AND CAST(rm.meta_value AS UNSIGNED) = %d';
            $args[]        = $rating;
        }

        $sql = "SELECT DISTINCT c.comment_ID, c.comment_post_ID
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            {$rating_join}
            WHERE c.comment_approved = '1'
                AND c.comment_type = 'review'
                AND cm.meta_key = %s
                AND cm.meta_value != ''
                AND cm.meta_value != 'a:0:{}'
                {$product_where}
                {$rating_where}
            ORDER BY c.comment_date DESC";

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args));

        if (empty($rows)) {
            return [];
        }

        $cross_product = $product_id === 0;
        $all_media     = [];
        $product_cache = [];

        foreach ($rows as $row) {
            $review_id    = (int) $row->comment_ID;
            $review_media = $this->get_review_media($review_id, $include_review_data);

            foreach ($review_media as $item) {
                $item['review_id'] = $review_id;

                // Cross-product galleries attach the originating product link so the
                // lightbox "View product" footer can render (media spans products).
                if ($cross_product && $include_review_data && isset($item['review'])) {
                    $pid = (int) $row->comment_post_ID;
                    if (!array_key_exists($pid, $product_cache)) {
                        $product_cache[$pid] = $this->build_product_link($pid);
                    }
                    $item['review']['product'] = $product_cache[$pid];
                }

                $all_media[] = $item;

                // Check limit
                if ($limit > 0 && count($all_media) >= $limit) {
                    break 2;
                }
            }
        }

        return $all_media;
    }

    /**
     * Get total media count for a product
     */
    public function get_product_media_count(int $product_id): array {
        $all_media = $this->get_product_media($product_id);

        $counts = [
            'total' => count($all_media),
            'images' => 0,
            'videos' => 0,
        ];

        foreach ($all_media as $item) {
            if ($item['type'] === 'video') {
                $counts['videos']++;
            } else {
                $counts['images']++;
            }
        }

        return $counts;
    }

    /**
     * Build the lightbox "View product" footer payload for a product.
     *
     * @param int $product_id Product ID.
     * @return array{url: string, name: string, image: string}
     */
    private function build_product_link(int $product_id): array {
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
        if (!$product) {
            return [
                'url'   => (string) (get_permalink($product_id) ?: ''),
                'name'  => (string) get_the_title($product_id),
                'image' => '',
            ];
        }

        $image_id = $product->get_image_id();
        return [
            'url'   => (string) (get_permalink($product_id) ?: ''),
            'name'  => $product->get_name(),
            'image' => $image_id ? (string) (wp_get_attachment_image_url($image_id, 'thumbnail') ?: '') : '',
        ];
    }

    /**
     * Single entry point for the "all media across reviews" grids.
     *
     * `product` is handled in core (media built once, counts derived from it —
     * no second N+1 pass). `store`/`wall` (and any future context) resolve via a
     * Premium-registered filter so core never hard-depends on Premium code.
     *
     * The filter callback MUST return ['media' => array, 'counts' => array] or
     * null to pass through. `counts` should be derived from the SAME media it
     * returns so tile/overflow math and the lightbox payload stay in agreement.
     *
     * @param string $context 'product'|'store'|'wall'.
     * @param int    $id      Product ID / vendor ID / 0.
     * @param array  $opts    Context options (e.g. ['limit'=>50,'type'=>'all']).
     * @return array{media: array, counts: array}
     */
    public function get_aggregated_media(string $context, int $id = 0, array $opts = []): array {
        if ($context === 'product') {
            // $id = 0 with a limit aggregates across all products (all-reviews widget).
            $media = $this->get_product_media($id, $opts['limit'] ?? 0, true, $opts['min_rating'] ?? 0, $opts['rating'] ?? 0);
            return ['media' => $media, 'counts' => $this->count_media($media)];
        }

        $result = apply_filters('yayrev_aggregated_media', null, $context, $id, $opts);
        if (is_array($result) && isset($result['media'], $result['counts'])) {
            return $result;
        }

        return ['media' => [], 'counts' => ['total' => 0, 'images' => 0, 'videos' => 0]];
    }

    /**
     * Count a normalized media array in-memory (images/videos/total).
     *
     * Shared by every aggregation context so counts always match the media the
     * grid actually renders (never a divergent DB aggregate).
     *
     * @param array $media Normalized media items with a 'type' key.
     * @return array{total: int, images: int, videos: int}
     */
    public function count_media(array $media): array {
        $videos = 0;
        foreach ($media as $item) {
            if (($item['type'] ?? '') === 'video') {
                $videos++;
            }
        }
        $total = count($media);
        return ['total' => $total, 'images' => $total - $videos, 'videos' => $videos];
    }

    /**
     * Get media upload config for JS
     */
    public function get_upload_config(): array {
        $image_settings = $this->get_image_settings();
        $video_settings = $this->get_video_settings();

        return [
            'enabled' => $this->is_enabled(),
            'allowed_types' => $this->get_allowed_types(),
            'accept' => $this->get_accept_attribute(),
            'maxFiles' => $this->get_max_file_count(),
            'image' => [
                'enabled' => $this->is_image_allowed(),
                'maxSizeMb' => $image_settings['max_size_mb'],
                'maxSizeBytes' => $image_settings['max_size_bytes'],
                'extensions' => $image_settings['allowed_extensions'],
                'maxCount' => $image_settings['max_count'],
            ],
            'video' => [
                'enabled' => $this->is_video_allowed(),
                'maxSizeMb' => $video_settings['max_size_mb'],
                'maxSizeBytes' => $video_settings['max_size_bytes'],
                'extensions' => $video_settings['allowed_extensions'],
                'maxCount' => $video_settings['max_count'],
                'maxDuration' => $video_settings['max_duration_seconds'],
            ],
            'messages' => [
                'invalidType' => __('This file type is not allowed.', 'yay-customer-reviews-woocommerce'),
                'fileTooLarge' => __('File is too large.', 'yay-customer-reviews-woocommerce'),
                'tooManyFiles' => __('Too many files selected.', 'yay-customer-reviews-woocommerce'),
                'tooManyImages' => __('Too many images selected.', 'yay-customer-reviews-woocommerce'),
                'tooManyVideos' => __('Too many videos selected.', 'yay-customer-reviews-woocommerce'),
                'videoTooLong' => __('Video is too long.', 'yay-customer-reviews-woocommerce'),
                'uploadFailed' => __('Upload failed. Please try again.', 'yay-customer-reviews-woocommerce'),
            ],
        ];
    }
}
