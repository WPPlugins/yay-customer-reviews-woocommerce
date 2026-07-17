<?php
/**
 * Review Card Template
 *
 * Optimized card layout for grid, masonry, and slider display modes.
 * Closing li is left out on purpose!
 *
 * @package YayReviews\Templates
 * @version 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$review_id   = $comment->comment_ID;
$rating      = intval( get_comment_meta( $review_id, 'rating', true ) );
$is_verified = get_comment_meta( $review_id, 'verified', true );
$is_pending  = '0' === $comment->comment_approved;

// Get review title
$review_title = yayrev_get_review_title( $review_id );

// Get review badges
$review_badges = [];
try {
	$badge_service = yayrev_container()->get( \YayRev\Premium\Services\BadgeService::class );
	if ( $badge_service && $badge_service->is_enabled() ) {
		$review_badges = $badge_service->get_review_badges( $review_id );
		$max_badges    = $badge_service->get_max_display();
	}
} catch ( \Exception $e ) {
	// Badge service not available (free version)
}

// Get media
$media_service = yayrev_get_service( 'media' );
$media         = $media_service ? $media_service->get_review_media( $review_id, true ) : [];
$has_media     = ! empty( $media );
$media_count   = count( $media );
$first_media   = $has_media ? $media[0] : null;
$extra_media   = $has_media && $media_count > 1 ? array_slice( $media, 1, 3 ) : [];
$remaining     = $media_count > 4 ? $media_count - 4 : 0;

// Card classes
$card_classes = [ 'yayrev-widget-review', 'yayrev-review-card' ];
if ( $has_media ) {
	$card_classes[] = 'yayrev-review-card--has-media';
}
if ( $is_pending ) {
	$card_classes[] = 'yayrev-review-card--pending';
}
?>
<li <?php comment_class(); ?> id="li-comment-<?php comment_ID(); ?>" data-layout="card">
	<article class="<?php echo esc_attr( implode( ' ', $card_classes ) ); ?>" data-review-id="<?php echo esc_attr( $review_id ); ?>">
		<?php if ( $has_media && $first_media ) : ?>
			<div class="yayrev-review-card__hero yayrev-review-media" data-review-id="<?php echo esc_attr( $review_id ); ?>">
				<div class="yayrev-review-card__hero-img yayrev-media-thumb" data-index="0" data-type="<?php echo esc_attr( $first_media['type'] ); ?>">
					<?php if ( $first_media['type'] === 'video' ) : ?>
						<div class="yayrev-video-thumb" data-video-url="<?php echo esc_url( $first_media['url'] ); ?>">
							<svg class="yayrev-play-icon" width="40" height="40" viewBox="0 0 24 24" fill="currentColor">
								<path d="M8 5v14l11-7z"/>
							</svg>
						</div>
					<?php else : ?>
						<img src="<?php echo esc_url( $first_media['url'] ?? '' ); ?>" alt="" loading="lazy" decoding="async">
					<?php endif; ?>
				</div>
				<?php if ( $media_count > 1 ) : ?>
					<span class="yayrev-review-card__media-count">+<?php echo esc_html( $media_count - 1 ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="yayrev-review-card__body">
			<?php // Awaiting Approval Notice ?>
			<?php if ( $is_pending ) : ?>
				<div class="yayrev-review-card__pending">
					<em class="woocommerce-review__awaiting-approval">
						<?php esc_html_e( 'Your review is awaiting approval', 'woocommerce' ); ?>
					</em>
				</div>
			<?php endif; ?>

			<?php // Review Badges ?>
			<?php if ( ! empty( $review_badges ) ) :
				$visible_badges = isset( $max_badges ) ? array_slice( $review_badges, 0, $max_badges ) : $review_badges;
				$overflow       = count( $review_badges ) - count( $visible_badges );
			?>
				<div class="yayrev-review-card__badges">
					<?php foreach ( $visible_badges as $badge ) : ?>
						<span
							class="yayrev-review-card__badge yayrev-review-card__badge--<?php echo esc_attr( $badge['slug'] ); ?>"
							style="--badge-color: <?php echo esc_attr( $badge['color'] ); ?>;"
							title="<?php echo esc_attr( $badge['name'] ); ?>"
						>
							<?php if ( ! empty( $badge['icon'] ) ) : ?>
								<span class="yayrev-review-card__badge-icon"><?php echo esc_html( $badge['icon'] ); ?></span>
							<?php endif; ?>
							<span class="yayrev-review-card__badge-label"><?php echo esc_html( $badge['name'] ); ?></span>
						</span>
					<?php endforeach; ?>
					<?php if ( $overflow > 0 ) :
						$hidden_badges = array_slice( $review_badges, $max_badges );
						$hidden_names  = array_map( fn( $b ) => $b['name'], $hidden_badges );
						$tooltip       = implode( ', ', $hidden_names );
					?>
						<span class="yayrev-review-card__badge yayrev-review-card__badge--more" data-tooltip="<?php echo esc_attr( $tooltip ); ?>">+<?php echo esc_html( $overflow ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php // Row 1: Name + Verified + button link + location badge ?>
			<div class="yayrev-review-card__row yayrev-review-card__row--between">
				<div class="yayrev-review-card__row-group">
					<div class="yayrev-review-card__author">
						<?php \woocommerce_review_display_gravatar( $comment ); ?>
						<span class="yayrev-review-card__name"><?php comment_author(); ?></span>
					</div>
					<?php if ( $is_verified ) : ?>
						<?php yayrev_verified_badge(); ?>
					<?php endif; ?>
					<?php if ( ! $is_pending ) : ?>
						<button
							class="yayrev-copy-link"
							data-review-url="<?php echo esc_url( \YayRev\Hooks\SingleReviewHooks::get_review_url( $review_id ) ); ?>"
							data-tooltip="<?php esc_attr_e( 'Copy link', 'yay-customer-reviews-woocommerce' ); ?>"
							data-copied-label="<?php esc_attr_e( 'Copied!', 'yay-customer-reviews-woocommerce' ); ?>"
							aria-label="<?php esc_attr_e( 'Copy review link', 'yay-customer-reviews-woocommerce' ); ?>"
							type="button"
						>
							<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
								<path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
							</svg>
						</button>
					<?php endif; ?>
				</div>
				<?php
					// Location badge
					$_location_meta = \YayRev\Models\ReviewMeta::for_review( $review_id );
					$_country_code  = $_location_meta->get_country_code();
					if ( ! empty( $_country_code ) ) {
						yayrev_get_template( 'review-display/location-badge.php', [
							'comment'          => $comment,
							'country_code'     => $_country_code,
							'country_name'     => $_location_meta->get_country_name(),
							'location_display' => $_location_meta->get_location_display(),
						] );
					}
				?>
			</div>

			<?php // Row 2: Stars + Edited badge + Date ?>
			<div class="yayrev-review-card__row yayrev-review-card__row--between">
				<div class="yayrev-review-card__row-group">
					<?php if ( $rating && wc_review_ratings_enabled() ) : ?>
						<?php echo woocommerce_review_display_rating( $comment ); ?>
					<?php endif; ?>
					<?php
					// Edited badge (base on render_edited_badge hook in ReviewActionHooks)
						try {
							$_reply_service = yayrev_container()->get( \YayRev\Services\ReviewReplyService::class );
							if (
								$_reply_service &&
								$_reply_service->should_show_edited_badge() &&
								$_reply_service->is_review_edited( $review_id )
							) {
								$_edited_at = $_reply_service->get_edited_at( $review_id );
								$_edited_title = $_edited_at ? sprintf(
									/* translators: %s: Date when review was edited */
									__( 'Edited on %s', 'yay-customer-reviews-woocommerce' ),
									date_i18n( get_option( 'date_format' ), strtotime( $_edited_at ) )
								) : '';
								?>
								<span class="yayrev-edited-badge" title="<?php echo esc_attr( $_edited_title ); ?>">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
										<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
										<path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
									</svg>
									<?php esc_html_e( 'Edited', 'yay-customer-reviews-woocommerce' ); ?>
								</span>
								<?php
							}
						} catch ( \Exception $e ) {
							// Service not available
						}
					?>
				</div>
				<?php
				// get_comment_date() runs through ReviewDisplayHooks::format_comment_date
				// (settings format + returns '' when date display is off) — keep it as the
				// fallback text and skip the tag entirely when hidden so the JS localizer
				// cannot resurrect a disabled date.
				$_date_text = get_comment_date( '', $comment );
				if ( '' !== $_date_text ) {
					echo yayrev_time_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup.
						$comment->comment_date_gmt,
						[
							'class' => 'yayrev-review-card__date',
							'text'  => $_date_text,
						]
					);
				}
				?>
			</div>

			<?php // Review Title ?>
			<?php if ( ! empty( $review_title ) ) : ?>
				<div class="yayrev-review-card__title"><?php echo esc_html( $review_title ); ?></div>
			<?php endif; ?>

			<?php // Review Content ?>
			<div class="yayrev-review-card__text">
				<?php
				// Output content with highlighted text support
				$content = get_comment_text();
				echo wp_kses_post( $content );
				?>
			</div>

			<?php
			// Fire WooCommerce hook for edit/reply buttons, store replies, etc.
			do_action( 'woocommerce_review_after_comment_text', $comment );
			?>

			<?php // Additional Media Thumbnails ?>
			<?php if ( ! empty( $extra_media ) ) : ?>
				<div class="yayrev-review-card__thumbs yayrev-review-media" data-review-id="<?php echo esc_attr( $review_id ); ?>">
					<?php foreach ( $extra_media as $index => $item ) : ?>
						<div class="yayrev-review-card__thumb yayrev-media-thumb" data-index="<?php echo esc_attr( $index + 1 ); ?>" data-type="<?php echo esc_attr( $item['type'] ); ?>">
							<?php if ( $item['type'] === 'video' ) : ?>
								<div class="yayrev-video-thumb" data-video-url="<?php echo esc_url( $item['url'] ); ?>">
									<svg class="yayrev-play-icon" width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
										<path d="M8 5v14l11-7z"/>
									</svg>
								</div>
							<?php else : ?>
								<img src="<?php echo esc_url( $item['thumbnail'] ?? $item['url'] ); ?>" alt="" loading="lazy" decoding="async">
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<?php if ( $remaining > 0 ) : ?>
						<div class="yayrev-review-card__thumb yayrev-review-card__thumb--more yayrev-media-thumb" data-index="4">
							+<?php echo esc_html( $remaining ); ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>

		<?php // Media data for lightbox (uses centralized MediaService for consistent data) ?>
		<?php if ( $has_media ) : ?>
			<?php $media_with_review = $media_service->get_review_media( $review_id, true ); ?>
			<script type="application/json" class="yayrev-media-data">
				<?php echo wp_json_encode( $media_with_review ); ?>
			</script>
		<?php endif; ?>
	</article>
