<?php

namespace YayRev\Models;

class ProductsModel {

	/**
	 * Get the 5 most reviewed products
	 *
	 * @return array The five most reviewed products.
	 */
	public static function get_most_reviewed_products() {
		$args = array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'order'       => 'DESC',
			'orderby'     => 'meta_value_num',
			'meta_key'    => '_wc_review_count',
			'numberposts' => 5,
			'meta_query'  => array(
				array(
					'key'     => '_wc_review_count',
					'value'   => '0',
					'compare' => '!=',
				),
			),
		);

		$products = get_posts( $args );
		if ( empty( $products ) ) {
			return array();
		}

		$result = [];
		foreach ( $products as $product ) {
			$product_id     = $product->ID;
			$average_rating = get_post_meta( $product_id, '_wc_average_rating', true );
			$total_reviews  = get_post_meta( $product_id, '_wc_review_count', true );
			$result[] = array(
				'id'           => $product_id,
				'title'        => $product->post_title,
				'permalink'    => get_permalink( $product_id ),
				'image'        => get_the_post_thumbnail_url( $product_id ),
				'rating'       => $average_rating,
				'review_count' => $total_reviews,
			);
		}

		return $result;

	}
}
