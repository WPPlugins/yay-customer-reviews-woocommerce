<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\Models\SettingsModel;
use YayRev\Interfaces\ReviewExtraFieldInterface;
use YayRev\SingletonTrait;

/**
 * Review GDPR.
 *
 * @since 1.0.2
 */
class ReviewGDPR implements ReviewExtraFieldInterface, ModuleSettingsInterface {

	use SingletonTrait;

	const META_KEY = 'yayrev_gdpr';

	const FORM_FIELD_NAME = 'yayrev_gdpr';

	const FIELD_PRIORITY = PHP_INT_MAX;

	protected function __construct() {

		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );

		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_action( 'comment_post', array( $this, 'save_field_data' ), 10 );
	}

	public function register_field( $form_fields ) {
		$gdpr_settings = SettingsModel::get_settings( 'review.gdpr' );
		$is_enable     = $gdpr_settings['enable'];
		if ( ! $is_enable ) {
			return $form_fields;
		}
		$form_fields['review_gdpr'] = array(
			'html'     => yayrev_get_template_html(
				'gdpr.php',
				array(
					'pre_message'  => $gdpr_settings['pre_message'],
					'gdpr_message' => $gdpr_settings['message'],
				),
				__DIR__ . '/views/'
			),
			'priority' => self::FIELD_PRIORITY,
		);
		return $form_fields;
	}

	public function save_field_data( $comment_id ) {

		if ( ! yayrev_is_wc_review( $comment_id ) ) {
			return;
		}

		if ( ! ReviewFormConstructor::verify_nonce() ) {
			return;
		}
		if ( isset( $_POST[ self::FORM_FIELD_NAME ] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Missing
			add_comment_meta( $comment_id, self::META_KEY, sanitize_text_field( wp_unslash( $_POST[ self::FORM_FIELD_NAME ] ) ) ); //phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	public function add_default_settings( array $settings ): array {
		$settings['review']['gdpr'] = array(
			'enable'      => false,
			'message'     => 'I agree to the Privacy Policy.',
			'pre_message' => 'We respect your privacy and need your consent to continue.',
		);
		return $settings;
	}
}
