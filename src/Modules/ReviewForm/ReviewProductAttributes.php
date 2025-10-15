<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Interfaces\ReviewExtraFieldInterface;
use YayRev\SingletonTrait;

class ReviewProductAttributes implements ReviewExtraFieldInterface {

	use SingletonTrait;

	const META_KEY = 'yayrev_attributes';

	const FORM_FIELD_NAME = 'yayrev_attributes';

	protected function __construct() {
		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_action( 'comment_post', array( $this, 'save_field_data' ), 10 );
		add_action( 'woocommerce_review_meta', array( $this, 'display_field_data_in_frontend_single_review' ), 10 );
	}

	public function register_field( $form_fields ) {
		$form_fields['review_product_attributes'] = yayrev_get_template_html( 'product-attributes.php', array(), __DIR__ . '/views/' );
		return $form_fields;
	}

	/**
	 * Save the review product attributes
	 *
	 * @param int $comment_id The comment id.
	 */
	public function save_field_data( $comment_id ) {

		if ( ! yayrev_is_wc_review( $comment_id ) ) {
			return;
		}

		if ( ! ReviewFormConstructor::verify_nonce() ) {
			return;
		}

		/**
		 * Check if product attributes are set
		 */
		if ( isset( $_POST[ self::FORM_FIELD_NAME ] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Missing
			$attributes = array_map( 'sanitize_text_field', wp_unslash( $_POST[ self::FORM_FIELD_NAME ] ) ); //phpcs:ignore WordPress.Security.NonceVerification.Missing
			// check attribute has value not empty
			$attributes_values = array();
			foreach ( $attributes as $attribute_name => $attribute_value ) {
				if ( ! empty( $attribute_value ) ) {
					$attributes_values[ $attribute_name ] = $attribute_value;
				}
			}
			add_comment_meta( $comment_id, self::META_KEY, $attributes_values );
		}
	}

	public function display_field_data_in_frontend_single_review( $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return;
		}

		$attributes = get_comment_meta( $comment->comment_ID, self::META_KEY, true );

		if ( ! is_array( $attributes ) || count( $attributes ) < 1 ) {
			return;
		}

		// print attributes
		echo '<p class="meta yayrev-attribute-list">';
		$index = 0;
		foreach ( $attributes as $attribute_name => $attribute_value ) {
			if ( ! empty( $attribute_value ) ) {
				if ( 0 !== $index ) {
					echo '<span class="yayrev-attribute-value-divider">|</span>';
				}
				echo '<span class="yayrev-attribute-value">' . esc_html( \wc_attribute_label( $attribute_name ) ) . ': ' . esc_html( $attribute_value ) . '</span>';
				++$index;
			}
		}
		echo '</p>';
	}
}
