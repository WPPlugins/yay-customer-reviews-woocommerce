<?php

defined( 'ABSPATH' ) || exit;

use YayRev\Models\SettingsModel;
use YayRev\Modules\ReviewOverview\ReviewOverviewConstructor;

global $product;

$overview_data = ReviewOverviewConstructor::calculate_overview_data( $product );

if ( empty( $overview_data ) ) {
	return;
}

$average_rating        = $overview_data['average_rating'];
$total_reviews         = $overview_data['total_reviews'];
$stars_count           = $overview_data['stars_count'];
$reviews_text          = _n( 'review', 'reviews', $total_reviews, 'yay-customer-reviews-woocommerce' );
$current_rating_filter = isset( $_GET['rating_filter'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['rating_filter'] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$rating       = intval( $average_rating );
$rating_stars = '';

$layout = SettingsModel::get_settings( 'styles.product_page.layout' );

if ( $rating && \wc_review_ratings_enabled() ) {
	$rating_stars = yayrev_rating_html( $rating );
}
?>
<div class="yayrev-reviews-overview">
	<h3><?php esc_html_e( 'Average score', 'yay-customer-reviews-woocommerce' ); ?></h3>
	<div class="yayrev-reviews-overview-wrapper">
		<div class="yayrev-reviews-overview-content">
			<div class="yayrev-reviews-overview__summary">
				<span class="yayrev-reviews-overview__summary-avg-rating"><?php echo esc_html( $average_rating ); ?></span>
				<?php if ( empty( $total_reviews ) ) : ?>
					<span style="font-size:1rem;">(<?php esc_html_e( 'No ratings', 'yay-customer-reviews-woocommerce' ); ?>)</span>
				<?php else : ?>
					<?php echo $rating_stars; ?>
				<?php endif; ?>
				<span class="yayrev-reviews-overview__summary-total-reviews"><?php echo esc_html( $total_reviews ); ?> <?php echo esc_html( $reviews_text ); ?></span>
			</div>
			<div class="yayrev-reviews-overview__filters">
				<?php
				$product_id = $product ? $product->get_id() : null;
				$rating_type = null;
				$visible_levels = range(5, 1);
				if ( $product_id ) {
					$rating_type = \YayRev\Classes\RatingTypesHelper::get_rating_type_for_product( $product_id );
					if ( $rating_type && isset( $rating_type['id'] ) && \YayRev\Constants\BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
						$visible_ratings = \YayRev\Classes\RatingTypesHelper::get_visible_ratings( $rating_type );
						if ( ! empty( $visible_ratings ) && is_array( $visible_ratings ) ) {
							$visible_levels = array_map(function($item) {
								return (int) $item['value'];
							}, $visible_ratings);
							rsort($visible_levels);
						}
					}
				}

				foreach ( $visible_levels as $i ) :
					$count         = isset( $stars_count[ $i ] ) ? $stars_count[ $i ] : 0;
					$percentage    = $total_reviews > 0 ? ( $count / $total_reviews ) * 100 : 0;
					$is_filterable = $count > 0;
					$html_info     = array(
						'tag'         => 'div',
						'class'       => 'yayrev-reviews-overview__filters-item',
						'data-rating' => $i,
					);
					if ( $is_filterable ) {
						$html_info['tag']    = 'a';
						$html_info['href']   = add_query_arg( 'rating_filter', $i ) . '#tab-reviews';
						$html_info['class'] .= ' filterable';
					}
					if ( $i === $current_rating_filter ) {
						$html_info['class'] .= ' active';
					}
					$html_attribute = array_map(
						function ( $key, $value ) {
							return $key . '="' . esc_attr( $value ) . '"';
						},
						array_keys( $html_info ),
						array_values( $html_info )
					);
					$html_tag       = '<' . $html_info['tag'] . ' ' . implode( ' ', $html_attribute ) . '>';
					$close_tag      = '</' . $html_info['tag'] . '>';
					echo wp_kses_post( $html_tag );
						?>
							<span class="yayrev-reviews-overview__filters-item__label">
								<?php 
								if ( $rating_type && isset( $rating_type['id'] ) && \YayRev\Constants\BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
									echo yayrev_rating_html( $i, 'small', $product_id );
								} else {
									echo esc_html( $i ) . ' ★';
								}
								?>
							</span>
						<div class="yayrev-reviews-overview__filters-item__progress-bar">
							<div class="yayrev-reviews-overview__filters-item__progress" style="width: <?php echo esc_attr( $percentage ); ?>%"></div>
						</div>
						<span class="yayrev-reviews-overview__filters-item__count"><?php echo esc_html( $count ); ?></span>
					<?php echo wp_kses_post( $close_tag ); ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php if ( 'layout_2' === $layout ) : ?>
			<?php if ( \wc_current_theme_is_fse_theme() ) : ?>
			<div class="wp-block-button is-style-outline yayrev-write-review-button">
				<a class="wp-block-button__link wp-element-button">
					<?php esc_html_e( 'Write a review', 'yay-customer-reviews-woocommerce' ); ?>
				</a>
			</div>
			<?php else : ?>
			<button class="yayrev-write-review-button">
				<?php esc_html_e( 'Write a review', 'yay-customer-reviews-woocommerce' ); ?>
			</button>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>
<?php
if ( $current_rating_filter ) :
	?>
	<div class="yayrev-reviews-filter-message">
		<?php
		printf(
			// translators: %1$s: rating, %2$s: see all reviews link
			wp_kses_post( __( 'You are currently viewing the reviews that provided a rating of <strong>%1$s stars</strong>. <a href="%2$s">See all reviews</a>', 'yay-customer-reviews-woocommerce' ) ),
			esc_html( $current_rating_filter ),
			esc_url( remove_query_arg( 'rating_filter' ) . '#tab-reviews' )
		);
		?>
	</div>
	<?php
endif;
