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
            $settings->update($settings->get_defaults());
        }

        // Clear permalinks
        flush_rewrite_rules();

        // Set activation flag for welcome notice
        set_transient('yayrev_activated', true, 30);
    }
}
