<?php

namespace YayRev\Classes;

use YayRev\Models\SettingsModel;

/**
 * Rating Types Helper
 *
 * Helper class to manage rating types functionality
 */
class RatingTypesHelper {

	/**
	 * Get all rating types
	 *
	 * @return array Array of rating types
	 */
	public static function get_rating_types() {
		$rating_types = SettingsModel::get_settings( 'rating_types' );

		if ( empty( $rating_types ) || ! is_array( $rating_types ) ) {
			return array();
		}

		return $rating_types;
	}

	/**
	 * Get rating type for specific product
	 *
	 * @param int $product_id Product ID
	 * @return array|null Rating type data or null if not found
	 */
	public static function get_rating_type_for_product( $product_id ) {
		$rating_types = self::get_rating_types();

		if ( empty( $rating_types ) ) {
			return null;
		}

		// Get product categories
		$product_categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
		$category_ids       = array_map( 'strval', $product_categories );

		// Priority 1: Check if product is directly assigned to a rating type
		foreach ( $rating_types as $rating_type ) {
			if ( isset( $rating_type['assignedProducts'] ) && is_array( $rating_type['assignedProducts'] ) ) {
				if ( in_array( (string) $product_id, $rating_type['assignedProducts'], true ) ) {
					return $rating_type;
				}
			}
		}

		// Priority 2: Check if product's category is assigned to a rating type
		foreach ( $rating_types as $rating_type ) {
			if ( isset( $rating_type['assignedCategories'] ) && is_array( $rating_type['assignedCategories'] ) ) {
				$intersection = array_intersect( $rating_type['assignedCategories'], $category_ids );
				if ( ! empty( $intersection ) ) {
					return $rating_type;
				}
			}
		}

		// Priority 3: Return default rating type
		foreach ( $rating_types as $rating_type ) {
			if ( isset( $rating_type['isDefault'] ) && $rating_type['isDefault'] === true ) {
				return $rating_type;
			}
		}

		return null;
	}

	/**
	 * Get default rating type
	 *
	 * @return array|null Default rating type or null
	 */
	public static function get_default_rating_type() {
		$rating_types = self::get_rating_types();

		foreach ( $rating_types as $rating_type ) {
			if ( isset( $rating_type['isDefault'] ) && $rating_type['isDefault'] === true ) {
				return $rating_type;
			}
		}

		return null;
	}

	/**
	 * Get visible ratings from rating type
	 *
	 * @param array $rating_type Rating type data
	 * @return array Array of visible ratings
	 */
	public static function get_visible_ratings( $rating_type ) {
		if ( empty( $rating_type ) || ! isset( $rating_type['ratings'] ) ) {
			return array();
		}

		return array_filter(
			$rating_type['ratings'],
			function( $rating ) {
				return isset( $rating['visible'] ) && $rating['visible'] === true;
			}
		);
	}
}

