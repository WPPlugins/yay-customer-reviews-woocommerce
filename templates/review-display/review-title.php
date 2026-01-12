<?php
/**
 * Review title display template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-display/review-title.php
 *
 * @var string      $title   Review title
 * @var WP_Comment  $comment Comment object
 */

defined('ABSPATH') || exit;

$html = sprintf(
    '<h4 class="yayrev-review-title">%s</h4>',
    esc_html($title)
);

echo apply_filters('yayrev_review_title_html', $html, $title, $comment);
