<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Constants\BaseConstants;
use YayRev\Models\SettingsModel;
use YayRev\SingletonTrait;

/**
 * Review content.
 *
 * @method static self instance()
 * @since 1.0.2
 */
class ReviewContent {

	use SingletonTrait;

	const DEFAULT_VALUE = array(
		'enable'     => true,
		'required'   => true,
		'max_length' => 500,
		'min_length' => 10,
	);

	protected function __construct() {
		add_filter( 'yayrev_default_settings', array( $this, 'add_content_settings' ) );
		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_filter( 'allow_empty_comment', array( $this, 'allow_empty_comment' ), PHP_INT_MAX, 2 );
	}

	public static function is_enabled() {
		return SettingsModel::get_settings( 'review.content.enable' ) ?? self::DEFAULT_VALUE['enable'];
	}

	public function is_required() {
		return SettingsModel::get_settings( 'review.content.required' ) ?? self::DEFAULT_VALUE['required'];
	}

	public function register_field( $form_fields ) {
		$content_settings = SettingsModel::get_settings( 'review.content' );
		$required         = $content_settings['required'] ?? self::DEFAULT_VALUE['required'];
		$min_length       = $required ? ( $content_settings['min_length'] ?? self::DEFAULT_VALUE['min_length'] ) : 0;
		$max_length       = $content_settings['max_length'] ?? self::DEFAULT_VALUE['max_length'];

		$form_fields['comment'] = '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'Your review', 'yay-customer-reviews-woocommerce' ) . '&nbsp;' . ( $required ? '<span class="required">*</span>' : '' ) . ( $min_length ? '<span class="min-length">(' . $min_length . ' ' . esc_html__( 'characters minimum', 'yay-customer-reviews-woocommerce' ) . ')</span>' : '' ) . '</label><textarea id="comment" name="comment" cols="45" rows="8" required="' . esc_attr( $required ) . '" maxlength="' . esc_attr( $max_length ) . '" minlength="' . esc_attr( $min_length ) . '"></textarea><span class="yayrev-review-content-count"><span class="current-count">0</span>/' . $max_length . '</span></p>';
		return $form_fields;
	}

	public function add_content_settings( $settings ) {
		$settings['review']['content'] = array(
			'enable'     => self::DEFAULT_VALUE['enable'],
			'required'   => self::DEFAULT_VALUE['required'],
			'max_length' => self::DEFAULT_VALUE['max_length'],
			'min_length' => self::DEFAULT_VALUE['min_length'],
		);
		return $settings;
	}

	public function allow_empty_comment( $allow_empty, $comment_data ) {

		if ( BaseConstants::REVIEW_COMMENT_TYPE !== $comment_data['comment_type'] ) {
			return $allow_empty;
		}

		if ( ! $this->is_enabled() ) {
			return true;
		}
		if ( $this->is_required() ) {
			return false;
		}
		return $allow_empty;
	}
}
