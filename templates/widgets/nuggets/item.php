<?php
/**
 * One nugget card inside the showcase widget (all layouts share this markup;
 * the root's `yayrev-nuggets--{layout}` class picks the look in CSS).
 *
 * @var \YayRev\Premium\Nuggets\Models\Nugget $nugget
 * @var string $layout       One of NuggetsShortcode::LAYOUTS
 * @var string $avatar_html  Pre-rendered avatar markup, '' when hidden
 * @var bool   $show_reviewer
 * @var bool   $show_product Product/store line (showcase.php forces it on for spotlight)
 * @var bool   $show_topics  Whether to fire the "Topics in this review" topics hook
 */

defined('ABSPATH') || exit;

// Spotlight-only media slot: product thumbnail, else the product/site initial as a tile.
$media_html = '';
if ('spotlight' === $layout) {
	// The model carries the 150px 'thumbnail' (shared with the admin list); the
	// spotlight panel is ~260px wide, so prefer 'medium' and fall back to it.
	$media_src = $nugget->product_id
		? (wp_get_attachment_image_url((int) get_post_thumbnail_id($nugget->product_id), 'medium') ?: $nugget->product_image)
		: $nugget->product_image;
	if ($media_src) {
		$media_html = sprintf(
			'<img class="yayrev-nuggets__media-img" src="%s" alt="%s" loading="lazy" />',
			esc_url($media_src),
			esc_attr($nugget->product_name)
		);
	} else {
		$tile_source = 'store' === $nugget->review_type
			? html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8')
			: $nugget->product_name;
		$initial     = mb_strtoupper(mb_substr(trim($tile_source), 0, 1));
		$media_html  = '<span class="yayrev-nuggets__media-tile">' . esc_html('' !== $initial ? $initial : '#') . '</span>';
	}
	$media_html = '<div class="yayrev-nuggets__media">' . $media_html . '</div>';
}

$show_name = $show_reviewer && '' !== $nugget->reviewer_name;
?>
<div class="yayrev-nuggets__item"><?php echo $media_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built above ?>
	<span class="yayrev-nuggets__quote" aria-hidden="true">&ldquo;</span>
	<p class="yayrev-nuggets__content"><?php if ($nugget->has_text_before) : ?>&hellip;<?php endif; ?><?php echo esc_html($nugget->display_content); ?><?php if ($nugget->has_text_after) : ?>&hellip;<?php endif; ?></p>
	<div class="yayrev-nuggets__meta">
		<span class="yayrev-nuggets__stars" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: star rating */ __('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $nugget->rating)); ?>">
			<?php echo yayrev_rating_html((float) $nugget->rating, null, 'yayrev-nuggets__rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</span>
		<?php if ('' !== $avatar_html || $show_name) : ?>
			<span class="yayrev-nuggets__author">
				<?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by AvatarService (escaped) ?>
				<?php if ($show_name) : ?>
					<span class="yayrev-nuggets__reviewer"><?php echo esc_html($nugget->reviewer_name); ?></span>
				<?php endif; ?>
			</span>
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
