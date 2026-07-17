<?php
/**
 * Store Reviews Rating Summary Template
 *
 * @var float $average_rating
 * @var int $total_reviews
 * @var array $rating_distribution
 * @var string $vendor_name
 * @var int $min_rating
 */

defined('ABSPATH') || exit;

use YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService;

if ($total_reviews === 0) {
    return;
}

// Default stars type for the single-icon bar labels.
$store_rating_type = yayrev_rating_type();
?>

<div class="yayrev-store-summary">
    <div class="yayrev-store-summary__header">
        <h3 class="yayrev-store-summary__title">
            <?php
            printf(
                esc_html__('Customer Reviews for %s', 'yay-customer-reviews-woocommerce'),
                esc_html($vendor_name)
            );
            ?>
        </h3>
    </div>

    <div class="yayrev-store-summary__content">
        <div class="yayrev-store-summary__score">
            <span class="yayrev-store-summary__avg"><?php echo esc_html(number_format($average_rating, 1)); ?></span>
            <div class="yayrev-store-summary__stars">
                <?php echo StoreReviewDisplayService::render_stars($average_rating); ?>
            </div>
            <span class="yayrev-store-summary__count">
                <?php
                printf(
                    esc_html(_n('Based on %d review', 'Based on %d reviews', $total_reviews, 'yay-customer-reviews-woocommerce')),
                    $total_reviews
                );
                ?>
            </span>
        </div>

        <?php
        yayrev_distribution_bars([
            'container_class' => 'yayrev-store-summary__bars',
            'distribution'    => $rating_distribution,
            'total'           => $total_reviews,
            'min_rating'      => isset($min_rating) ? (int) $min_rating : 0,
            'bar_hook_class'  => 'yayrev-store-summary__bar',
            'rating_type'     => $store_rating_type,
        ]);
        ?>
    </div>
</div>
