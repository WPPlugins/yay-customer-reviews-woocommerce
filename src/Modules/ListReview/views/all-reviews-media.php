<?php

use YayRev\Modules\ReviewForm\ReviewMedia;

defined( 'ABSPATH' ) || exit;

$all_medias = ReviewMedia::get_all_reviews_medias();

?>

<div class="yayrev-all-media">
	<div class="yayrev-all-media__title">
		<h3><?php echo esc_html__( 'Reviews with media', 'yay-customer-reviews-woocommerce' ); ?></h3>
		<span class="yayrev-view-all-media"><?php echo esc_html__( 'View all', 'yay-customer-reviews-woocommerce' ); ?></span>
	</div>
	<div class="yayrev-all-media__list">
		<div class="yayrev-all-media-track">
			<?php foreach ( $all_medias as $media ) : ?>
				<div class="yayrev-review__media-item yayrev-media-card" data-comment-id="<?php echo esc_attr( $media['review_id'] ); ?>" data-index="<?php echo esc_attr( $media['index'] ); ?>" data-type="<?php echo esc_attr( $media['type'] ); ?>">
					<div class="yayrev-media-card-wrapper">
						<div class="yayrev-media-card-inner">
							<?php if ( 'video' === $media['type'] ) : ?>
								<?php
								/* @codingStandardsIgnoreStart */
								?>
								<img class="yayrev-media-card__video-thumbnail" src="<?php echo esc_url( YAYREV_PLUGIN_URL . 'assets/frontend/img/video-thumbnail.png' ); ?>" data-src="<?php echo esc_url( $media['url'] ); ?>" alt="video_thumbnail" />
								<?php /* @codingStandardsIgnoreEnd */ ?>
								<div class="yayrev-media-card__video-details"></div>
							<?php else : ?>
								<?php
								/* @codingStandardsIgnoreStart */
								?>
								<img src="<?php echo esc_url( $media['url'] ); ?>" alt="Media preview" data-src="<?php echo esc_url( $media['url'] ); ?>" />
								<?php /* @codingStandardsIgnoreEnd */ ?>
							<?php endif; ?>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="yayrev-all-media-buttons">
			<div class="yayrev-nav-arrow yayrev-nav-prev yayrev-all-media-arrow">
			<svg width="7" height="12" viewBox="0 0 7 12" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 11L1 6L6 1" stroke="#D3DCE5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
			</div>
			<div class="yayrev-nav-arrow yayrev-nav-next yayrev-all-media-arrow">
			<svg width="7" height="12" viewBox="0 0 7 12" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M1 1L6 6L1 11" stroke="#D3DCE5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
			</div>
		</div>
	</div>
</div>

<div class="yayrev-portal yayrev-all-media-portal">
	<div class="yayrev-modal">
		<div class="yayrev-modal-header">
			<h1><?php echo esc_html__( 'All Media', 'yay-customer-reviews-woocommerce' ); ?></h1>
		</div>
		<div class="yayrev-modal-content"></div>
	</div>
	<div class="yayrev-modal-backdrop"></div>
</div>
