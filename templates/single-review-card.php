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

			<?php // Row 1: Name + Verified ?>
			<div class="yayrev-review-card__row">
				<div class="yayrev-review-card__author">
					<?php \woocommerce_review_display_gravatar( $comment ); ?>
					<span class="yayrev-review-card__name"><?php comment_author(); ?></span>
				</div>
				<?php if ( $is_verified ) : ?>
					<span class="yayrev-review-card__verified">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.6 0 12 0zm-2 17.4L4.6 12l1.4-1.4L10 14.6l8-8L19.4 8 10 17.4z"/></svg>
						<?php esc_html_e( 'Verified', 'yay-customer-reviews-woocommerce' ); ?>
					</span>
				<?php endif; ?>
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
			</div>

			<?php // Row 2: Stars + Date ?>
			<div class="yayrev-review-card__row">
				<?php if ( $rating && wc_review_ratings_enabled() ) : ?>
					<div class="yayrev-review-card__stars">
						<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
							<svg class="yayrev-review-card__star <?php echo $i <= $rating ? 'yayrev-review-card__star--filled' : 'yayrev-review-card__star--empty'; ?>" width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
								<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
							</svg>
						<?php endfor; ?>
					</div>
				<?php endif; ?>
				<time class="yayrev-review-card__date" datetime="<?php echo esc_attr( get_comment_date( 'Y-m-d H:i:s' ) ); ?>">
					<?php echo esc_html( get_comment_date( 'Y-m-d' ) ); ?>
				</time>
			</div>

			<?php // Review Title ?>
			<?php if ( ! empty( $review_title ) ) : ?>
				<h4 class="yayrev-review-card__title"><?php echo esc_html( $review_title ); ?></h4>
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
