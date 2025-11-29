<?php
namespace YayRev;

use YayRev\SingletonTrait;

defined( 'ABSPATH' ) || exit;
/**
 * I18n Logic
 *
 * @method static I18n get_instance()
 */
class I18n {

	use SingletonTrait;

	private function __construct() {
		add_action( 'init', [ $this, 'load_plugin_text_domain' ] );
	}

	public static function load_plugin_text_domain() {
		if ( function_exists( 'determine_locale' ) ) {
			$locale = determine_locale();
		} else {
			$locale = is_admin() ? get_user_locale() : get_locale();
		}

		unload_textdomain( 'yay-customer-reviews-woocommerce' );
		load_textdomain( 'yay-customer-reviews-woocommerce', YAYREV_PLUGIN_PATH . 'i18n/languages/yay-customer-reviews-woocommerce-' . $locale . '.mo' );

		load_plugin_textdomain( 'yay-customer-reviews-woocommerce', false, YAYREV_PLUGIN_PATH . 'i18n/languages/' );
	}
}
