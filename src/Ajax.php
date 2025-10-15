<?php

namespace YayRev;

use YayRev\Models\QueueModel;
use YayRev\SingletonTrait;
use YayRev\Models\SettingsModel;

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
}
