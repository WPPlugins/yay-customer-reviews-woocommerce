<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\Interfaces\ReviewExtraFieldInterface;
use YayRev\Models\SettingsModel;
use YayRev\SingletonTrait;

class ReviewTitle implements ReviewExtraFieldInterface, ModuleSettingsInterface {

	use SingletonTrait;

	const META_KEY = 'yayrev_title';

	const FORM_FIELD_NAME = 'yayrev_title';

	const DEFAULT_VALUE = array(
		'enable'     => true,
		'max_length' => 60,
	);

	const FIELD_PRIORITY = 20;

	protected function __construct() {
		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );

		if ( ! ReviewContent::is_enabled() ) {
			return;
		}

		if ( ! $this->is_enabled() ) {
			return;
		}

		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_action( 'comment_post', array( $this, 'save_field_data' ) );

		/**
		 * Add title meta box in admin single review page
		 */
		add_action( 'add_meta_boxes', array( $this, 'add_review_meta_boxes' ), 30 );

		/**
		 * Add title to comment column in admin review list page & product single review section
		 */
		add_filter( 'comment_text', array( $this, 'add_title_to_comment_text_section' ), 10, 2 );

		add_filter( 'yayrev_single_review_data', array( $this, 'add_title_to_single_review_data' ), 10, 2 );
	}

	public function is_enabled() {
		return SettingsModel::get_settings( 'review.title.enable' ) ?? self::DEFAULT_VALUE['enable'];
	}

	public function register_field( $form_fields ) {

		$form_fields['review_title'] = array(
			'html'     => yayrev_get_template_html( 'review-title.php', array(), __DIR__ . '/views/' ),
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

	public function add_review_meta_boxes() {

		if ( ! yayrev_is_single_review_page() ) {
			return;
		}

		add_meta_box( 'woocommerce-rating-yayrev-title', __( 'Title', 'yay-customer-reviews-woocommerce' ), array( $this, 'render_title_metabox_content' ), 'comment', 'normal', 'high' );
	}

	public function render_title_metabox_content( $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return;
		}

		$title = self::get_comment_title( $comment );

		echo '<p class="meta yayrev-review__title">' . esc_html( $title ?? '' ) . '</p>';
	}

	public function add_title_to_comment_text_section( $comment_text, $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return $comment_text;
		}

		$title = self::get_comment_title( $comment );
		if ( $title ) {
			$comment_text = '<p class="meta yayrev-title"><strong>' . esc_html( $title ) . '</strong></p>' . $comment_text;
		}
		return $comment_text;
	}

	public function add_default_settings( array $settings ): array {
		$settings['review']['title'] = array(
			'enable'     => self::DEFAULT_VALUE['enable'],
			'max_length' => self::DEFAULT_VALUE['max_length'],
		);
		return $settings;
	}

	public static function get_comment_title( $comment ) {
		return get_comment_meta( $comment->comment_ID, self::META_KEY, true );
	}

	public function add_title_to_single_review_data( $data, $comment ) {

		if ( empty( $data ) ) {
			return null;
		}

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return $data;
		}
		$data['title'] = self::get_comment_title( $comment );
		return $data;
	}
}
