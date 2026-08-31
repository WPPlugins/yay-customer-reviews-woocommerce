<?php
/**
 * Nuggets showcase widget template.
 * Design: minimal testimonial card — serif quote glyph (accent) + bold content
 * + small stars + reviewer name; slider nav = minimal chevrons bottom-right.
 *
 * @var \YayRev\Premium\Nuggets\Models\Nugget[] $nuggets
 * @var string $review_type Widget-level selection: product|store|all (each $nugget also
 *                          carries its own review_type; per-card branches key off that).
 * @var string $layout  slider|grid|masonry
 * @var int    $columns
 * @var string $card_bg
 * @var string $text_color
 * @var string $accent_color
 * @var bool   $show_reviewer
 * @var bool   $show_product
 * @var bool   $show_topics Whether to show the "Also mentioned" topics line
 */

defined('ABSPATH') || exit;

$style = sprintf(
    '--yayrev-nugget-bg:%s;--yayrev-nugget-text:%s;--yayrev-nugget-accent:%s;--yayrev-nugget-cols:%d;',
    esc_attr($card_bg),
    esc_attr($text_color),
    esc_attr($accent_color),
    (int) $columns
);
?>
<div class="yayrev-nuggets yayrev-nuggets--<?php echo esc_attr($layout); ?>" style="<?php echo esc_attr($style); ?>">
	<div class="yayrev-nuggets__track">
		<?php foreach ($nuggets as $nugget) : ?>
			<div class="yayrev-nuggets__item">
				<span class="yayrev-nuggets__quote" aria-hidden="true">&ldquo;</span>
				<p class="yayrev-nuggets__content"><?php if ($nugget->has_text_before) : ?>&hellip;<?php endif; ?><?php echo esc_html($nugget->display_content); ?><?php if ($nugget->has_text_after) : ?>&hellip;<?php endif; ?></p>
				<div class="yayrev-nuggets__meta">
					<span class="yayrev-nuggets__stars" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: star rating */ __('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $nugget->rating)); ?>">
						<?php echo yayrev_rating_html((float) $nugget->rating, null, 'yayrev-nuggets__rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
					<?php if ($show_reviewer && '' !== $nugget->reviewer_name) : ?>
						<span class="yayrev-nuggets__reviewer"><?php echo esc_html($nugget->reviewer_name); ?></span>
					<?php endif; ?>
				</div>
				<?php
				// Review Topics (yayrev_review_topic_assignments) keys on comment_id and is
				// product-only. Store review ids are an independent sequence and WILL collide
				// with product comment ids, so this hook must never fire for a store nugget.
				if ($show_topics && $nugget->review_id && 'product' === $nugget->review_type) {
					do_action('yayrev_widget_review_after_content', (int) $nugget->review_id);
				}
				?>
				<?php if ($show_product && $nugget->product_id) : ?>
					<a class="yayrev-nuggets__product" href="<?php echo esc_url(get_permalink($nugget->product_id)); ?>">
						<?php if ($nugget->product_image) : ?>
							<img src="<?php echo esc_url($nugget->product_image); ?>" alt="<?php echo esc_attr($nugget->product_name); ?>" loading="lazy" />
						<?php endif; ?>
						<span><?php echo esc_html($nugget->product_name); ?></span>
					</a>
				<?php elseif ($show_product && 'store' === $nugget->review_type) : ?>
					<span class="yayrev-nuggets__store">
						<span><?php echo get_bloginfo('name'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_bloginfo('name') already returns HTML-entity-encoded text (WP core's sanitize_option() runs esc_html() on blogname at save time); re-escaping here double-encodes special characters (e.g. "Daisy&#039;s Store" shows literally instead of "Daisy's Store"). ?></span>
						<?php if ('' !== $nugget->store_review_title) : ?>
							<span class="yayrev-nuggets__store-title"><?php echo esc_html($nugget->store_review_title); ?></span>
						<?php endif; ?>
					</span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ('slider' === $layout && count($nuggets) > 1) : ?>
		<div class="yayrev-nuggets__nav">
			<button type="button" class="yayrev-nuggets__nav-btn yayrev-nuggets__nav-btn--prev" aria-label="<?php esc_attr_e('Previous', 'yay-customer-reviews-woocommerce'); ?>">&lsaquo;</button>
			<button type="button" class="yayrev-nuggets__nav-btn yayrev-nuggets__nav-btn--next" aria-label="<?php esc_attr_e('Next', 'yay-customer-reviews-woocommerce'); ?>">&rsaquo;</button>
		</div>
	<?php endif; ?>
</div>
