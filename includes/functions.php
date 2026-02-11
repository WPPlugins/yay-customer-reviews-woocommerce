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
    return yayrev_container()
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
 * Format date according to display settings
 *
 * @param string $date Date string (typically from comment_date_gmt)
 * @param string $format Date format (relative, short, long, absolute)
 * @return string Formatted date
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
 *     @type string     $already_reviewed Behavior when user already reviewed: 'message', 'edit', 'hide'. Default 'message'.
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