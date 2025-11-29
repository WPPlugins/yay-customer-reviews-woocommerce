<?php

namespace YayRev\Modules\ReviewOverview;

use YayRev\Constants\BaseConstants;
use YayRev\SingletonTrait;
use YayRev\Classes\RatingTypesHelper;

/**
 * Review overview constructor
 *
 * @method static ReviewOverviewConstructor get_instance()
 * @since 1.0.2
 */
class ReviewOverviewConstructor {

	use SingletonTrait;

	protected function __construct() {
		add_action( 'yayrev_before_reviews', array( $this, 'render_review_overview' ) );
		
		add_filter( 'woocommerce_product_reviews_table_column_rating_content', array( $this, 'custom_rating_column_display' ), 10, 2 );
	}

	/**
	 * Render the review overview
	 * Section position: Frontend single product page
	 */
	public function render_review_overview() {
		yayrev_get_template_html( 'overview.php', array(), __DIR__ . '/views/', true );
	}

	/**
	 * Calculate the overview data
	 *
	 * @param \WC_Product $product The product.
	 * @return array The overview data.
	 */
	public static function calculate_overview_data( $product ) {

		// check if product is valid
		if ( ! $product || ! ( $product instanceof \WC_Product ) ) {
			return array();
		}

		$product_id = $product->get_id();

		$average_rating = get_post_meta( $product_id, '_wc_average_rating', true );
		$total_reviews  = get_post_meta( $product_id, '_wc_review_count', true );

		global $wpdb;
		$reviews = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->comments} 
				WHERE comment_post_ID = %d 
				AND comment_type = 'review' 
				AND comment_approved = %s",
				$product_id,
				BaseConstants::REVIEW_STATUS_APPROVED
			)
		);

		$rating_type = RatingTypesHelper::get_rating_type_for_product( $product_id );
		$visible_levels = range(1, 5);
		
		if ( $rating_type && isset( $rating_type['id'] ) && BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
			$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );
			if ( ! empty( $visible_ratings ) && is_array( $visible_ratings ) ) {
				$visible_levels = array_map(function($item) {
					return (int) $item['value'];
				}, $visible_ratings);
			}
		}

		$stars_count = array();
		foreach ( $visible_levels as $level ) {
			$stars_count[ $level ] = count(
				array_filter(
					$reviews,
					function ( $comment ) use ( $level, $rating_type, $product_id ) {
						$rating = (float) get_comment_meta( $comment->comment_ID, 'rating', true );
						if ( $rating_type && isset( $rating_type['id'] ) && BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
							$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );
							if ( ! empty( $visible_ratings ) && is_array( $visible_ratings ) ) {
								$mapped_value = yayrev_map_rating_to_visible_level( $rating, $visible_ratings );
								return $mapped_value === $level;
							}
						}
						return abs( $rating - $level ) < 0.01;
					}
				)
			);
		}

		return array(
			'total_reviews'  => $total_reviews,
			'average_rating' => $average_rating,
			'stars_count'    => $stars_count,
		);
	}

	/**
	 * Custom display for rating column in admin reviews table
	 *
	 * @param string $output The output.
	 * @param \WP_Comment $item The comment object
	 * @return void
	 */
	public function custom_rating_column_display(  $output, $item  ) {
		$rating = get_comment_meta( $item->comment_ID, 'rating', true );
		
		if ( empty( $rating ) || ! is_numeric( $rating ) ) {
			return wp_kses_post( $output );
		}
		
		$rating = (float) $rating;
		$product_id = $item->comment_post_ID;
		$rating_type = RatingTypesHelper::get_rating_type_for_product( $product_id );
		
		if ( empty( $rating_type ) || $rating_type['id'] === BaseConstants::BASIC_5_STAR ) {
			return wp_kses_post( $output );
		}
		
		$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );
		
		// Map rating to visible level
		$mapped_value = yayrev_map_rating_to_visible_level( $rating, $visible_ratings );

		$selected_rating = null;
		foreach ( $visible_ratings as $rating_item ) {
			if ( isset( $rating_item['value'] ) && (int) $rating_item['value'] === $mapped_value ) {
				$selected_rating = $rating_item;
				break;
			}
		}
		
		if ( $selected_rating && ! empty( $selected_rating['iconSrc'] ) ) {
			// Display custom rating icon
			$accessibility_label = sprintf(
				/* translators: 1: rating name */
				__( '%1$s rating', 'yay-customer-reviews-woocommerce' ),
				$selected_rating['name'] ?? ''
			);
			
			return '<img src="' . esc_url( $selected_rating['iconSrc'] ) . '" 
					  alt="' . esc_attr( $accessibility_label ) . '" 
					  width="20" height="20" 
					  class="yayrev-admin-rating-icon" 
					  title="' . esc_attr( $selected_rating['name'] ?? '' ) . '" />';
		} else {
			return wp_kses_post( $output );
		}
	}
}
