<?php
/**
 * Rating Summary — "N% of customers recommend the product" line.
 *
 * @var array $summary              Summary data from RatingSummaryService
 * @var bool  $show_recommendation  Whether to show the line at all
 */

defined('ABSPATH') || exit;

$total = $summary['total_reviews'];
$recommendation_pct = $summary['recommendation_pct'];
?>
    <?php if ($show_recommendation && $total > 0) : ?>
    <!-- Recommendation Section -->
    <div class="yayrev-rating-summary__recommend">
        <span class="yayrev-rating-summary__recommend-pct"><?php echo esc_html($recommendation_pct); ?>%</span>
        <span class="yayrev-rating-summary__recommend-text"><?php esc_html_e('of customers recommend the product', 'yay-customer-reviews-woocommerce'); ?></span>
    </div>
    <?php endif; ?>
