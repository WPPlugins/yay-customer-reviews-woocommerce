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

        <div class="yayrev-store-summary__bars">
            <?php $min_star = isset($min_rating) && $min_rating > 0 ? $min_rating : 0; ?>
            <?php for ($i = 5; $i >= 1; $i--) : ?>
                <?php
                // Show empty bars for ratings below min_rating
                $count = ($min_star > 0 && $i < $min_star) ? 0 : ($rating_distribution[$i] ?? 0);
                $percent = $total_reviews > 0 ? ($count / $total_reviews) * 100 : 0;
                ?>
                <button type="button" class="yayrev-store-summary__bar" data-rating="<?php echo $i; ?>">
                    <span class="yayrev-store-summary__bar-label">
                        <?php echo $i; ?>
                        <svg class="yayrev-star-icon" width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                        </svg>
                    </span>
                    <div class="yayrev-store-summary__bar-track">
                        <div class="yayrev-store-summary__bar-fill" style="width: <?php echo esc_attr($percent); ?>%"></div>
                    </div>
                    <span class="yayrev-store-summary__bar-count"><?php echo esc_html($count); ?></span>
                </button>
            <?php endfor; ?>
        </div>
    </div>
</div>
