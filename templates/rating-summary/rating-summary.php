<?php
/**
 * Rating Summary Template
 *
 * Displays overall rating summary with breakdown bars above reviews
 *
 * @var array $summary         Summary data from RatingSummaryService
 * @var int   $product_id      Product ID
 * @var bool  $show_recommendation  Whether to show recommendation percentage
 * @var bool  $filter_enabled  Whether clicking bars filters reviews
 * @var int   $current_filter  Current rating filter (0 = none)
 */

defined('ABSPATH') || exit;

$average = $summary['average_rating'];
$total = $summary['total_reviews'];
$distribution = $summary['distribution'];
$percentages = $summary['percentages'];
$recommendation_pct = $summary['recommendation_pct'];
$rating_type = $summary['rating_type'];
$display_icons = $summary['display_icons'];
$fill_percentages = $summary['fill_percentages'] ?? [];
$levels = $summary['levels'];
$display_mode = $rating_type['display_mode'] ?? 'progressive';
?>

<div class="yayrev-rating-summary" data-product-id="<?php echo esc_attr($product_id); ?>">
    <!-- Average Score Section -->
    <div class="yayrev-rating-summary__average">
        <div class="yayrev-rating-summary__score-wrapper">
            <span class="yayrev-rating-summary__score"><?php echo esc_html(number_format($average, 1)); ?></span>
            <div class="yayrev-rating-summary__stars yayrev-rating-summary__stars--<?php echo esc_attr($display_mode); ?>">
                <?php
                // Average rating stars via the central renderer.
                echo yayrev_rating_html((float) $average, $rating_type, 'yayrev-rating-summary__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </div>
        </div>
        <span class="yayrev-rating-summary__count">
            <?php
            printf(
                esc_html(_n('Based on %s review', 'Based on %s reviews', $total, 'yay-customer-reviews-woocommerce')),
                number_format_i18n($total)
            );
            ?>
        </span>
    </div>

    <!-- Rating Bars Section -->
    <?php
    yayrev_distribution_bars([
        'container_class' => 'yayrev-rating-summary__bars',
        'container_aria'  => __('Rating distribution', 'yay-customer-reviews-woocommerce'),
        'distribution'    => $distribution,
        'percentages'     => $percentages,
        'levels'          => $levels,
        'data_mode'       => 'levels',
        'filter_enabled'  => $filter_enabled,
        'current_filter'  => $current_filter,
        'rating_type'     => $rating_type,
    ]);
    ?>

    <?php if ($show_recommendation && $total > 0) : ?>
    <!-- Recommendation Section -->
    <div class="yayrev-rating-summary__recommend">
        <span class="yayrev-rating-summary__recommend-pct"><?php echo esc_html($recommendation_pct); ?>%</span>
        <span class="yayrev-rating-summary__recommend-text"><?php esc_html_e('of customers recommend the product', 'yay-customer-reviews-woocommerce'); ?></span>
    </div>
    <?php endif; ?>
</div>
