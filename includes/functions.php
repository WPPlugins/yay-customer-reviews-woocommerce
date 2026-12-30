<?php
/**
 * YayReviews Helper Functions
 *
 * @package YayReviews
 */

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * Get plugin instance
 *
 * @return YayRev\Plugin
 */
function yayrev(): YayRev\Plugin {
    return YayRev\Plugin::get_instance();
}

/**
 * Get container instance
 *
 * @return YayRev\Container
 */
function yayrev_container(): YayRev\Container {
    return YayRev\Container::get_instance();
}

/**
 * Get service instance from container
 *
 * Supports short names for common services or full class names.
 * Maintains DI principle by accessing services through the container.
 *
 * @param string $service Service name ('media', 'review', 'settings') or full class name
 * @return object|null Service instance or null if not found
 */
function yayrev_get_service(string $service) {
    // Map short names to class names
    $service_map = [
        'media'    => YayRev\Services\MediaService::class,
        'review'   => YayRev\Services\ReviewService::class,
        'settings' => YayRev\Contracts\SettingsInterface::class,
        'display'  => YayRev\Services\ReviewDisplayService::class,
    ];

    $class = $service_map[$service] ?? $service;

    try {
        return yayrev_container()->get($class);
    } catch (\Exception $e) {
        return null;
    }
}

/**
 * Get setting value
 *
 * @param string $key Setting key (dot notation supported)
 * @param mixed $default Default value
 * @return mixed
 */
function yayrev_get_setting(string $key, $default = null) {
    $container = yayrev_container();

    // The activation request includes the plugin after plugins_loaded, so the
    // container is never booted there; read the saved settings directly.
    if (!$container->has(YayRev\Contracts\SettingsInterface::class)) {
        return (new YayRev\Repositories\SettingsRepository())->get($key, $default);
    }

    return $container
        ->get(YayRev\Contracts\SettingsInterface::class)
        ->get($key, $default);
}

/**
 * Check if feature is enabled
 *
 * @param string $feature Feature key
 * @return bool
 */
function yayrev_is_enabled(string $feature): bool {
    return (bool) yayrev_get_setting($feature . '.enabled', false);
}

/**
 * Get the rating type for a product (or the global default when $product_id is 0).
 *
 * @param int $product_id Product ID (0 = global default type).
 * @return array Rating type configuration.
 */
function yayrev_rating_type(int $product_id = 0): array {
    return yayrev_container()
        ->get(YayRev\Services\RatingTypeService::class)
        ->get_for_product($product_id);
}

/**
 * Render a rating as HTML using the central renderer.
 *
 * @param float      $rating      Rating value (may be fractional).
 * @param array|null $rating_type Rating type config; null = product/global default.
 * @param string     $css_class   Wrapper CSS class.
 * @return string Rating markup (already escaped by the renderer).
 */
function yayrev_rating_html(float $rating, ?array $rating_type = null, string $css_class = 'yayrev-rating'): string {
    $service = yayrev_container()->get(YayRev\Services\RatingTypeService::class);

    if ($rating_type === null) {
        $rating_type = $service->get_for_product(0);
    }

    return $service->render_rating_html($rating, $rating_type, $css_class);
}

/**
 * Render a single rating icon for a display level (bar labels, filter buttons).
 *
 * @param array $rating_type Rating type config.
 * @param int   $level       Display level (1..levels); 0 = top level.
 * @return string Icon markup.
 */
function yayrev_rating_icon(array $rating_type, int $level = 0): string {
    return yayrev_container()
        ->get(YayRev\Services\RatingTypeService::class)
        ->render_single_icon($rating_type, $level);
}

/**
 * Render reviewer-avatar HTML via the shared AvatarService.
 *
 * @param array $args ['email','email_hash','name','size','style','class'].
 *                    'style' = 'gravatar'|'initials'|'none' (caller-resolved).
 * @return string Avatar markup ('' for style 'none'; already escaped).
 */
function yayrev_avatar_html(array $args): string {
    return yayrev_container()
        ->get(YayRev\Services\AvatarService::class)
        ->render_html($args);
}

/**
 * Build the reviewer-avatar data payload for client-side JS rendering.
 *
 * @param array $args Same shape as yayrev_avatar_html().
 * @return array ['type'=>'gravatar','url'=>..] | ['type'=>'initials','initial'=>..] | ['type'=>'none']
 */
function yayrev_avatar_data(array $args): array {
    return yayrev_container()
        ->get(YayRev\Services\AvatarService::class)
        ->build_data($args);
}

/**
 * Echo the shared "Verified" badge.
 *
 * @param WP_Comment|null $comment Optional comment (passed to the badge filter).
 * @return void
 */
function yayrev_verified_badge($comment = null): void {
    yayrev_get_template('review-display/verified-badge.php', ['comment' => $comment]);
}

/**
 * Shared "Copy link" button handled by assets/js/frontend/copy-review-link.js
 * (reads `data-review-url`, swaps `data-tooltip` for `data-copied-label`).
 * One markup for product reviews, store reviews, Happy Customers and the QR
 * widgets — pair with yayrev_enqueue_copy_link_assets().
 *
 * @param string $url   URL to copy.
 * @param string $label Optional visible text after the icon ('' = icon only, tooltip on hover).
 * @return string
 */
function yayrev_copy_link_button(string $url, string $label = ''): string {
    return '<button class="yayrev-copy-link"'
        . ' data-review-url="' . esc_url($url) . '"'
        . ' data-tooltip="' . esc_attr__('Copy link', 'yay-customer-reviews-woocommerce') . '"'
        . ' data-copied-label="' . esc_attr__('Copied!', 'yay-customer-reviews-woocommerce') . '"'
        . ' aria-label="' . esc_attr__('Copy review link', 'yay-customer-reviews-woocommerce') . '"'
        . ' type="button">'
        . '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>'
        . '<path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'
        . '</svg>'
        . ($label !== '' ? '<span class="yayrev-copy-link__label">' . esc_html($label) . '</span>' : '')
        . '</button>';
}

/**
 * Enqueue the copy-link button's stylesheet + script (explicit src so it works
 * from shortcodes rendered outside `wp_enqueue_scripts`).
 */
function yayrev_enqueue_copy_link_assets(): void {
    wp_enqueue_style(
        'yayrev-copy-review-link',
        YAYREV_PLUGIN_URL . 'assets/css/frontend/copy-review-link.css',
        [],
        YAYREV_VERSION
    );
    wp_enqueue_script(
        'yayrev-copy-review-link',
        YAYREV_PLUGIN_URL . 'assets/js/frontend/copy-review-link.js',
        [],
        YAYREV_VERSION,
        true
    );
}

/**
 * Echo the shared rating-distribution bars block.
 *
 * @param array $args Args for partials/rating-distribution-bars.php.
 * @return void
 */
function yayrev_distribution_bars(array $args): void {
    yayrev_get_template('partials/rating-distribution-bars.php', $args);
}

/**
 * Enqueue the rating-summary stylesheets for a layout.
 *
 * rating-summary.css always; rating-summary-layouts.css on top of it only when
 * the layout is not classic. Shared by the product-page summary and the
 * Review Overall widget so both surfaces load the same handles.
 *
 * @param string $layout One of RatingSummaryService::LAYOUTS.
 * @return void
 */
function yayrev_enqueue_rating_summary_styles(string $layout = 'classic'): void {
    wp_enqueue_style(
        'yayrev-rating-summary',
        YAYREV_PLUGIN_URL . 'assets/css/frontend/rating-summary.css',
        ['yayrev-rating-bars'],
        YAYREV_VERSION
    );

    if (\YayRev\Services\RatingSummaryService::is_custom_layout($layout)) {
        wp_enqueue_style(
            'yayrev-rating-summary-layouts',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/rating-summary-layouts.css',
            ['yayrev-rating-summary'],
            YAYREV_VERSION
        );
    }
}

/**
 * Echo the shared review media-thumbnails block.
 *
 * Single source for the `.yayrev-media-thumbnails` strip (and the media-wall
 * grid variant). Callers map their media into the item contract, then call this.
 *
 * @param array $args Args for partials/media-thumbnails.php (see that file's docblock).
 * @return void
 */
function yayrev_media_thumbnails(array $args): void {
    yayrev_get_template('partials/media-thumbnails.php', $args);
}

/**
 * Echo the shared success ("thank you") card.
 *
 * Single source for the `.yayrev-success-state` block on server-rendered
 * surfaces; client-rendered surfaces use assets/js/frontend/success-state.js.
 * Callers list the `yayrev-success-state` style as a dependency.
 *
 * @param array $args Args for partials/success-state.php (see that file's docblock).
 * @return void
 */
function yayrev_success_state(array $args): void {
    yayrev_get_template('partials/success-state.php', $args);
}

/**
 * Echo the shared empty state ("nothing here yet" / "nothing matches").
 *
 * Single source for the `.yayrev-empty-state` block on server-rendered
 * surfaces; client-rendered surfaces use assets/js/frontend/empty-state.js.
 * Callers list the `yayrev-empty-state` style as a dependency.
 *
 * @param array $args Args for partials/empty-state.php (see that file's docblock).
 * @return void
 */
function yayrev_empty_state(array $args): void {
    yayrev_get_template('partials/empty-state.php', $args);
}

/**
 * Echo the shared media-grid block (product / store / wall aggregate galleries).
 *
 * Callers pass the FULL media pool plus counts; the partial slices preview tiles
 * and emits both the neutral `yayrev-media-grid*` and legacy `yayrev-product-media*`
 * classes (dual-class) so theme overrides and existing JS delegation keep working.
 *
 * @param array $args Args for partials/media-grid.php (see that file's docblock).
 * @return void
 */
function yayrev_media_grid(array $args): void {
    yayrev_get_template('partials/media-grid.php', $args);
}

/**
 * Localize the shared media-gallery lightbox data onto a script handle.
 *
 * Single source for yayrevGalleryI18n + yayrevGallerySettings (consumed by
 * media-gallery.js). Call from every place that enqueues the gallery script so
 * the strings and display settings stay consistent across surfaces.
 *
 * @param string $handle Registered/enqueued gallery script handle
 *                       (e.g. 'yayrev-media-gallery' or 'yayrev-store-media-gallery').
 * @return void
 */
function yayrev_localize_gallery(string $handle): void {
    wp_localize_script($handle, 'yayrevGalleryI18n', [
        'close'    => __('Close', 'yay-customer-reviews-woocommerce'),
        'previous' => __('Previous', 'yay-customer-reviews-woocommerce'),
        'next'     => __('Next', 'yay-customer-reviews-woocommerce'),
        'verified' => __('Verified', 'yay-customer-reviews-woocommerce'),
        'featured' => __('Featured', 'yay-customer-reviews-woocommerce'),
        'allMedia' => __('Customer Photos & Videos', 'yay-customer-reviews-woocommerce'),
    ]);

    wp_localize_script($handle, 'yayrevGallerySettings', [
        'showVerifiedBadge' => (bool) yayrev_get_setting('display.show_verified_badge', true),
        'showReviewDate'    => (bool) yayrev_get_setting('display.show_review_date', true),
        'showReviewTitle'   => (bool) yayrev_get_setting('display.show_review_title', true),
    ]);
}

/**
 * Get review service
 *
 * @return YayRev\Services\ReviewService
 */
function yayrev_reviews(): YayRev\Services\ReviewService {
    return yayrev_container()->get(YayRev\Services\ReviewService::class);
}

/**
 * Get product reviews with media
 *
 * @param int $product_id Product ID
 * @param array $args Query args
 * @return array
 */
function yayrev_get_product_reviews(int $product_id, array $args = []): array {
    return yayrev_reviews()->get_product_reviews($product_id, $args);
}

/**
 * Get product rating summary
 *
 * @param int $product_id Product ID
 * @return array{average: float, count: int, distribution: array}
 */
function yayrev_get_rating_summary(int $product_id): array {
    return yayrev_reviews()->get_rating_summary($product_id);
}

/**
 * Check if review has media
 *
 * @param int $review_id Review/comment ID
 * @return bool
 */
function yayrev_review_has_media(int $review_id): bool {
    $media_ids = get_comment_meta($review_id, ReviewMeta::MEDIA_IDS, true);

    return !empty($media_ids);
}

/**
 * Get review images
 *
 * @param int $review_id Review/comment ID
 * @param string $size Image size
 * @return array
 */
function yayrev_get_review_images(int $review_id, string $size = 'thumbnail'): array {
    $attachment_ids = get_comment_meta($review_id, ReviewMeta::MEDIA_IDS, true);

    if (empty($attachment_ids) || !is_array($attachment_ids)) {
        return [];
    }

    $images = [];
    foreach ($attachment_ids as $id) {
        $url = wp_get_attachment_image_url($id, $size);
        if ($url) {
            $images[] = [
                'id' => $id,
                'url' => $url,
                'full' => wp_get_attachment_image_url($id, 'full'),
                'alt' => get_post_meta($id, '_wp_attachment_image_alt', true),
            ];
        }
    }

    return $images;
}

/**
 * Get review videos
 *
 * @param int $review_id Review/comment ID
 * @return array
 */
function yayrev_get_review_videos(int $review_id): array {
    $attachment_ids = get_comment_meta($review_id, ReviewMeta::MEDIA_IDS, true);

    if (empty($attachment_ids) || !is_array($attachment_ids)) {
        return [];
    }

    $videos = [];
    foreach ($attachment_ids as $id) {
        $url = wp_get_attachment_url($id);
        if ($url) {
            $videos[] = [
                'id' => $id,
                'url' => $url,
                'poster' => get_post_meta($id, '_yayrev_video_poster', true),
            ];
        }
    }

    return $videos;
}

/**
 * Check if review is verified purchase
 *
 * @param int $review_id Review/comment ID
 * @return bool
 */
function yayrev_is_verified_review(int $review_id): bool {
    return (bool) get_comment_meta($review_id, 'verified', true);
}

/**
 * Get review title
 *
 * @param int $review_id Review/comment ID
 * @return string
 */
function yayrev_get_review_title(int $review_id): string {
    return (string) get_comment_meta($review_id, '_yayrev_title', true);
}

/**
 * Load template file
 *
 * @param string $template Template file path
 * @param array $args Variables to pass to template
 * @param bool $return Return output instead of echoing
 * @return string|void
 */
function yayrev_get_template(string $template, array $args = [], bool $return = false) {
    $located = '';

    // Check theme override
    $theme_file = get_stylesheet_directory() . '/yay-customer-reviews-woocommerce/' . $template;
    if (file_exists($theme_file)) {
        $located = $theme_file;
    }

    // Fall back to plugin
    if (empty($located)) {
        $plugin_file = YAYREV_PLUGIN_DIR . 'templates/' . $template;
        if (file_exists($plugin_file)) {
            $located = $plugin_file;
        }
    }

    if (empty($located)) {
        return $return ? '' : null;
    }

    // Allow filtering template location
    $located = apply_filters('yayrev_template_location', $located, $template, $args);

    // Extract args
    if (!empty($args) && is_array($args)) {
        extract($args, EXTR_SKIP);
    }

    if ($return) {
        ob_start();
        include $located;
        return ob_get_clean();
    }

    include $located;
}

/**
 * Get template HTML
 *
 * @param string $template Template file path
 * @param array $args Variables to pass to template
 * @return string
 */
function yayrev_get_template_html(string $template, array $args = []): string {
    return (string) yayrev_get_template($template, $args, true);
}

/**
 * Format file size
 *
 * @param int $bytes File size in bytes
 * @return string
 */
function yayrev_format_file_size(int $bytes): string {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' bytes';
}

/**
 * Log debug message
 *
 * @param string $message Log message
 * @param array $context Additional context
 * @return void
 */
function yayrev_log(string $message, array $context = []): void {
    if (!defined('WP_DEBUG') || !WP_DEBUG) {
        return;
    }

    $log_message = '[YayReviews] ' . $message;

    if (!empty($context)) {
        $log_message .= ' | Context: ' . wp_json_encode($context);
    }

    error_log($log_message);
}

/**
 * Sanitize rating value
 *
 * @param mixed $rating Input rating
 * @return int Rating between 1-5
 */
function yayrev_sanitize_rating($rating): int {
    $rating = absint($rating);
    return max(1, min(5, $rating));
}

/**
 * Request path relative to the site root, without leading/trailing slashes.
 *
 * Parsed from the raw REQUEST_URI (not WP's resolved query vars) so the
 * pretty-URL routes (/reviews/{id}, /reviews/new, /store-reviews/{id}) keep
 * matching even when a page slug, EP_ROOT endpoint or theme rewrite flush
 * would otherwise claim the request. Subdirectory installs have home_url()'s
 * path stripped first.
 */
function yayrev_request_path(): string {
    $path = trim((string) parse_url(
        isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
        PHP_URL_PATH
    ), '/');

    $home_path = trim((string) parse_url(home_url(), PHP_URL_PATH), '/');
    if ($home_path !== '' && substr($path, 0, strlen($home_path) + 1) === $home_path . '/') {
        $path = trim(substr($path, strlen($home_path)), '/');
    }

    return $path;
}

/**
 * Check if current request is REST API
 *
 * @return bool
 */
function yayrev_is_rest_request(): bool {
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return true;
    }

    $prefix = rest_get_url_prefix();
    $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';

    return strpos($request_uri, $prefix) !== false;
}

if ( ! function_exists('yayrev_page_header') ) {
    /**
     * Open a plugin-rendered page (/reviews/new, /reviews/{id}, /store-reviews/{id})
     * with the active theme's header. Block themes have no header.php, so
     * get_header() would fall back to WP's bare theme-compat header - render the
     * theme's header template part inside the same document skeleton core uses
     * instead. Pair with yayrev_page_footer().
     */
    function yayrev_page_header(): void {
        if ( ! wp_is_block_theme() ) {
            get_header();
            return;
        }
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <?php wp_head(); ?>
        </head>
        <body <?php body_class(); ?>>
        <?php wp_body_open(); ?>
        <div class="wp-site-blocks">
        <?php block_template_part( 'header' ); ?>
        <?php
    }
}

if ( ! function_exists('yayrev_page_footer') ) {
    /** Close a page opened with yayrev_page_header(). */
    function yayrev_page_footer(): void {
        if ( ! wp_is_block_theme() ) {
            get_footer();
            return;
        }

        block_template_part( 'footer' );
        ?>
        </div>
        <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }
}

if ( ! function_exists('yayrev_review_ajax_submit_context') ) {
    /**
     * Signals that the current wp_new_comment() call comes from
     * NewReviewPageHooks::submit_review(), so ReviewFormHooks::die_with_validation_errors()
     * should throw instead of redirecting. Narrower than yayrev_is_rest_request()
     * on purpose - that heuristic could go true for an unrelated REST request and
     * make the classic product-page form throw uncaught (fatal).
     *
     * @param bool|null $set Internal: pass true/false to toggle. Leave null to read.
     */
    function yayrev_review_ajax_submit_context(?bool $set = null): bool {
        global $yayrev_review_ajax_submit_context;

        if ($set !== null) {
            $yayrev_review_ajax_submit_context = $set;
        }

        return (bool) $yayrev_review_ajax_submit_context;
    }
}

if ( ! function_exists('yayrev_run_review_submission') ) {
    /**
     * Run a review insertion (wp_new_comment() / wp_handle_comment_submission())
     * with the AJAX-submit context set, so ReviewFormHooks validation throws
     * ReviewValidationException instead of redirecting. The flag is always reset.
     *
     * @return mixed Whatever $submit returns.
     * @throws \YayRev\Support\ReviewValidationException
     */
    function yayrev_run_review_submission(callable $submit) {
        yayrev_review_ajax_submit_context(true);

        // WooCommerce's own preprocess_comment checks (rating required, verified
        // buyer) wp_die() with an HTML page, which the JSON client can't parse.
        // Route any wp_die() during the submission into the same exception.
        $die_handler = static function () {
            return static function ($message) {
                if (is_wp_error($message)) {
                    $message = $message->get_error_message();
                }
                throw new \YayRev\Support\ReviewValidationException(
                    new WP_Error('validation_error', wp_strip_all_tags((string) $message))
                );
            };
        };
        add_filter('wp_die_handler', $die_handler, PHP_INT_MAX);

        try {
            return $submit();
        } finally {
            remove_filter('wp_die_handler', $die_handler, PHP_INT_MAX);
            yayrev_review_ajax_submit_context(false);
        }
    }
}


if ( ! function_exists('yayrev_get_current_product') ) {
    function yayrev_get_current_product() {

        global $product;

        if (is_string($product) || ! $product) {
            $product_id = get_the_ID();
            $product = \wc_get_product($product_id);
        }

        if ( ! $product ) {
            return null;
        }

        if ( ! ( $product instanceof \WC_Product )) {
            return null;
        }

        return $product;

    }
}

if ( ! function_exists('yayrev_is_product_page') ) {
    function yayrev_is_product_page(): bool {
        global $wp_query, $yayrev_is_product_page;

        if ( \is_product() ) {
            return true;
        }

        return $yayrev_is_product_page || ( !\is_admin() && isset( $wp_query->query['product'] ) );
    }
}

/**
 * Format date according to display settings.
 *
 * IMPORTANT: $date MUST be GMT/UTC (e.g. comment_date_gmt). WordPress sets PHP's
 * default timezone to UTC, so the internal strtotime()/date_i18n() reads $date as
 * UTC and converts it to the site timezone for display. Passing a site-local value
 * (e.g. current_time('mysql') / store-review created_at) shifts the result by the
 * site offset — convert such values with get_gmt_from_date() before calling this.
 *
 * @param string $date   GMT/UTC date string.
 * @param string $format Date format (relative, short, long, absolute).
 * @return string Formatted date rendered in the site timezone.
 */
function yayrev_format_date(string $date, $format = null): string {
    if ( ! $format ) {
        $format = yayrev_get_setting('display.date_format', 'relative');
    }

    switch ($format) {
        case 'relative':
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

        case 'short':
            return date_i18n('M j, Y', strtotime($date));
        case 'long':
            return date_i18n('F j, Y', strtotime($date));
        default:
            return date_i18n(get_option('date_format'), strtotime($date));
    }
}

/**
 * Convert a stored 'Y-m-d H:i:s' timestamp to a machine-readable ISO 8601 string with
 * an explicit offset. Use for any value sent to JS (React admin `new Date()`) or a
 * `<time datetime>` attribute — a bare 'Y-m-d H:i:s' is not valid ISO 8601, parsers may
 * misread it as local, and Safari rejects the space-separated form outright.
 *
 * The offset attached depends on the value's stored base, which the caller declares:
 *  - $is_gmt = true  → value is UTC (comment_date_gmt, get_created_at_gmt(), date()-built
 *                      scheduled_at). Emits +00:00. This is the default.
 *  - $is_gmt = false → value is SITE-LOCAL (current_time('mysql')). Emits the site offset.
 *
 * @param string $value  Stored date string.
 * @param bool   $is_gmt Whether $value is UTC (default true) or site-local.
 * @return string ISO 8601 (e.g. 2026-07-08T07:14:00+00:00), or '' when empty/invalid.
 */
function yayrev_iso8601(string $value, bool $is_gmt = true): string {
    if ($value === '' || $value === '0000-00-00 00:00:00') {
        return '';
    }
    $dt = date_create($value, $is_gmt ? new \DateTimeZone('UTC') : wp_timezone());
    return $dt ? $dt->format('c') : '';
}

/**
 * Render a browser-localizable <time> tag for storefront dates.
 *
 * The tag body is the usual site-timezone text (what no-JS visitors and crawlers
 * see); assets/js/frontend/time-localizer.js rewrites it in the visitor's own
 * timezone at view time, which also un-freezes relative dates served from page
 * caches. Returns markup — echo WITHOUT esc_html().
 *
 * @param string $value Stored 'Y-m-d H:i:s' date string.
 * @param array  $args {
 *     @type bool        $is_gmt Whether $value is UTC (default true) or site-local
 *                               (current_time('mysql')). Same contract as yayrev_iso8601().
 *     @type string|null $format relative|short|long|default|datetime|hybrid|ymd.
 *                               Null → the display.date_format setting. 'datetime' adds
 *                               the site time_format (e.g. vendor dashboard). 'hybrid'
 *                               and 'ymd' (store reviews) require an explicit $text —
 *                               the derived fallback only understands the other keys.
 *     @type string|null $text   Fallback text override. Null → derive from $value.
 *                               An explicit '' suppresses the tag entirely: empty
 *                               fallback means "hidden by settings", and emitting a
 *                               bare tag would let the localizer resurrect the date.
 *     @type string      $class  Extra CSS class(es) on the tag.
 * }
 * @return string <time> markup, or the escaped fallback text when $value is empty/invalid.
 */
function yayrev_time_tag(string $value, array $args = []): string {
    $is_gmt = $args['is_gmt'] ?? true;
    $format = $args['format'] ?? yayrev_get_setting('display.date_format', 'relative');
    $class  = $args['class'] ?? '';
    $text   = $args['text'] ?? null;

    $iso = yayrev_iso8601($value, $is_gmt);

    if (null === $text) {
        if ('' === $iso) {
            $text = '';
        } else {
            // yayrev_format_date() requires UTC input; normalize site-local values first.
            $gmt_value = $is_gmt ? $value : get_gmt_from_date($value);
            // date_i18n(fmt, strtotime($x)) round-trips $x's wall clock without
            // timezone conversion (wp-includes/functions.php date_i18n legacy
            // branch), so the date+time fallback needs the site-local wall clock.
            $text = 'datetime' === $format
                ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime(get_date_from_gmt($gmt_value)))
                : yayrev_format_date($gmt_value, $format);
        }
    }

    if ('' === $iso || '' === $text) {
        return esc_html($text);
    }

    return sprintf(
        '<time datetime="%s" data-yayrev-format="%s"%s>%s</time>',
        esc_attr($iso),
        esc_attr($format),
        '' !== $class ? ' class="' . esc_attr($class) . '"' : '',
        esc_html($text)
    );
}

/**
 * Display review form widget
 *
 * Helper function for theme developers to render the review form widget.
 *
 * @param array $args {
 *     Optional. Widget arguments.
 *
 *     @type int|string $product_id       Product ID or 'auto' to auto-detect. Default 'auto'.
 *     @type string     $mode             Display mode: 'inline' or 'popup'. Default 'inline'.
 *     @type string     $button_text      Custom text for popup trigger button.
 *     @type string     $button_class     Additional CSS class for popup trigger button.
 *     @type string     $already_reviewed Behavior when user already reviewed: 'message', 'display_user_reviews_link', 'hide', 'allow_new_review'. Default 'message'.
 *     @type string     $redirect         URL to redirect after successful submission.
 *     @type string     $success_msg      Custom success message.
 * }
 * @return void
 */
function yayrev_review_form(array $args = []): void {
    $defaults = [
        'product_id'       => 'auto',
        'mode'             => 'inline',
        'button_text'      => '',
        'button_class'     => '',
        'already_reviewed' => 'message',
        'redirect'         => '',
        'success_msg'      => '',
    ];

    $args = wp_parse_args($args, $defaults);

    // Use the shortcode
    echo do_shortcode('[yayrev_review_form' .
        ' product_id="' . esc_attr($args['product_id']) . '"' .
        ' mode="' . esc_attr($args['mode']) . '"' .
        ' button_text="' . esc_attr($args['button_text']) . '"' .
        ' button_class="' . esc_attr($args['button_class']) . '"' .
        ' already_reviewed="' . esc_attr($args['already_reviewed']) . '"' .
        ' redirect="' . esc_attr($args['redirect']) . '"' .
        ' success_msg="' . esc_attr($args['success_msg']) . '"' .
        ']'
    );
}