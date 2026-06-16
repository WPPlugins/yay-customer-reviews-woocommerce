<?php
namespace YayRev\Hooks;

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * ReviewEnhancedAdminHooks - Display review title & media in admin reviews list
 */
class ReviewEnhancedAdminHooks {
    private const TITLE_TRUNCATE_LENGTH = 50;

    /**
     * Register all hooks
     */
    public function register(): void {
        // Add columns to product reviews table
        add_filter('manage_product_page_product-reviews_columns', [$this, 'add_columns'], 20);

        // Render column content
        add_action('woocommerce_product_reviews_table_column_yayrev_title', [$this, 'render_title_column']);
        add_action('woocommerce_product_reviews_table_column_yayrev_media', [$this, 'render_media_column']);
        add_action('woocommerce_product_reviews_table_column_yayrev_location', [$this, 'render_location_column']);

        // Make columns sortable
        add_filter('manage_product_page_product-reviews_sortable_columns', [$this, 'add_sortable_columns']);

        // Handle sorting
        add_filter('comments_clauses', [$this, 'handle_column_sorting'], 10, 2);

        // Meta boxes for single comment edit
        add_action('add_meta_boxes_comment', [$this, 'add_meta_boxes']);

        // Admin styles
        add_action('admin_head', [$this, 'add_admin_styles']);

        // Enqueue lightbox for single edit
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);

    }

    /**
     * Add title and media columns
     */
    public function add_columns(array $columns): array {
        $new_columns = [];

        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;

            // Insert after 'comment' (Review) column
            if ($key === 'comment') {
                $new_columns['yayrev_title'] = __('Title', 'yay-customer-reviews-woocommerce');
                $new_columns['yayrev_media'] = __('Media', 'yay-customer-reviews-woocommerce');
                $new_columns['yayrev_location'] = __('Location', 'yay-customer-reviews-woocommerce');
            }
        }

        return $new_columns;
    }

    /**
     * Render title column
     */
    public function render_title_column(\WP_Comment $comment): void {
        if ($comment->comment_type !== 'review') {
            echo '-';
            return;
        }

        $title = get_comment_meta($comment->comment_ID, ReviewMeta::TITLE, true);

        if (empty($title)) {
            echo '<span class="yayrev-empty-value">-</span>';
            return;
        }

        $truncated = $this->truncate_text($title, self::TITLE_TRUNCATE_LENGTH);
        $is_truncated = strlen($title) > self::TITLE_TRUNCATE_LENGTH;

        printf(
            '<span class="yayrev-title-cell" title="%s">%s</span>',
            esc_attr($title),
            esc_html($truncated)
        );
    }

    /**
     * Render media column with counts
     */
    public function render_media_column(\WP_Comment $comment): void {
        if ($comment->comment_type !== 'review') {
            echo '-';
            return;
        }

        $media_ids = get_comment_meta($comment->comment_ID, ReviewMeta::MEDIA_IDS, true);

        if (empty($media_ids) || !is_array($media_ids)) {
            echo '<span class="yayrev-empty-value">-</span>';
            return;
        }

        // Count images and videos
        $image_count = 0;
        $video_count = 0;

        foreach ($media_ids as $id) {
            if (!wp_attachment_is_image($id) && wp_attachment_is('video', $id)) {
                $video_count++;
            } elseif (wp_attachment_is_image($id)) {
                $image_count++;
            }
        }

        $output = [];

        if ($image_count > 0) {
            $output[] = sprintf(
                '<span class="yayrev-media-count yayrev-media-images" title="%s">📷 %d</span>',
                esc_attr(sprintf(_n('%d image', '%d images', $image_count, 'yay-customer-reviews-woocommerce'), $image_count)),
                $image_count
            );
        }

        if ($video_count > 0) {
            $output[] = sprintf(
                '<span class="yayrev-media-count yayrev-media-videos" title="%s">🎬 %d</span>',
                esc_attr(sprintf(_n('%d video', '%d videos', $video_count, 'yay-customer-reviews-woocommerce'), $video_count)),
                $video_count
            );
        }

        if (empty($output)) {
            echo '<span class="yayrev-empty-value">-</span>';
            return;
        }

        echo implode(' ', $output);
    }

    /**
     * Render location column with flag + country code
     */
    public function render_location_column(\WP_Comment $comment): void {
        if ($comment->comment_type !== 'review') {
            echo '-';
            return;
        }

        $country_code = get_comment_meta($comment->comment_ID, ReviewMeta::COUNTRY_CODE, true);
        $country_name = get_comment_meta($comment->comment_ID, ReviewMeta::COUNTRY_NAME, true);

        if (empty($country_code)) {
            echo '<span class="yayrev-empty-value">-</span>';
            return;
        }

        $flag = $this->country_code_to_flag($country_code);

        printf(
            '<span class="yayrev-location-cell" title="%s">%s %s</span>',
            esc_attr($country_name ?: $country_code),
            $flag,
            esc_html(strtoupper($country_code))
        );
    }

    /**
     * Convert ISO 3166-1 alpha-2 country code to flag image (CDN)
     */
    private function country_code_to_flag(string $code): string {
        if (strlen($code) !== 2) {
            return '';
        }

        $code_lower = strtolower($code);
        $code_upper = strtoupper($code);

        return sprintf(
            '<img class="yayrev-flag" src="https://flagcdn.com/16x12/%s.png" srcset="https://flagcdn.com/32x24/%1$s.png 2x" 2x" width="11" height="8" alt="%s" loading="lazy" />',
            esc_attr($code_lower),
            esc_attr($code_upper)
        );
    }

    /**
     * Make columns sortable
     */
    public function add_sortable_columns(array $columns): array {
        // $columns['yayrev_title'] = 'yayrev_title';
        $columns['yayrev_media'] = 'yayrev_media';
        // $columns['yayrev_location'] = 'yayrev_location';
        return $columns;
    }

    /**
     * Handle column sorting via query modification
     */
    public function handle_column_sorting(array $clauses, \WP_Comment_Query $query): array {
        if (!isset($_GET['orderby'])) {
            return $clauses;
        }

        $orderby = sanitize_text_field($_GET['orderby']);
        $order = isset($_GET['order']) ? strtoupper(sanitize_text_field($_GET['order'])) : 'DESC';
        $order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

        global $wpdb;

        if ($orderby === 'yayrev_title') {
            // Sort by title (empty titles last)
            $clauses['join'] .= " LEFT JOIN {$wpdb->commentmeta} AS title_meta
                ON {$wpdb->comments}.comment_ID = title_meta.comment_id
                AND title_meta.meta_key = '_yayrev_title'";

            $clauses['orderby'] = "
                CASE WHEN title_meta.meta_value IS NULL OR title_meta.meta_value = '' THEN 1 ELSE 0 END ASC,
                title_meta.meta_value {$order}";
        } elseif ($orderby === 'yayrev_media') {
            // Sort by media count
            $clauses['join'] .= " LEFT JOIN {$wpdb->commentmeta} AS media_meta
                ON {$wpdb->comments}.comment_ID = media_meta.comment_id
                AND media_meta.meta_key = '_yayrev_media_ids'";

            // Count serialized array items (approximate by counting 'i:' occurrences)
            $clauses['orderby'] = "
                CASE WHEN media_meta.meta_value IS NULL OR media_meta.meta_value = '' OR media_meta.meta_value = 'a:0:{}' THEN 0
                ELSE (LENGTH(media_meta.meta_value) - LENGTH(REPLACE(media_meta.meta_value, 'i:', ''))) / 2
                END {$order}";
        } elseif ($orderby === 'yayrev_location') {
            // Sort by country code (empty last)
            $clauses['join'] .= " LEFT JOIN {$wpdb->commentmeta} AS location_meta
                ON {$wpdb->comments}.comment_ID = location_meta.comment_id
                AND location_meta.meta_key = '_yayrev_country_code'";

            $clauses['orderby'] = "
                CASE WHEN location_meta.meta_value IS NULL OR location_meta.meta_value = '' THEN 1 ELSE 0 END ASC,
                location_meta.meta_value {$order}";
        }

        return $clauses;
    }

    /**
     * Add meta boxes to single comment edit
     */
    public function add_meta_boxes(\WP_Comment $comment): void {
        if ($comment->comment_type !== 'review') {
            return;
        }

        // Title meta box
        add_meta_box(
            'yayrev_review_title',
            __('Review Title', 'yay-customer-reviews-woocommerce'),
            [$this, 'render_title_meta_box'],
            'comment',
            'normal',
            'high'
        );

        // Media meta box (only if has media)
        $media_ids = get_comment_meta($comment->comment_ID, ReviewMeta::MEDIA_IDS, true);
        if (!empty($media_ids) && is_array($media_ids)) {
            add_meta_box(
                'yayrev_review_media',
                __('Review Media', 'yay-customer-reviews-woocommerce'),
                [$this, 'render_media_meta_box'],
                'comment',
                'normal',
                'high'
            );
        }

        // Location meta box (only if has location)
        $country_code = get_comment_meta($comment->comment_ID, ReviewMeta::COUNTRY_CODE, true);
        if (!empty($country_code)) {
            add_meta_box(
                'yayrev_review_location',
                __('Reviewer Location', 'yay-customer-reviews-woocommerce'),
                [$this, 'render_location_meta_box'],
                'comment',
                'side',
                'default'
            );
        }
    }

    /**
     * Render title meta box
     */
    public function render_title_meta_box(\WP_Comment $comment): void {
        $title = get_comment_meta($comment->comment_ID, ReviewMeta::TITLE, true);

        if (empty($title)) {
            echo '<p class="description">' . esc_html__('No title provided for this review.', 'yay-customer-reviews-woocommerce') . '</p>';
            return;
        }

        printf(
            '<p class="yayrev-review-title-display"><strong>%s</strong></p>',
            esc_html($title)
        );
    }

    /**
     * Render media meta box with thumbnails
     */
    public function render_media_meta_box(\WP_Comment $comment): void {
        $media_ids = get_comment_meta($comment->comment_ID, ReviewMeta::MEDIA_IDS, true);

        if (empty($media_ids) || !is_array($media_ids)) {
            return;
        }

        $image_count = 0;
        $video_count = 0;

        echo '<div class="yayrev-media-grid">';

        foreach ($media_ids as $id) {
            $id = (int) $id;
            $attachment = get_post($id);

            if (!$attachment) {
                continue;
            }

            $is_video = wp_attachment_is('video', $id);
            $url = wp_get_attachment_url($id);

            if ($is_video) {
                $video_count++;
                $thumbnail = wp_get_attachment_image_url($id, 'thumbnail');
                // Video thumbnail fallback
                if (!$thumbnail) {
                    $thumbnail = includes_url('images/media/video.png');
                }
                printf(
                    '<a href="%s" target="_blank" class="yayrev-media-thumb yayrev-media-thumb--video" title="%s">
                        <img src="%s" alt="" />
                        <span class="yayrev-video-overlay">▶</span>
                    </a>',
                    esc_url($url),
                    esc_attr__('View video', 'yay-customer-reviews-woocommerce'),
                    esc_url($thumbnail)
                );
            } else {
                $image_count++;
                $thumbnail = wp_get_attachment_image_url($id, 'thumbnail');
                $full = wp_get_attachment_image_url($id, 'full');

                printf(
                    '<a href="%s" target="_blank" class="yayrev-media-thumb" title="%s">
                        <img src="%s" alt="" />
                    </a>',
                    esc_url($full),
                    esc_attr__('View full size', 'yay-customer-reviews-woocommerce'),
                    esc_url($thumbnail)
                );
            }
        }

        echo '</div>';

        // Summary
        $summary = [];
        if ($image_count > 0) {
            $summary[] = sprintf(_n('%d image', '%d images', $image_count, 'yay-customer-reviews-woocommerce'), $image_count);
        }
        if ($video_count > 0) {
            $summary[] = sprintf(_n('%d video', '%d videos', $video_count, 'yay-customer-reviews-woocommerce'), $video_count);
        }

        if (!empty($summary)) {
            printf('<p class="description">%s</p>', esc_html(implode(', ', $summary)));
        }
    }

    /**
     * Render location meta box
     */
    public function render_location_meta_box(\WP_Comment $comment): void {
        $country_code = get_comment_meta($comment->comment_ID, ReviewMeta::COUNTRY_CODE, true);
        $country_name = get_comment_meta($comment->comment_ID, ReviewMeta::COUNTRY_NAME, true);

        if (empty($country_code)) {
            echo '<p class="description">' . esc_html__('No location data for this review.', 'yay-customer-reviews-woocommerce') . '</p>';
            return;
        }

        $flag = $this->country_code_to_flag($country_code);

        printf(
            '<p class="yayrev-location-display">%s <strong>%s</strong> (%s)</p>',
            $flag,
            esc_html($country_name ?: $country_code),
            esc_html(strtoupper($country_code))
        );
    }

    /**
     * Add admin styles
     */
    public function add_admin_styles(): void {
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        // List view styles
        if ($screen->id === 'product_page_product-reviews') {
            ?>
            <style>
                .column-comment { width: 200px; }
                .column-yayrev_title { width: 100px; }
                .column-yayrev_media { width: 60px; text-align: center; }
                .column-yayrev_location { width: 60px; text-align: center; }
                .yayrev-empty-value { color: #999; }
                .yayrev-title-cell { cursor: help; }
                .yayrev-media-count { display: inline-block; margin-right: 4px; }
                .yayrev-location-cell { cursor: help; white-space: nowrap; }
            </style>
            <?php
        }

        // Single edit styles
        if ($screen->id === 'comment') {
            ?>
            <style>
                .yayrev-media-grid {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 8px;
                    margin-bottom: 10px;
                }
                .yayrev-media-thumb {
                    display: block;
                    position: relative;
                    width: 80px;
                    height: 80px;
                    border-radius: 4px;
                    overflow: hidden;
                    background: #f0f0f0;
                }
                .yayrev-media-thumb img {
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                }
                .yayrev-media-thumb--video .yayrev-video-overlay {
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    background: rgba(0,0,0,0.6);
                    color: #fff;
                    width: 30px;
                    height: 30px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 12px;
                }
                .yayrev-review-title-display {
                    font-size: 14px;
                    margin: 0;
                    padding: 10px;
                    background: #f9f9f9;
                    border-left: 4px solid #3858e9;
                }
                .yayrev-location-display {
                    font-size: 14px;
                    margin: 0;
                }
            </style>
            <?php
        }
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts(string $hook): void {
        // Only on comment edit page
        if ($hook !== 'comment.php') {
            return;
        }

        // Could add lightbox JS here if needed
        // For now, thumbnails open in new tab
    }

    /**
     * Truncate text with ellipsis
     */
    private function truncate_text(string $text, int $length): string {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length) . '...';
    }
}
