<?php

namespace YayRev\Models;

use YayRev\Classes\Helpers;

/**
 * SettingsModel is a singleton class that provides methods to get and update settings.
 */
class SettingsModel {

	/**
	 * The name of the option that stores the settings.
	 */
	public const OPTION_NAME = 'yayrev_settings';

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
				'review'           => array(),
				'rewards'          => array(),
				'optional_fields'  => array(),
				'reviewer_profile' => array(),
				'wc_settings'      => array(
					'verification_label'     => 'yes' === get_option( 'woocommerce_review_rating_verification_label' ),
					'verification_required'  => 'yes' === get_option( 'woocommerce_review_rating_verification_required' ),
					'enable_review_rating'   => 'yes' === get_option( 'woocommerce_enable_review_rating' ),
					'review_rating_required' => 'yes' === get_option( 'woocommerce_review_rating_required' ),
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
		$settings = get_option( self::OPTION_NAME, array() );
		return Helpers::wp_parse_args_recursive( $settings, self::get_default_settings() );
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
			unset( $settings['wc_settings'] );
			if ( ! empty( $wc_settings['verification_label'] ) ) {
				update_option( 'woocommerce_review_rating_verification_label', $wc_settings['verification_label'] ? 'yes' : 'no' );
			}

			if ( ! empty( $wc_settings['verification_required'] ) ) {
				update_option( 'woocommerce_review_rating_verification_required', $wc_settings['verification_required'] ? 'yes' : 'no' );
			}

			if ( ! empty( $wc_settings['enable_review_rating'] ) ) {
				update_option( 'woocommerce_enable_review_rating', $wc_settings['enable_review_rating'] ? 'yes' : 'no' );
			}

			if ( ! empty( $wc_settings['review_rating_required'] ) ) {
				update_option( 'woocommerce_review_rating_required', $wc_settings['review_rating_required'] ? 'yes' : 'no' );
			}
		}
		do_action( 'yayrev_before_update_settings', $settings );

		return update_option( self::OPTION_NAME, Helpers::wp_parse_args_recursive( $settings, self::get_all_settings() ), false );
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
