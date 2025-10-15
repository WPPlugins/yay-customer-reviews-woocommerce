<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Models\SettingsModel;
use YayRev\SingletonTrait;

/**
 * Review form constructor
 *
 * @method static ReviewFormConstructor get_instance()
 * @since 1.0.2
 */
class ReviewFormConstructor {

	use SingletonTrait;

	/**
	 * Constructor
	 */
	protected function __construct() {

		add_filter( 'woocommerce_product_review_comment_form_args', array( $this, 'add_fields_to_current_form' ), 100 );
		add_filter( 'comment_form_field_comment', array( $this, 'render_fields' ), 100 );

		ReviewContent::get_instance();
		ReviewTitle::get_instance();
		ReviewProductAttributes::get_instance();
		ReviewMedia::get_instance();
		ReviewGDPR::get_instance();
	}

	protected function get_default_form_fields() {
		$default_fields = array(
			'nonce_field' => wp_nonce_field( 'yayrev-nonce', 'yayrev_nonce' ),
		);

		if ( is_user_logged_in() ) {
			$default_fields['rating_field'] = $this->get_rating_field();
		}

		return $default_fields;
	}

	/**
	 * Add fields to the current form
	 * This is used in the case of non-logged in users
	 *
	 * @param array $comment_form The comment form arguments.
	 * @return array The comment form arguments.
	 */
	public function add_fields_to_current_form( $form_fields ) {

		if ( is_user_logged_in() ) {
			return $form_fields;
		}

		if ( ! \is_product() ) {
			return $form_fields;
		}

		$fields = apply_filters( 'yayrev_review_form_fields', $this->get_default_form_fields() );

		foreach ( $fields as $key => $field_html ) {
			$form_fields['fields'][ $key ] = $field_html;
		}

		return $form_fields;
	}

	public function render_fields( $comment_html ) {

		if ( ! \is_product() ) {
			return $comment_html;
		}

		$fields = apply_filters( 'yayrev_review_form_fields', $this->get_default_form_fields() );

		$result = '';
		if ( is_user_logged_in() ) {
			foreach ( $fields as $key => $field_html ) {
				$result .= $field_html;
			}
		} else {
			$result = $comment_html;
		}

		return $result;
	}

	/**
	 * Verify the nonce
	 *
	 * @return bool True if the nonce is valid, false otherwise.
	 */
	public static function verify_nonce() {
		if ( ! isset( $_POST['yayrev_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yayrev_nonce'] ) ), 'yayrev-nonce' ) ) {
			return false;
		}
		return true;
	}

	public function get_rating_field() {
		$replyto             = isset( $_GET['replytocom'] ) ? absint( $_GET['replytocom'] ) : false;
		$is_brandy_installed = defined( 'BRANDY_VERSION' );

		if ( ! \wc_review_ratings_enabled() || $replyto ) {
			return '';
		}

		if ( $is_brandy_installed ) {
			return '<div id="brandy-rating">
					<label for="rating">' . esc_html__( 'Your rating', 'woocommerce' ) . '</label>
					<div class="brandy-ratings__stars"></div>
					</div>';
		}

		?>
		<?php
		ob_start()
		?>
			<div class="comment-form-rating">
				<label for="rating" id="comment-form-rating-label">
					<?php esc_html_e( 'Your rating', 'woocommerce' ); ?>
					<?php if ( \wc_review_ratings_required() ) { ?>
						&nbsp;<span class="required">*</span>
					<?php } ?>
				</label>
				<select name="rating" id="rating" required>
					<option value=""><?php esc_html_e( 'Rate&hellip;', 'woocommerce' ); ?></option>
					<option value="5"><?php esc_html_e( 'Perfect', 'woocommerce' ); ?></option>
					<option value="4"><?php esc_html_e( 'Good', 'woocommerce' ); ?></option>
					<option value="3"><?php esc_html_e( 'Average', 'woocommerce' ); ?></option>
					<option value="2"><?php esc_html_e( 'Not that bad', 'woocommerce' ); ?></option>
					<option value="1"><?php esc_html_e( 'Very poor', 'woocommerce' ); ?></option>
				</select>
			</div>
		<?php
		return ob_get_clean();
	}

}
