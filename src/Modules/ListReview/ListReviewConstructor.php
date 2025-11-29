<?php

namespace YayRev\Modules\ListReview;

use YayRev\SingletonTrait;

/**
 * Manage the list review module.
 *
 * @since 1.0.2
 * @method static self instance()
 */
class ListReviewConstructor {

	use SingletonTrait;

	protected function __construct() {
		/**
		 * Frontend
		 */
		add_filter( 'comments_clauses', array( $this, 'add_query_to_filter_reviews_by_rating' ), 10, 2 );
		add_action( 'yayrev_before_reviews', array( $this, 'render_all_reviews_media' ), 11 );
	}

	/**
	 * Add query to filter reviews by rating.
	 *
	 * @param array $clauses The clauses.
	 * @param array $comment_query The comment query.
	 * @return array The clauses.
	 */
	public function add_query_to_filter_reviews_by_rating( $clauses, $comment_query ) {
		if ( ! \is_product() ) {
			return $clauses;
		}

		$rating_filter = isset( $_GET['rating_filter'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['rating_filter'] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		global $wpdb;
		if ( ! empty( $comment_query->query_vars['post_id'] ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->commentmeta} AS ratingmeta ON ( {$wpdb->comments}.comment_ID = ratingmeta.comment_id AND ratingmeta.meta_key = 'rating' ) ";
			if ( $rating_filter > 0 ) {
				$clauses['where'] .= $wpdb->prepare( ' AND ratingmeta.meta_value = %d', $rating_filter );
			}
			/**
			 * Order by date, then rating
			 */
			$clauses['orderby'] = " {$wpdb->comments}.comment_date_gmt DESC, COALESCE(CAST(ratingmeta.meta_value AS UNSIGNED), 0) DESC";
		}

		return $clauses;
	}

	/**
	 * Render all reviews media.
	 */
	public function render_all_reviews_media() {
		if ( ! \is_product() ) {
			return;
		}

		yayrev_get_template_html( 'all-reviews-media.php', array(), __DIR__ . '/views/', true );
	}
}
