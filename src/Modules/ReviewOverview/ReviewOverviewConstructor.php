<?php

namespace YayRev\Modules\ReviewOverview;

use YayRev\Constants\BaseConstants;
use YayRev\SingletonTrait;

/**
 * Review overview constructor
 *
 * @method static ReviewOverviewConstructor get_instance()
 * @since 1.0.2
 */
class ReviewOverviewConstructor {

	use SingletonTrait;

	protected function __construct() {
		add_action( 'yayrev_before_reviews_section', array( $this, 'render_review_overview' ) );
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

		// count 1->5 stars
		$stars_count = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$stars_count[ $i ] = count(
				array_filter(
					$reviews,
					function ( $comment ) use ( $i ) {
						$rating = (float) get_comment_meta( $comment->comment_ID, 'rating', true );
						return abs( $rating - $i ) < 0.01; // Use tolerance for floating point comparison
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
}
