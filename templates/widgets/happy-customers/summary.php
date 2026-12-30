<?php
/**
 * Happy Customers Widget - Summary Header (average + distribution bars + optional media wall)
 *
 * @var array $stats      ['average', 'total', 'distribution' => [5..1 => count], 'product_count', 'store_count']
 * @var array $wall_media Wall media items (empty array hides the wall column)
 * @var array $atts       Shortcode attributes (rating_mode 'exact' makes the bars static)
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

if (empty($stats) || $stats['total'] === 0) {
    return;
}

$average      = (float) $stats['average'];
$total        = (int) $stats['total'];
$distribution = $stats['distribution'];
$max_bucket   = max(1, max($distribution));

// Bars + hero use the default stars type so the summary matches the rating UI.
$bar_rating_type = yayrev_rating_type();

// An exact-rating widget (rating_mode="exact") shows one rating, so its bars are static, not filters.
$bars_filter = ($atts['rating_mode'] ?? 'min') !== 'exact';
?>

<div class="yayrev-hc__summary">
    <div class="yayrev-hc__hero">
        <div class="yayrev-hc__hero-stars" role="img" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: average rating */ __('Rated %s out of 5', 'yay-customer-reviews-woocommerce'), number_format_i18n($average, 1))); ?>">
            <?php echo yayrev_rating_html($average, $bar_rating_type, 'yayrev-hc__hero-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <div class="yayrev-hc__hero-meta">
            <span class="yayrev-hc__hero-average"><?php echo esc_html(number_format_i18n($average, 1)); ?></span>
            <span class="yayrev-hc__hero-count">
                <?php
                printf(
                    /* translators: %s: review count */
                    esc_html(_n('(%s review)', '(%s reviews)', $total, 'yay-customer-reviews-woocommerce')),
                    esc_html(number_format_i18n($total))
                );
                ?>
            </span>
        </div>
    </div>

    <div class="yayrev-hc__overview">
        <?php
        yayrev_distribution_bars(array_merge([
            'container_class'   => 'yayrev-hc__bars',
            'container_aria'    => $bars_filter ? __('Filter reviews by rating', 'yay-customer-reviews-woocommerce') : '',
            'distribution'      => $distribution,
            'max_bucket'        => $max_bucket,
            'bar_hook_class'    => 'yayrev-hc__bar',
            'aria_label_format' => __('%1$d star reviews: %2$d', 'yay-customer-reviews-woocommerce'),
            'rating_type'       => $bar_rating_type,
        ], $bars_filter ? [] : [
            // 'levels' mode without a filter renders plain <div> bars with no data-rating.
            'data_mode'      => 'levels',
            'filter_enabled' => false,
        ]));
        ?>

        <?php if (!empty($wall_media)) : ?>
            <?php yayrev_get_template('widgets/happy-customers/media-wall.php', [
                'wall_media'         => $wall_media,
                'wall_counts'        => $wall_counts ?? [],
                'wall_preview_count' => $wall_preview_count ?? 6,
            ]); ?>
        <?php endif; ?>
    </div>
</div>
