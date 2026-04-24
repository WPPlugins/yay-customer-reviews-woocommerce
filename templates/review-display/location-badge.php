<?php
/**
 * Reviewer location badge template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-display/location-badge.php
 *
 * @var WP_Comment $comment         Comment object
 * @var string     $country_code    ISO 3166-1 alpha-2 country code (e.g., "US")
 * @var string     $country_name    Full country name (e.g., "United States")
 * @var string     $location_display Formatted display string (flag image + country name)
 */

defined('ABSPATH') || exit;

// Don't render if no location
if (empty($country_code)) {
    return;
}

$allowed_html = [
    'img' => [
        'class'   => true,
        'src'     => true,
        'srcset'  => true,
        'width'   => true,
        'height'  => true,
        'alt'     => true,
        'loading' => true,
    ],
];

$html = sprintf(
    '<span class="yayrev-location-badge" title="%s" data-country="%s">%s</span>',
    esc_attr($country_name),
    esc_attr($country_code),
    wp_kses($location_display, $allowed_html)
);

echo apply_filters('yayrev_location_badge_html', $html, $comment, $country_code, $country_name);
