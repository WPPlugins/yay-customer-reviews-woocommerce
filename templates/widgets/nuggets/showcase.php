<?php
/**
 * Nuggets showcase widget — wrapper, item loop and slider nav.
 * Each card is rendered by widgets/nuggets/item.php; the root's
 * `yayrev-nuggets--{layout}` class selects the look in nuggets.css /
 * nuggets-designs.css, and `data-slider` marks the slider family for
 * nuggets-slider.js.
 *
 * @var \YayRev\Premium\Nuggets\Models\Nugget[] $nuggets
 * @var array<int,string> $avatars Pre-rendered avatar HTML keyed by nugget id; empty when show_avatar is off
 * @var string $review_type Widget-level selection: product|store|all (each $nugget also
 *                          carries its own review_type; per-card branches key off that).
 * @var string $layout  One of NuggetsShortcode::LAYOUTS
 * @var bool   $is_slider Whether $layout shows one card at a time (nav + slider JS)
 * @var int    $columns
 * @var string $card_bg
 * @var string $text_color
 * @var string $accent_color
 * @var bool   $show_reviewer
 * @var bool   $show_product Product/store line; the spotlight layout always shows it (its image panel needs a name)
 * @var bool   $show_topics Whether to show the "Topics in this review" topics line
 */

defined('ABSPATH') || exit;

// Spotlight's image panel is only meaningful with the product/store name beside it.
$show_product = $show_product || 'spotlight' === $layout;

$style = sprintf(
    '--yayrev-nugget-bg:%s;--yayrev-nugget-text:%s;--yayrev-nugget-accent:%s;--yayrev-nugget-cols:%d;',
    esc_attr($card_bg),
    esc_attr($text_color),
    esc_attr($accent_color),
    (int) $columns
);
?>
<div class="yayrev-nuggets yayrev-nuggets--<?php echo esc_attr($layout); ?>"<?php echo $is_slider ? ' data-slider' : ''; ?> style="<?php echo esc_attr($style); ?>">
	<div class="yayrev-nuggets__track">
		<?php foreach ($nuggets as $nugget) : ?>
			<?php yayrev_get_template('widgets/nuggets/item.php', [
				'nugget'        => $nugget,
				'layout'        => $layout,
				'avatar_html'   => $avatars[$nugget->id] ?? '',
				'show_reviewer' => $show_reviewer,
				'show_product'  => $show_product,
				'show_topics'   => $show_topics,
			]); ?>
		<?php endforeach; ?>
	</div>
	<?php if ($is_slider && count($nuggets) > 1) : ?>
		<div class="yayrev-nuggets__nav">
			<button type="button" class="yayrev-nuggets__nav-btn yayrev-nuggets__nav-btn--prev" aria-label="<?php esc_attr_e('Previous', 'yay-customer-reviews-woocommerce'); ?>">&lsaquo;</button>
			<button type="button" class="yayrev-nuggets__nav-btn yayrev-nuggets__nav-btn--next" aria-label="<?php esc_attr_e('Next', 'yay-customer-reviews-woocommerce'); ?>">&rsaquo;</button>
		</div>
	<?php endif; ?>
</div>
