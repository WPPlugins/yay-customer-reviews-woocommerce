<?php
/**
 * Floating Review Button — product page deep-link to reviews or review form.
 *
 * @var WC_Product $product         Current product.
 * @var int        $review_count    Number of approved reviews.
 * @var float      $average_rating  Product average rating (0–5).
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$has_reviews = $review_count > 0;
?>

<button type="button"
        class="yayrev-anchor-btn <?php echo $has_reviews ? 'yayrev-anchor-btn--has-reviews' : 'yayrev-anchor-btn--no-reviews'; ?>"
        data-has-reviews="<?php echo $has_reviews ? '1' : '0'; ?>"
        aria-label="<?php echo $has_reviews ? esc_attr__('View customer reviews', 'yay-customer-reviews-woocommerce') : esc_attr__('Write a review', 'yay-customer-reviews-woocommerce'); ?>">

    <?php if ($has_reviews) : ?>
        <div class="yayrev-anchor-btn__rating">
            <?php
            echo wc_get_rating_html($average_rating, $review_count); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            ?>
            <span class="yayrev-anchor-btn__score"><?php echo esc_html(number_format((float) $average_rating, 1)); ?></span>
        </div>
    <?php else : ?>
        <svg class="yayrev-anchor-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
        </svg>
        <span class="yayrev-anchor-btn__text"><?php esc_html_e('Write a review', 'yay-customer-reviews-woocommerce'); ?></span>
    <?php endif; ?>
</button>
