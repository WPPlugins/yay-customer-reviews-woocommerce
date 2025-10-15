<?php
/**
 * Plugin Name: YayReviews - Advanced Customer Reviews for WooCommerce
 * Description: Collect more customer reviews with automated reminder emails and reward incentives. It also enhances the way reviews are displayed using modern layouts, filters, and interactive features.
 * Version: 1.0.2
 * Author: YayCommerce
 * Author URI: https://yaycommerce.com
 * Text Domain: yay-customer-reviews-woocommerce
 * Domain Path: /languages
 * WC requires at least: 3.0.0
 * WC tested up to: 10.2.2
 * License: GPL v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace YayRev;

defined( 'ABSPATH' ) || exit;

define( 'YAYREV_FILE', __FILE__ );
define( 'YAYREV_PLUGIN_URL', plugin_dir_url( YAYREV_FILE ) );
define( 'YAYREV_PLUGIN_BASENAME', plugin_basename( YAYREV_FILE ) );
define( 'YAYREV_PLUGIN_PATH', plugin_dir_path( YAYREV_FILE ) );
define( 'YAYREV_VIEW_PATH', YAYREV_PLUGIN_PATH . 'views/' );

define( 'YAYREV_REST_URL', 'yayrev/v1' );

define( 'YAYREV_VERSION', '1.0.2' );

require_once YAYREV_PLUGIN_PATH . 'vendor/autoload.php';

$yayrev_has_required_deps = true;

if ( version_compare( PHP_VERSION, '7.2', '<' ) ) {
	require_once YAYREV_PLUGIN_PATH . 'views/plugin-requirements/fallback-minimum-php.php';
	$yayrev_has_required_deps = false;
}

if ( version_compare( $GLOBALS['wp_version'], '5.5', '<' ) ) {
	require_once YAYREV_PLUGIN_PATH . 'views/plugin-requirements/fallback-minimum-wp.php';
	$yayrev_has_required_deps = false;
}

if ( ! $yayrev_has_required_deps ) {
	add_action(
		'admin_init',
		function() {
			deactivate_plugins( plugin_basename( __FILE__ ) );
		}
	);

	// Return early to prevent loading the plugin.
	return;
}

function yayrev_admin_notice() {
	require_once YAYREV_PLUGIN_PATH . 'views/plugin-requirements/fallback-wc-exists.php';
}

add_action(
	'plugins_loaded',
	function () {
		\YayRev\YayCommerceMenu\RegisterMenu::get_instance();
		// Ensure WooCommerce is loaded
		if ( ! function_exists( 'WC' ) ) {
			add_action( 'admin_notices', 'YayRev\\yayrev_admin_notice' );
			return;
		}

		add_action(
			'before_woocommerce_init',
			function () {
				if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				}
			}
		);

		require_once YAYREV_PLUGIN_PATH . 'src/Functions.php';

		Initialize::get_instance();
		Admin::get_instance();
		Frontend::get_instance();
		ModulesRegister::get_instance();
	}
);


if ( ! function_exists( 'WC' ) ) {
	return;
}

register_activation_hook( __FILE__, array( 'YayRev\ActDeact', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'YayRev\ActDeact', 'deactivate' ) );
