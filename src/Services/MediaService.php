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

            $uploaded = wp_handle_upload($file, $upload_overrides);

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
        $is_pinned = (bool) get_comment_meta($review_id, '_yayrev_pinned', true);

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
        $avatar_style = $this->display_service->get_avatar_style();
        if ($avatar_style === 'initials') {
            $initial = $this->display_service->get_avatar_initial($formatted_author);
            $avatar = [
                'type' => 'initials',
                'initial' => $initial,
            ];
        } else {
            $avatar = [
                'type' => 'gravatar',
                'url' => get_avatar_url($comment->comment_author_email, ['size' => 48]),
            ];
        }

        // Format date according to settings
        $formatted_date = $this->format_review_date($comment->comment_date_gmt);

        // Get custom rating type for this product
        $product_id = (int) $comment->comment_post_ID;
        $rating_type = $this->rating_type_service->get_for_product($product_id);
        $wc_rating = (int) $rating;
        $display_level = $this->rating_type_service->wc_rating_to_level($wc_rating, $rating_type['levels']);

        $rating_type_data = [
            'id' => $rating_type['id'],
            'type' => $rating_type['type'],
            'levels' => $rating_type['levels'],
            'icons' => $this->rating_type_service->get_display_icons($rating_type),
            'labels' => $this->rating_type_service->get_display_labels($rating_type),
            'showLabel' => $rating_type['show_label'] ?? false,
            'displayLevel' => $display_level,
        ];

        return [
            'id' => $review_id,
            'author' => $formatted_author,
            'reviewCount' => $review_count,
            'avatar' => $avatar,
            'date' => $formatted_date,
            'rating' => $wc_rating,
            'ratingType' => $rating_type_data,
            'title' => $title ?: '',
            'content' => $comment->comment_content,
            'verified' => (bool) $is_verified,
            'pinned' => $is_pinned,
        ];
    }

    /**
     * Format review date based on display settings
     */
    private function format_review_date(string $date): string {
        $date_format = $this->settings->get('display.date_format', 'relative');

        switch ($date_format) {
            case 'relative':
                return $this->get_relative_date($date);
            case 'short':
                return date_i18n('M j, Y', strtotime($date));
            case 'long':
                return date_i18n('F j, Y', strtotime($date));
            default:
                return date_i18n(get_option('date_format'), strtotime($date));
        }
    }

    /**
     * Get relative date string (e.g., "2 days ago")
     */
    private function get_relative_date(string $date): string {
        $timestamp = strtotime($date);
        $diff = time() - $timestamp;

        if ($diff < 60) {
            return __('Just now', 'yay-customer-reviews-woocommerce');
        } elseif ($diff < 3600) {
            $minutes = floor($diff / 60);
            return sprintf(
                _n('%d minute ago', '%d minutes ago', $minutes, 'yay-customer-reviews-woocommerce'),
                $minutes
            );
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return sprintf(
                _n('%d hour ago', '%d hours ago', $hours, 'yay-customer-reviews-woocommerce'),
                $hours
            );
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return sprintf(
                _n('%d day ago', '%d days ago', $days, 'yay-customer-reviews-woocommerce'),
                $days
            );
        } elseif ($diff < 2592000) {
            $weeks = floor($diff / 604800);
            return sprintf(
                _n('%d week ago', '%d weeks ago', $weeks, 'yay-customer-reviews-woocommerce'),
                $weeks
            );
        } elseif ($diff < 31536000) {
            $months = floor($diff / 2592000);
            return sprintf(
                _n('%d month ago', '%d months ago', $months, 'yay-customer-reviews-woocommerce'),
                $months
            );
        } else {
            $years = floor($diff / 31536000);
            return sprintf(
                _n('%d year ago', '%d years ago', $years, 'yay-customer-reviews-woocommerce'),
                $years
            );
        }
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
     */
    public function get_product_media(int $product_id, int $limit = 0, bool $include_review_data = true): array {
        global $wpdb;

        // Get all approved reviews with media for this product
        $query = $wpdb->prepare(
            "SELECT c.comment_ID
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_post_ID = %d
                AND c.comment_approved = '1'
                AND c.comment_type = 'review'
                AND cm.meta_key = %s
                AND cm.meta_value != ''
                AND cm.meta_value != 'a:0:{}'
            ORDER BY c.comment_date DESC",
            $product_id,
            ReviewMeta::MEDIA_IDS
        );

        $review_ids = $wpdb->get_col($query);

        if (empty($review_ids)) {
            return [];
        }

        $all_media = [];

        foreach ($review_ids as $review_id) {
            $review_media = $this->get_review_media((int) $review_id, $include_review_data);

            foreach ($review_media as $item) {
                $item['review_id'] = (int) $review_id;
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
