<?php

namespace YayRev\Models;

use YayRev\Classes\Helpers;
use YayRev\Constants\BaseConstants;

/**
 * SettingsModel is a singleton class that provides methods to get and update settings.
 */
class SettingsModel {

	/**
	 * The name of the option that stores the settings.
	 */
	public const OPTION_NAME = 'yayrev_settings';

	/**
	 * Cache for settings to avoid multiple database calls
	 *
	 * @var array|null
	 */
	private static $settings_cache = null;

	/**
	 * Get the default settings.
	 *
	 * @return array The default settings.
	 */
	public static function get_default_settings() {
		return apply_filters(
			'yayrev_default_settings',
			array(
				'addons'           => array(
					'reminder_enabled'        => true,
					'reward_enabled'          => null,
					'optional_fields_enabled' => null,
				),
				'review'           => array(
					'content' => array(
						'enable'     => true,
						'required'   => false,
						'min_length' => 10,
						'max_length' => 500,
					),
					'title' => array(
						'enable'     => true,
						'max_length' => 70,
					),
					'media' => array(
						'enable'           => false,
						'required'         => false,
						'allowed_types'    => 'image,video',
						'max_file_size'    => 10,
						'max_files'        => 3,
						'field_label'      => __('Upload media', 'yay-customer-reviews-woocommerce'),
						'field_description' => __('Upload photos or videos of your experience', 'yay-customer-reviews-woocommerce'),
					),
					'gdpr' => array(
						'enable'      => false,
						'message'     => __('I agree to the privacy policy', 'yay-customer-reviews-woocommerce'),
						'pre_message' => __('By submitting this review, you agree to our privacy policy.', 'yay-customer-reviews-woocommerce'),
					),
				),
				'rewards'          => array(),
				'optional_fields'  => array(),
				'reviewer_profile' => array(),
				'rating_types'     => array(
					array(
						'id'                 => BaseConstants::BASIC_5_STAR,
						'name'               => __('Basic: 5 ★ rating', 'yay-customer-reviews-woocommerce'),
						'isDefault'          => true,
						'ratings'            => array(
							array(
								'name'    => '★',
								'value'   => 1,
								'visible' => true,
							),
							array(
								'name'    => '★',
								'value'   => 2,
								'visible' => true,
							),
							array(
								'name'    => '★',
								'value'   => 3,
								'visible' => true,
							),
							array(
								'name'    => '★',
								'value'   => 4,
								'visible' => true,
							),
							array(
								'name'    => '★',
								'value'   => 5,
								'visible' => true,
							),
						),
						'assignedCategories' => array(),
						'assignedProducts'   => array(),
						'createdAt'          => '2024-01-01T00:00:00.000Z',
					),
				),
				'wc_settings'      => array(
					'verification_label'     => 'yes' === get_option( 'woocommerce_review_rating_verification_label' ),
					'verification_required'  => 'yes' === get_option( 'woocommerce_review_rating_verification_required' ),
					'enable_review_rating'   => 'yes' === get_option( 'woocommerce_enable_review_rating' ),
					'review_rating_required' => 'yes' === get_option( 'woocommerce_review_rating_required' ),
				),
				'styles' => array(
					'product_page' => array(
						'layout' => 'layout_1',
					),
				),
				'reviewer_location' => array(
					'enable' => false,
					'display_flag' => true,
					'display_country_name' => true,
					'fallback_text' => '',
				),
			)
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array The settings.
	 */
	public static function get_all_settings() {
		if ( null !== self::$settings_cache ) {
			return self::$settings_cache;
		}

		$settings             = get_option( self::OPTION_NAME, array() );
		self::$settings_cache = Helpers::wp_parse_args_recursive( $settings, self::get_default_settings() );

		return self::$settings_cache;
	}

	/**
	 * Get a specific setting.
	 * $path is a string like 'review.media.enable'.
	 * $default is the default value if the setting is not found.
	 */
	public static function get_settings( $path ) {
		$default    = self::get_specific_default_settings( $path, '' );
		$value_path = explode( '.', $path );
		$settings   = self::get_all_settings();
		$val        = $settings;
		foreach ( $value_path as $key ) {
			if ( isset( $val[ $key ] ) ) {
				$val = $val[ $key ];
			} else {
				$val = $default;
			}
		}
		return $val;
	}

	/**
	 * Update the settings.
	 *
	 * @param array $settings The settings to update.
	 * @return bool True if the settings were updated, false otherwise.
	 */
	public static function update_settings( $settings ) {
		if ( isset( $settings['wc_settings'] ) ) {
			$wc_settings = $settings['wc_settings'];
			//unset( $settings['wc_settings'] );
			if ( isset( $wc_settings['verification_label'] ) ) {
				update_option( 'woocommerce_review_rating_verification_label', $wc_settings['verification_label'] === true ? 'yes' : 'no' );
			}

			if ( isset( $wc_settings['verification_required'] ) ) {
				update_option( 'woocommerce_review_rating_verification_required', $wc_settings['verification_required'] === true ? 'yes' : 'no' );
			}

			if ( isset( $wc_settings['enable_review_rating'] ) ) {
				update_option( 'woocommerce_enable_review_rating', $wc_settings['enable_review_rating'] === true ? 'yes' : 'no' );
			}

			if ( isset( $wc_settings['review_rating_required'] ) ) {
				update_option( 'woocommerce_review_rating_required', $wc_settings['review_rating_required'] === true ? 'yes' : 'no' );
			}
		}
		do_action( 'yayrev_before_update_settings', $settings );

		$current_settings = self::get_all_settings();

		if ( isset( $settings['rating_types'] ) ) {
			$current_settings['rating_types'] = $settings['rating_types'];
			unset( $settings['rating_types'] );
		}

		// Merge remaining settings recursively with current settings
		$final_settings = Helpers::wp_parse_args_recursive( $settings, $current_settings );

		return update_option( self::OPTION_NAME, $final_settings, false );
		$result = update_option( self::OPTION_NAME, Helpers::wp_parse_args_recursive( $settings, self::get_all_settings() ), false );

		// Clear cache after update
		self::clear_cache();

		return $result;
	}

	/**
	 * Clear settings cache
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$settings_cache = null;
	}

	/**
	 * Get a specific default setting.
	 * $path is a string like 'reviews.enable_media_upload'.
	 * $default is the default value if the setting is not found.
	 */
	public static function get_specific_default_settings( $path, $default = '' ) {
		$value_path = explode( '.', $path );
		$settings   = self::get_default_settings();
		$val        = $settings;
		foreach ( $value_path as $key ) {
			if ( isset( $val[ $key ] ) ) {
				$val = $val[ $key ];
			} else {
				$val = $default;
			}
		}
		return $val;
	}
}
