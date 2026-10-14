<?php
/**
 * Testimonial Card - Single testimonial display
 *
 * One rendering path shared by both product and store reviews: the shortcode's
 * data-fetching layer normalizes either source into this same shape before the
 * template ever sees it (see TestimonialShortcode::normalize_product_review()
 * and normalize_store_review()).
 *
 * @var array $review Normalized testimonial data: id, source ('product'|'store'), rating,
 *                     content, author, is_verified, product (array|null), rating_type, review_url
 * @var array $atts   Shortcode attributes
 * @var int   $index  Card index
 */

defined('ABSPATH') || exit;

$rating = $review['rating'];
$content = $review['content'];
$author = $review['author'];
$product = $review['product'];
$is_verified = $review['is_verified'];
$rating_type = $review['rating_type'];
$review_url = $review['review_url'];
$excerpt_length = (int) $atts['excerpt_length'];

// Truncate review text
$is_truncated = mb_strlen($content) > $excerpt_length;
$truncated = $is_truncated
    ? mb_substr($content, 0, $excerpt_length) . "\xe2\x80\xa6"
    : $content;
$product_url = $product ? ($product['url'] ?? '') : '';
// Store reviews live in their own table: their IDs are not comment IDs, so no
// review topics lookup and no related-reviews button for them.
$is_product_review = ($review['source'] ?? 'product') === 'product';
?>
<div class="yayrev-testimonial-card" role="group"
     aria-label="<?php printf(esc_attr__('Testimonial by %s', 'yay-customer-reviews-woocommerce'), esc_attr($author)); ?>">

    <!-- Rating -->
    <?php if ($rating > 0) : ?>
        <div class="yayrev-testimonial-card__rating">
            <?php echo yayrev_rating_html($rating, $rating_type, 'yayrev-testimonial-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    <?php endif; ?>

    <!-- Quote -->
    <blockquote class="yayrev-testimonial-card__quote">
        <p><?php echo esc_html($truncated); ?></p>
        <?php if ($is_truncated && $review_url): ?>
            <a href="<?php echo esc_url($review_url); ?>" class="yayrev-testimonial-card__readmore">
                <?php esc_html_e('Read more', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        <?php endif; ?>
    </blockquote>

    <?php if (!empty($atts['show_topics']) && $is_product_review) { do_action('yayrev_widget_review_after_content', (int) $review['id']); } ?>

    <!-- Author -->
    <footer class="yayrev-testimonial-card__footer">
        <cite class="yayrev-testimonial-card__author">
            <span class="yayrev-testimonial-card__name"><?php echo esc_html($author); ?></span>
            <?php if ($atts['show_verified'] && $is_verified): ?>
                <?php yayrev_verified_badge(); ?>
            <?php endif; ?>
        </cite>

        <?php if ($atts['show_product'] && $product): ?>
            <a href="<?php echo esc_url($product_url); ?>" class="yayrev-testimonial-card__product">
                <?php if (!empty($product['image'])): ?>
                    <img src="<?php echo esc_url($product['image']); ?>"
                         alt="<?php echo esc_attr($product['name'] ?? ''); ?>"
                         class="yayrev-testimonial-card__product-img"
                         width="24" height="24" loading="lazy" />
                <?php endif; ?>
                <span><?php echo esc_html($product['name'] ?? ''); ?></span>
            </a>
        <?php endif; ?>
    </footer>

    <?php ?>
</div>
