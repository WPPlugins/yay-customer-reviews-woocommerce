<?php
/**
 * Review Gallery Slider - Main container
 *
 * @var array $reviews Array of enriched review data (review, media_items, media_count, product_url)
 * @var array $atts    Shortcode attributes
 */

defined('ABSPATH') || exit;

if (empty($reviews)) {
    return;
}

$autoplay = $atts['autoplay'] ? 'true' : 'false';
$speed = (int) $atts['speed'];
$count = count($reviews);
?>
<div class="yayrev-review-gallery"
     data-autoplay="<?php echo esc_attr($autoplay); ?>"
     data-speed="<?php echo esc_attr($speed); ?>"
     data-count="<?php echo esc_attr($count); ?>"
     data-slides-per-view="<?php echo esc_attr($atts['slides_per_view']); ?>"
     role="region"
     aria-label="<?php esc_attr_e('Customer Photo Reviews', 'yay-customer-reviews-woocommerce'); ?>"
     tabindex="0">

    <div class="yayrev-review-gallery__viewport">
        <div class="yayrev-review-gallery__track">
            <?php foreach ($reviews as $index => $review_data): ?>
                <?php yayrev_get_template('widgets/review-gallery/card.php', [
                    'review_data' => $review_data,
                    'atts'        => $atts,
                    'index'       => $index,
                ]); ?>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($count > 1): ?>
        <button type="button" class="yayrev-review-gallery__nav yayrev-review-gallery__prev"
                aria-label="<?php esc_attr_e('Previous', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </button>
        <button type="button" class="yayrev-review-gallery__nav yayrev-review-gallery__next"
                aria-label="<?php esc_attr_e('Next', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m9 18 6-6-6-6"/>
            </svg>
        </button>

        <div class="yayrev-review-gallery__dots" role="tablist"
             aria-label="<?php esc_attr_e('Gallery pages', 'yay-customer-reviews-woocommerce'); ?>">
        </div>
    <?php endif; ?>
</div>
