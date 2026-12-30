<?php
/**
 * All Reviews Widget - Review count, as "1–10 of 100 reviews"
 *
 * Rendered on page load (layout.php) and in the filter REST response, so the
 * header stays right after AJAX paging and filtering.
 *
 * @var int $total    Total reviews matching the filters
 * @var int $current  Current page (1-based)
 * @var int $per_page Reviews per page
 * @var int $shown    Reviews on the current page
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$total = (int) $total;
$shown = (int) $shown;
$from  = (max(1, (int) $current) - 1) * max(1, (int) $per_page) + 1;
$to    = $from + $shown - 1;

if ($total < 1 || $shown < 1) {
    printf(
        /* translators: %s: review count */
        esc_html(_n('%s review', '%s reviews', $total, 'yay-customer-reviews-woocommerce')),
        '<strong>' . esc_html(number_format_i18n($total)) . '</strong>'
    );
    return;
}

$range = $from === $to
    ? number_format_i18n($from)
    : number_format_i18n($from) . '–' . number_format_i18n($to);

printf(
    /* translators: 1: reviews shown on this page, e.g. "1–10", 2: total review count */
    esc_html(_n('%1$s of %2$s review', '%1$s of %2$s reviews', $total, 'yay-customer-reviews-woocommerce')),
    '<strong>' . esc_html($range) . '</strong>',
    esc_html(number_format_i18n($total))
);
