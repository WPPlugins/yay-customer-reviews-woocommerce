<?php
/**
 * Review Form Widget - Other Reviews Notice
 *
 * Optional banner pointing shoppers to the product's existing reviews.
 * Hidden entirely when the shortcode's `other_reviews_text` attribute is empty (default)
 * or when the product has no other reviews yet.
 *
 * @var WC_Product $product Product object
 * @var array      $atts    Shortcode attributes
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$other_reviews_text = trim((string) ($atts['other_reviews_text'] ?? ''));
$review_count = $product->get_review_count();
if ($other_reviews_text === '' || $review_count === 0) {
    return;
}

$notice_text = str_replace('{count}', number_format_i18n($review_count), $other_reviews_text);
$reviews_url = $product->get_permalink() . '#reviews';
?>
<div class="yayrev-review-form__other-reviews-notice">
    <span class="yayrev-review-form__other-reviews-text"><?php echo esc_html($notice_text); ?></span>
    <a href="<?php echo esc_url($reviews_url); ?>" class="yayrev-review-form__other-reviews-link">
        <?php esc_html_e('See all', 'yay-customer-reviews-woocommerce'); ?>
    </a>
</div>
