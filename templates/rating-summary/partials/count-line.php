<?php
/**
 * Rating Summary — "Based on N reviews" line.
 *
 * @var array $summary Summary data from RatingSummaryService
 */

defined('ABSPATH') || exit;

$total = $summary['total_reviews'];
?>
        <span class="yayrev-rating-summary__count">
            <?php
            printf(
                esc_html(_n('Based on %s review', 'Based on %s reviews', $total, 'yay-customer-reviews-woocommerce')),
                number_format_i18n($total)
            );
            ?>
        </span>
