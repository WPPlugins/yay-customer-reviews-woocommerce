<?php
namespace YayRev\Hooks;

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * ReviewEnhancedAdminHooks - Display review title & media in admin reviews list
 */
class ReviewEnhancedAdminHooks {
    private const TITLE_TRUNCATE_LENGTH = 50;

    /** WooCommerce's Products → Reviews screen. */
    private const REVIEWS_SCREEN_ID = 'product_page_product-reviews';

    /**
     * Per-admin Media column choice ('1' = thumbnails), kept with WordPress's
     * user settings like core's "View mode" (user meta, mirrored to the
     * wp-settings cookie). Names and values must be alphanumeric.
     */
    private const THUMBS_USER_SETTING = 'yayrevthumbs';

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

        // Media column: counts or thumbnails, chosen in Screen Options
        add_filter('screen_settings', [$this, 'render_screen_settings'], 10, 2);
        add_filter('screen_options_show_submit', [$this, 'show_screen_options_apply'], 10, 2);
        add_action('admin_init', [$this, 'save_screen_settings']);
    }

    /**
     * Whether the current admin chose thumbnails for the Media column (default off).
     */
    private function thumbs_enabled(): bool {
        return get_user_setting(self::THUMBS_USER_SETTING, '0') === '1';
    }

    /**
     * "Media column" choice in the reviews screen's Screen Options panel:
     * counts (default) or thumbnails. Saved with the panel's Apply button, like
     * WordPress's own "View mode" radios (see save_screen_settings()).
     */
    public function render_screen_settings(string $settings, \WP_Screen $screen): string {
        if ($screen->id !== self::REVIEWS_SCREEN_ID) {
            return $settings;
        }

        $on = $this->thumbs_enabled();
        $options = [
            'counts'     => __('Counts', 'yay-customer-reviews-woocommerce'),
            'thumbnails' => __('Media thumbnails', 'yay-customer-reviews-woocommerce'),
        ];

        $radios = '';
        foreach ($options as $value => $label) {
            $radios .= sprintf(
                '<label for="yayrev-media-display-%1$s"><input type="radio" id="yayrev-media-display-%1$s" class="yayrev-media-display" name="yayrev_media_display" value="%1$s"%2$s /> %3$s</label> ',
                esc_attr($value),
                checked($value === 'thumbnails' ? $on : !$on, true, false),
                esc_html($label)
            );
        }

        return $settings . sprintf(
            '<fieldset class="metabox-prefs yayrev-media-display-prefs"><legend>%s</legend>%s</fieldset>',
            esc_html__('Media column', 'yay-customer-reviews-woocommerce'),
            $radios
        );
    }

    /**
     * WooCommerce's reviews panel has no setting of its own that brings the
     * Apply button, so turn it on for the Media column choice.
     */
    public function show_screen_options_apply(bool $show, \WP_Screen $screen): bool {
        return $show || $screen->id === self::REVIEWS_SCREEN_ID;
    }

    /**
     * Save the Media column choice when Screen Options is applied. Like core's
     * "View mode", this goes through set_user_setting() on the server, which
     * writes the admin's user meta, so it doesn't depend on the browser
     * accepting the wp-settings cookie. Then redirect, so a refresh doesn't
     * resubmit the form.
     */
    public function save_screen_settings(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below before anything is saved
        if (!isset($_POST['screen-options-apply'], $_POST['yayrev_media_display'])) {
            return;
        }

        check_admin_referer('screen-options-nonce', 'screenoptionnonce');

        $display = sanitize_key(wp_unslash($_POST['yayrev_media_display']));
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if (!in_array($display, ['counts', 'thumbnails'], true)) {
            return;
        }

        set_user_setting(self::THUMBS_USER_SETTING, $display === 'thumbnails' ? '1' : '0');

        $redirect = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        wp_safe_redirect($redirect !== '' ? $redirect : admin_url('edit.php?post_type=product&page=product-reviews'));
        exit;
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
     * Render media column: the image/video counts by default, or thumbnails
     * when the admin chose them in Screen Options.
     */
    public function render_media_column(\WP_Comment $comment): void {
        if ($comment->comment_type !== 'review') {
            echo '-';
            return;
        }

        $items = $this->get_media_items((int) $comment->comment_ID);

        if (empty($items)) {
            echo '<span class="yayrev-empty-value">-</span>';
            return;
        }

        if ($this->thumbs_enabled()) {
            $this->render_media_thumbs($items);
            return;
        }

        $video_count = count(array_filter($items, static function (array $item): bool {
            return $item['is_video'];
        }));
        $image_count = count($items) - $video_count;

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

        echo '<span class="yayrev-media-counts">' . implode(' ', $output) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts
    }

    /**
     * Thumbnail for every file, each opening the full file in a new tab. They
     * wrap 3 per line (see add_admin_styles()).
     *
     * @param array<int, array{id:int, is_video:bool, thumb:string, url:string}> $items From get_media_items().
     */
    private function render_media_thumbs(array $items): void {
        $total = count($items);
        $thumbs = '';
        foreach ($items as $index => $item) {
            $label = $item['is_video']
                /* translators: 1: position of this file, 2: total files on the review */
                ? sprintf(__('View video %1$d of %2$d', 'yay-customer-reviews-woocommerce'), $index + 1, $total)
                /* translators: 1: position of this file, 2: total files on the review */
                : sprintf(__('View image %1$d of %2$d', 'yay-customer-reviews-woocommerce'), $index + 1, $total);

            $thumbs .= sprintf(
                '<a href="%s" target="_blank" rel="noopener" class="yayrev-media-thumb%s"%s aria-label="%s" title="%s"><img src="%s" width="32" height="32" loading="lazy" alt="" />%s</a>',
                esc_url($item['url']),
                $item['is_video'] ? ' yayrev-media-thumb--video' : '',
                $this->media_video_attrs($item),
                esc_attr($label),
                esc_attr($label),
                $this->media_thumb_src($item),
                $item['is_video'] ? '<span class="yayrev-video-overlay" aria-hidden="true">▶</span>' : ''
            );
        }

        echo '<span class="yayrev-media-thumbs">' . $thumbs . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts
    }

    /**
     * A review's media files, in upload order. Shared by the list column and
     * the edit-screen meta box so both resolve thumbnails the same way.
     *
     * @return array<int, array{id:int, is_video:bool, thumb:string, url:string}>
     */
    private function get_media_items(int $comment_id): array {
        $media_ids = get_comment_meta($comment_id, ReviewMeta::MEDIA_IDS, true);
        if (empty($media_ids) || !is_array($media_ids)) {
            return [];
        }

        $items = [];
        foreach ($media_ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || !get_post($id)) {
                continue;
            }

            $is_video = wp_attachment_is('video', $id) && !wp_attachment_is_image($id);
            if (!$is_video && !wp_attachment_is_image($id)) {
                continue;
            }

            if ($is_video) {
                $url = (string) wp_get_attachment_url($id);
                // Poster image when one is set (as the storefront does); otherwise
                // '' and video-thumbnail.js extracts a real frame in the browser.
                $poster_id = (int) get_post_meta($id, '_thumbnail_id', true);
                $thumb = $poster_id > 0 ? (string) wp_get_attachment_image_url($poster_id, 'thumbnail') : '';
            } else {
                $url = (string) wp_get_attachment_image_url($id, 'full');
                $thumb = (string) wp_get_attachment_image_url($id, 'thumbnail');
            }

            $items[] = [
                'id'       => $id,
                'is_video' => $is_video,
                'thumb'    => $thumb,
                'url'      => $url,
            ];
        }

        return $items;
    }

    /**
     * Escaped <img> src for a media item: its thumbnail, or for a video with no
     * poster the same dark placeholder the storefront uses
     * (templates/partials/media-thumbnails.php), which video-thumbnail.js
     * replaces with a frame from the video. esc_url() would strip the data: URI.
     */
    private function media_thumb_src(array $item): string {
        if ($item['thumb'] !== '') {
            return esc_url($item['thumb']);
        }

        return esc_attr('data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>'));
    }

    /**
     * Attributes video-thumbnail.js looks for to extract a frame
     * (.yayrev-media-thumb[data-type="video"] with data-video-url).
     */
    private function media_video_attrs(array $item): string {
        if (!$item['is_video']) {
            return '';
        }

        return sprintf(' data-type="video" data-video-url="%s"', esc_url($item['url']));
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

        $flag = \YayRev\Support\CountryFlag::html($country_code);

        printf(
            '<span class="yayrev-location-cell" title="%s">%s %s</span>',
            esc_attr($country_name ?: $country_code),
            $flag,
            esc_html(strtoupper($country_code))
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
        $items = $this->get_media_items((int) $comment->comment_ID);

        if (empty($items)) {
            return;
        }

        $image_count = 0;
        $video_count = 0;

        echo '<div class="yayrev-media-grid">';

        foreach ($items as $item) {
            if ($item['is_video']) {
                $video_count++;
                printf(
                    '<a href="%s" target="_blank" class="yayrev-media-thumb yayrev-media-thumb--video"%s title="%s">
                        <img src="%s" alt="" />
                        <span class="yayrev-video-overlay">▶</span>
                    </a>',
                    esc_url($item['url']),
                    $this->media_video_attrs($item), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in media_video_attrs()
                    esc_attr__('View video', 'yay-customer-reviews-woocommerce'),
                    $this->media_thumb_src($item) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in media_thumb_src()
                );
            } else {
                $image_count++;
                printf(
                    '<a href="%s" target="_blank" class="yayrev-media-thumb" title="%s">
                        <img src="%s" alt="" />
                    </a>',
                    esc_url($item['url']),
                    esc_attr__('View full size', 'yay-customer-reviews-woocommerce'),
                    esc_url($item['thumb'])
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

        $flag = \YayRev\Support\CountryFlag::html($country_code);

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

                /* Media column thumbnails (Screen Options → Media column) */
                .yayrev-media-thumbs {
                    display: inline-flex;
                    flex-wrap: wrap;
                    align-items: center;
                    gap: 4px;
                    max-width: 104px; /* 3 thumbnails per line */
                }
                <?php if ($this->thumbs_enabled()) : ?>
                .column-yayrev_media { width: 140px; }
                <?php endif; ?>
                .yayrev-media-thumbs .yayrev-media-thumb {
                    position: relative;
                    display: block;
                    width: 32px;
                    height: 32px;
                    border-radius: 4px;
                    overflow: hidden;
                    background: #f0f0f0;
                }
                .yayrev-media-thumbs .yayrev-media-thumb img {
                    display: block;
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                }
                .yayrev-media-thumbs .yayrev-media-thumb:focus {
                    box-shadow: 0 0 0 2px #2271b1;
                    outline: none;
                }
                .yayrev-media-thumbs .yayrev-video-overlay {
                    position: absolute;
                    inset: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: rgba(0, 0, 0, 0.45);
                    color: #fff;
                    font-size: 10px;
                }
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
        // Video thumbnails with no poster get a real frame from the storefront's
        // extractor (canvas, cached in localStorage): on the single-review edit
        // screen, and on the reviews list when it shows thumbnails.
        $shows_thumbs = $hook === 'comment.php'
            || ($hook === self::REVIEWS_SCREEN_ID && $this->thumbs_enabled());
        if (!$shows_thumbs) {
            return;
        }

        wp_enqueue_script(
            'yayrev-video-thumbnail',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/video-thumbnail.js',
            ['jquery'],
            YAYREV_VERSION,
            true
        );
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
