<?php
/**
 * Plugin Name: YayReviews - Advanced Customer Reviews for WooCommerce
 * Plugin URI: https://wordpress.org/plugins/yay-customer-reviews-woocommerce/
 * Description: Collect more customer reviews with automated reminder emails and reward incentives. It also enhances the way reviews are displayed using modern layouts, filters, and interactive features.
 * Version: 1.4.0
 * Author: YayCommerce
 * Author URI: https://yaycommerce.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: yay-customer-reviews-woocommerce
 * Domain Path: /languages
 * Requires at least: 4.7
 * Tested up to: 7.1
 * Requires PHP: 5.4
 * WC requires at least: 9.6
 * WC tested up to: 11.1.0
 */

defined('ABSPATH') || exit;

// Core constants
define('YAYREV_VERSION', '1.4.0');
define('YAYREV_EDITION', 'free');
define('YAYREV_PLUGIN_FILE', __FILE__);
define('YAYREV_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('YAYREV_PLUGIN_URL', plugin_dir_url(__FILE__));
define('YAYREV_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('YAYREV_IS_DEVELOPMENT', false);

// Configuration constants
require_once YAYREV_PLUGIN_DIR . 'includes/constants.php';

// Autoloader
require_once YAYREV_PLUGIN_DIR . 'includes/autoload.php';

// Helper functions
require_once YAYREV_PLUGIN_DIR . 'includes/functions.php';

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/YayrevPluginAdapter.php';

  add_action( 'plugins_loaded', function() {
      // Capability grants and the license guard live here, not in Plugin::boot():
      // AdminShell registers the submenu and license REST unconditionally below,
      // while boot() only runs when WooCommerce is active. Staff access must not
      // depend on WooCommerce.
      \YayRev\Support\Capabilities::migrate();
      \YayRev\Support\Capabilities::register_guards();
      \YayRev\Support\Capabilities::enforce_default_grants();
      \YayRev\Support\RoleEditorIntegration::register();

      \YayReviewsScoped\YayCommerce\AdminShell\AdminShell::boot();
      \YayReviewsScoped\YayCommerce\AdminShell\AdminShell::register_plugin(
          new \YayrevPluginAdapter()
      );
  }, 5 );

// Activation/Deactivation
register_activation_hook(__FILE__, ['YayRev\\Support\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['YayRev\\Support\\Deactivator', 'deactivate']);

/**
 * Check WooCommerce dependency and boot plugin
 */
function yayrev_init() {
    // check if is in Admin plugins page and show notice
    if (!class_exists('WooCommerce')) {
        $current_screen = ( is_admin() && function_exists('get_current_screen') ) ? get_current_screen() : false;
        if ( ! empty( $current_screen ) && $current_screen->base === 'plugins' ) {
            add_action('admin_notices', 'yayrev_wc_missing_notice');
        }
        return;
    }

    // Boot plugin
    YayRev\Plugin::get_instance()->boot();
}
add_action('plugins_loaded', 'yayrev_init');

/**
 * WooCommerce missing notice
 */
function yayrev_wc_missing_notice() {
    ?>
<div class="notice notice-error">
	<p><?php printf( esc_html__('YayReviews requires %1$sWooCommerce%2$s to be installed and active.', 'yay-customer-reviews-woocommerce'), '<a href="' . esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term')) . '">', '</a>'); ?>
	</p>
</div>
<?php
}

/**
 * Declare HPOS compatibility
 */
add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});