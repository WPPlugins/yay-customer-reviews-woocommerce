<?php
/**
 * Testimonial Card - Single testimonial display
 *
 * @var \YayRev\Models\Review $review Review object
 * @var array                 $atts   Shortcode attributes
 * @var int                   $index  Card index
 */

defined('ABSPATH') || exit;

$review_id = $review->get_id();
$rating = $review->get_rating();
$content = $review->get_content();
$author = $review->get_author();
$product = $review->product;
$is_verified = $review->is_verified_purchase();
$excerpt_length = (int) $atts['excerpt_length'];

// Rating type service for custom rating display
$product_id = $review->get_product_id();
$rating_type_service = yayrev_container()->get(\YayRev\Services\RatingTypeService::class);
$rating_type = $rating_type_service->get_for_product($product_id);

// Truncate review text
$is_truncated = mb_strlen($content) > $excerpt_length;
$truncated = $is_truncated
    ? mb_substr($content, 0, $excerpt_length) . "\xe2\x80\xa6"
    : $content;
$product_url = $product ? ($product['url'] ?? '') : '';
?>
<div class="yayrev-testimonial-card" role="group"
     aria-label="<?php printf(esc_attr__('Testimonial by %s', 'yay-customer-reviews-woocommerce'), esc_attr($author)); ?>">

    <!-- Rating -->
    <?php if ($rating > 0) : ?>
        <div class="yayrev-testimonial-card__rating">
            <?php echo $rating_type_service->render_rating_html($rating, $rating_type, 'yayrev-testimonial-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    <?php endif; ?>

    <!-- Quote -->
    <blockquote class="yayrev-testimonial-card__quote">
        <p><?php echo esc_html($truncated); ?></p>
        <?php if ($is_truncated && $product_url): ?>
            <a href="<?php echo esc_url($product_url . '#reviews'); ?>" class="yayrev-testimonial-card__readmore">
                <?php esc_html_e('Read more', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        <?php endif; ?>
    </blockquote>

    <!-- Author -->
    <footer class="yayrev-testimonial-card__footer">
        <cite class="yayrev-testimonial-card__author">
            <span class="yayrev-testimonial-card__name"><?php echo esc_html($author); ?></span>
            <?php if ($atts['show_verified'] && $is_verified): ?>
                <span class="yayrev-testimonial-card__verified">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                    </svg>
                    <?php esc_html_e('Verified', 'yay-customer-reviews-woocommerce'); ?>
                </span>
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
</div>
