<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Interfaces\ReviewExtraFieldInterface;
use YayRev\SingletonTrait;

class ReviewOrder implements ReviewExtraFieldInterface {

	use SingletonTrait;

	const META_KEY = 'yayrev_order';

	const FORM_FIELD_NAME = 'yayrev_order';

	const FIELD_PRIORITY = 0;

	protected function __construct() {
		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_action( 'comment_post', array( $this, 'save_field_data' ), 10 );
		add_action( 'woocommerce_review_meta', array( $this, 'display_field_data_in_frontend_single_review' ), 10 );
		add_filter( 'woocommerce_is_attribute_in_product_name', '__return_false', PHP_INT_MAX );
		/**
		 * Add title meta box in admin single review page
		 */
		add_action( 'add_meta_boxes', array( $this, 'add_review_meta_boxes' ), 30 );
	}

	public function register_field( $form_fields ) {
		$form_fields['review_order'] = array(
			'html'     => yayrev_get_template_html( 'review-order.php', array(), __DIR__ . '/views/' ),
			'priority' => self::FIELD_PRIORITY,
		);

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
			$order_id = sanitize_text_field( wp_unslash( $_POST[ self::FORM_FIELD_NAME ] ) ); //phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order    = \wc_get_order( $order_id );

			if ( ! is_a( $order, 'WC_Order' ) ) {
				return;
			}

			add_comment_meta( $comment_id, self::META_KEY, $order_id );

		}
	}

	public function display_field_data_in_frontend_single_review( $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return;
		}

		$order_id = get_comment_meta( $comment->comment_ID, self::META_KEY, true );

		$items = self::get_reviewing_order_items( $order_id, $comment->comment_post_ID );

		foreach ( $items as $item ) {
			echo '<div class="yayrev-review-product-details">';
			echo '<div class="yayrev-review-product-meta">';
			echo implode(
				'<span class="yayrev-review-product-meta-divider">//</span>',
				array_map(
					function ( $meta ) {
						return '<div class="yayrev-review-product-meta-item"><span>' . $meta['key'] . '</span>' . ': ' . $meta['value'] . '</div>';
					},
					$item['meta_data']
				)
			);
			echo '</div>';
			echo '</div>';
		}
	}

	public static function get_reviewing_order_items( $order_id, $product_id ) {
		if ( empty( $order_id ) ) {
			return array();
		}

		$_order = \wc_get_order( $order_id );

		if ( ! is_a( $_order, 'WC_Order' ) ) {
			return array();
		}

		$product = \wc_get_product( $product_id );

		if ( ! $product || ! ( $product instanceof \WC_Product ) ) {
			return array();
		}

		if ( $product->get_type() !== 'variable' ) {
			return array();
		}

		$items = array_values(
			array_map(
				function ( $item ) {
					return array(
						'id'        => $item->get_id(),
						'name'      => $item->get_name(),
						'quantity'  => $item->get_quantity(),
						'total'     => $item->get_total(),
						'image'     => wp_get_attachment_url( $item->get_product()->get_image_id() ),
						'meta_data' => array_values(
								array_map(
								function ( $meta ) {
									return array(
										'key'   => $meta->display_key,
										'value' => $meta->display_value,
									);
								},
								$item->get_formatted_meta_data()
							)
						),
					);
				},
				array_filter(
					$_order->get_items(),
					function ( $item ) use ( $product ) {
						return $item->get_product_id() === $product->get_id() || $item->get_variation_id() === $product->get_id();
					}
				)
			)
		);

		return $items;
	}

	public function add_review_meta_boxes() {
		if ( ! yayrev_is_single_review_page() ) {
			return;
		}

		add_meta_box( 'woocommerce-rating-yayrev-title', __( 'Order', 'yay-customer-reviews-woocommerce' ), array( $this, 'render_order_metabox_content' ), 'comment', 'normal', 'high' );
	}

	public function render_order_metabox_content( $comment ) {
		if ( ! yayrev_is_wc_review( $comment ) ) {
			return;
		}

		$order_id = get_comment_meta( $comment->comment_ID, self::META_KEY, true );

		if ( empty( $order_id ) ) {
			return;
		}

		echo '<p class="meta yayrev-order"><a href="' . esc_url( get_edit_post_link( $order_id ) ) . '">' . esc_html( $order_id ?? '' ) . '</a></p>';
	}
}
