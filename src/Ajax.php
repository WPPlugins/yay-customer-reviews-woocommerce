<?php

namespace YayRev;

use YayRev\Constants\BaseConstants;
use YayRev\SingletonTrait;
use YayRev\Models\SettingsModel;
use YayRev\Modules\ReviewForm\ReviewMedia;
use YayRev\Modules\ReviewForm\ReviewTitle;

class Ajax {
	use SingletonTrait;

	protected function __construct() {
		$this->init_hooks();
	}

	protected function init_hooks() {
		add_action( 'wp_ajax_yayrev_change_addon_status', array( $this, 'change_addon_status' ) );
		add_action( 'wp_ajax_yayrev_update_wc_reviews_settings', array( $this, 'update_wc_reviews_settings' ) );
		add_action( 'wp_ajax_yayrev_preview_email', array( $this, 'preview_email' ) );
		add_action( 'wp_ajax_yayrev_finish_wizard', array( $this, 'finish_wizard' ) );

		add_action( 'wp_ajax_yayrev_all_media_reviews', array( $this, 'get_all_media_reviews' ) );
	}

	public function change_addon_status() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}
		try {
			$addon_id = isset( $_POST['addon_id'] ) ? sanitize_text_field( wp_unslash( $_POST['addon_id'] ) ) : '';
			$status   = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';

			if ( ! empty( $addon_id ) && ! empty( $status ) ) {
				SettingsModel::update_settings(
					array(
						'addons' => array(
							$addon_id => 'active' === $status ? true : false,
						),
					)
				);
				wp_send_json_success( array( 'status' => $status ) );
			}
			wp_send_json_error( array( 'mess' => __( 'Invalid addon id or status', 'yay-customer-reviews-woocommerce' ) ) );
		} catch ( \Exception $e ) {
			return wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}
	}

	public function update_wc_reviews_settings() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}

		try {
			$reviews_enabled = isset( $_POST['reviews_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['reviews_enabled'] ) ) : null;

			if ( ! empty( $reviews_enabled ) ) {
				update_option( 'woocommerce_enable_reviews', 'true' === $reviews_enabled ? 'yes' : 'no' );
			}

			do_action( 'yayrev_update_wc_reviews_settings' );

			wp_send_json_success( array( 'mess' => __( 'WC reviews settings updated successfully', 'yay-customer-reviews-woocommerce' ) ) );
		} catch ( \Exception $e ) {
			return wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}
	}

	public function preview_email() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}
		try {
			$email = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
			if ( ! empty( $email ) ) {

				yayrev_maybe_init_wc_mailer();

				$email_class = apply_filters( 'yayrev_preview_email_class', '', $email );

				if ( empty( $email_class ) || ! class_exists( $email_class ) ) {
					wp_send_json_error( array( 'mess' => __( 'Invalid email class', 'yay-customer-reviews-woocommerce' ) ) );
				}

				$email_preview = wc_get_container()->get( \Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview::class );
				$email_preview->set_email_type( $email_class );
				$message = $email_preview->render();
				$message = $email_preview->ensure_links_open_in_new_tab( $message );
				$content = $message;
				// wrap content in iframe
				$nonce = esc_url( wp_nonce_url( admin_url( '?preview_woocommerce_mail=true' ), 'preview-mail' ) );
				// add type to url
				$content = '<iframe id="yayrev-email-preview-iframe" style="border-radius: 0 0 3px 3px;display: block;height: 100%;width: 100%;" src="' . $nonce . '&type=' . $email_class . '"></iframe>';
			}
			wp_send_json_success(
				array(
					'content' => $content,
					'message' => __( 'Email previewed successfully', 'yay-customer-reviews-woocommerce' ),
				)
			);
		} catch ( \Exception $e ) {
			return wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}
	}

	public function finish_wizard() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}

		$request_review_timing = isset( $_POST['request_review_timing'] ) ? sanitize_text_field( wp_unslash( $_POST['request_review_timing'] ) ) : '';
		$review_type           = isset( $_POST['review_type'] ) ? sanitize_text_field( wp_unslash( $_POST['review_type'] ) ) : 'media';

		SettingsModel::update_settings(
			array(
				'review' => array(
					'media' => array(
						'enable'        => 'media' === $review_type ? true : false,
						'allowed_types' => SettingsModel::get_specific_default_settings( 'review.media.allowed_types' ),
					),
				),
			)
		);

		do_action(
			'yayrev_wizard_completed',
			array(
				'request_review_timing' => $request_review_timing,
				'review_type'           => $review_type,
			)
		);

		update_option( 'yayrev_wizard_completed', 'yes' );
		wp_send_json_success( SettingsModel::get_all_settings() );
	}

	public function get_all_media_reviews() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev-media-nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}

		$product_id = isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : null;

		$comments = get_comments(
			array_merge(
				array(
					'status' => 'approve',
					'type'   => BaseConstants::REVIEW_COMMENT_TYPE,
				),
				array(
					'post_id' => $product_id,
				)
			)
		);

		$reviews = array_map(
			function ( $comment ) {
				$rating       = intval( get_comment_meta( $comment->comment_ID, 'rating', true ) );
				$rating_stars = yayrev_rating_html( $rating );

				$is_verified_owner = ( 'yes' === get_option( 'woocommerce_review_rating_verification_label' ) && \wc_review_is_from_verified_owner( $comment->comment_ID ) );
				$verified_owner    = $is_verified_owner ? '
				<svg xmlns="http://www.w3.org/2000/svg " width="24" height="24" viewBox="0 0 24 24" fill="#067D62">
							<g clip-path="url(#clip0_4418_8618)">
							<path d="M21.5599 10.7405L20.1999 9.16055C19.9399 8.86055 19.7299 8.30055 19.7299 7.90055V6.20055C19.7299 5.14055 18.8599 4.27055 17.7999 4.27055H16.0999C15.7099 4.27055 15.1399 4.06055 14.8399 3.80055L13.2599 2.44055C12.5699 1.85055 11.4399 1.85055 10.7399 2.44055L9.16988 3.81055C8.86988 4.06055 8.29988 4.27055 7.90988 4.27055H6.17988C5.11988 4.27055 4.24988 5.14055 4.24988 6.20055V7.91055C4.24988 8.30055 4.03988 8.86055 3.78988 9.16055L2.43988 10.7505C1.85988 11.4405 1.85988 12.5605 2.43988 13.2505L3.78988 14.8405C4.03988 15.1405 4.24988 15.7005 4.24988 16.0905V17.8005C4.24988 18.8605 5.11988 19.7305 6.17988 19.7305H7.90988C8.29988 19.7305 8.86988 19.9405 9.16988 20.2005L10.7499 21.5605C11.4399 22.1505 12.5699 22.1505 13.2699 21.5605L14.8499 20.2005C15.1499 19.9405 15.7099 19.7305 16.1099 19.7305H17.8099C18.8699 19.7305 19.7399 18.8605 19.7399 17.8005V16.1005C19.7399 15.7105 19.9499 15.1405 20.2099 14.8405L21.5699 13.2605C22.1499 12.5705 22.1499 11.4305 21.5599 10.7405ZM16.1599 10.1105L11.3299 14.9405C11.1899 15.0805 10.9999 15.1605 10.7999 15.1605C10.5999 15.1605 10.4099 15.0805 10.2699 14.9405L7.84988 12.5205C7.55988 12.2305 7.55988 11.7505 7.84988 11.4605C8.13988 11.1705 8.61988 11.1705 8.90988 11.4605L10.7999 13.3505L15.0999 9.05055C15.3899 8.76055 15.8699 8.76055 16.1599 9.05055C16.4499 9.34055 16.4499 9.82055 16.1599 10.1105Z" fill="fill: var(--fillg)"></path>
							</g>
							<defs>
							<clipPath id="clip0_4418_8618">
							<rect width="24" height="24" fill="white"></rect>
							</clipPath>
							</defs>
						</svg>
				' : '';

				return apply_filters(
					'yayrev_single_review_data',
					array(
						'id'             => $comment->comment_ID,
						'author'         => get_comment_author( $comment ),
						'content'        => $comment->comment_content,
						'date'           => $comment->comment_date,
						'time'           => $comment->comment_date_gmt,
						'avatar_url'     => get_avatar_url( $comment->comment_ID ),
						'verified_owner' => $verified_owner,
						'rating'         => $rating_stars,
						'comment_date'   => esc_html__( 'Reviewed in ', 'yay-customer-reviews-woocommerce' ) . ' ' . esc_html( get_comment_date( 'F j, Y', $comment ) ) . ' ' . esc_html__( 'at', 'yay-customer-reviews-woocommerce' ) . ' ' . esc_html( get_comment_date( 'g:i A', $comment ) ),
					),
					$comment
				);
			},
			$comments
		);

		$media_reviews = array_filter(
			$reviews,
			function ( $review ) {
				return ! empty( $review );
			}
		);

		return wp_send_json_success(
			array(
				'reviews' => array_values( $media_reviews ),
			)
		);

	}
}
