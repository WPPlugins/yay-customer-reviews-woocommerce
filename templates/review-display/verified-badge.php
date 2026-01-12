<?php
/**
 * Verified purchase badge template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-display/verified-badge.php
 *
 * @var WP_Comment $comment Comment object
 */

defined('ABSPATH') || exit;

$html = sprintf(
    '<span class="yayrev-verified-badge">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
        </svg>
        %s
    </span>',
    esc_html__('Verified Purchase', 'yay-customer-reviews-woocommerce')
);

echo apply_filters('yayrev_verified_badge_html', $html, $comment);
