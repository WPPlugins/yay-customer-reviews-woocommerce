<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

class Activator {
    /**
     * Run on activation
     */
    public static function activate(): void {
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            deactivate_plugins(YAYREV_PLUGIN_BASENAME);
            wp_die(
                esc_html__('YayReviews requires PHP 7.4 or higher.', 'yay-customer-reviews-woocommerce'),
                'Plugin Activation Error',
                ['back_link' => true]
            );
        }

        // Install database tables
        Installer::install();

        // Set default settings if not exist
        if (!get_option('yayrev_settings')) {
            $settings = new \YayRev\Repositories\SettingsRepository();
            $defaults = $settings->get_defaults();
            $settings->update($defaults);
        }

        // Clear permalinks. Goes through MyAccountHooks::flush_rewrite_rules()
        // rather than a bare flush: this request runs before the plugin's own
        // `init` hooks have fired (the plugin file is only just being included),
        // so our EP_PAGES endpoints must be re-registered here or the flush
        // below would emit rewrite rules without them.
        \YayRev\Hooks\MyAccountHooks::flush_rewrite_rules();

        // Set activation flag for welcome notice
        set_transient('yayrev_activated', true, 30);
    }
}
