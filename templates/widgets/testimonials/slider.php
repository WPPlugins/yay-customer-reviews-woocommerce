<?php
/**
 * Testimonial Slider - Main container
 *
 * @var array $reviews Array of normalized testimonial data (see TestimonialShortcode)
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
<div class="yayrev-testimonials"
     data-autoplay="<?php echo esc_attr($autoplay); ?>"
     data-speed="<?php echo esc_attr($speed); ?>"
     data-count="<?php echo esc_attr($count); ?>"
     data-slides-per-view="<?php echo esc_attr($atts['slides_per_view']); ?>"
     role="region"
     aria-label="<?php esc_attr_e('Customer Testimonials', 'yay-customer-reviews-woocommerce'); ?>"
     tabindex="0">

    <div class="yayrev-testimonials__viewport">
        <div class="yayrev-testimonials__track">
            <?php foreach ($reviews as $index => $review): ?>
                <?php yayrev_get_template('widgets/testimonials/card.php', [
                    'review' => $review,
                    'atts'   => $atts,
                    'index'  => $index,
                ]); ?>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($count > 1): ?>
        <button type="button" class="yayrev-testimonials__nav yayrev-testimonials__prev"
                aria-label="<?php esc_attr_e('Previous', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </button>
        <button type="button" class="yayrev-testimonials__nav yayrev-testimonials__next"
                aria-label="<?php esc_attr_e('Next', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m9 18 6-6-6-6"/>
            </svg>
        </button>

        <div class="yayrev-testimonials__dots" role="tablist"
             aria-label="<?php esc_attr_e('Testimonial pages', 'yay-customer-reviews-woocommerce'); ?>">
        </div>
    <?php endif; ?>
</div>
