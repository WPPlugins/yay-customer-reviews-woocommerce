<?php
/**
 * Lets one YayReviews copy run when Free and Pro, or two copies of one edition, are active together.
 *
 * Both editions ship the same main file name and the same global functions and classes, so a second
 * copy loaded in the same request would fatal. Pro takes precedence. The losing copy loads only this
 * file, shows a notice and deactivates itself. Kept free of declarations that aren't guarded: every
 * active copy requires it.
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

if ( ! function_exists('yayrev_other_active_copies') ) {
    /**
     * Other active plugins with the same main file name, keyed by basename, true when the copy is Pro.
     * Reads the options because is_plugin_active() isn't loaded on the storefront.
     */
    function yayrev_other_active_copies( string $main_file ): array {
        $active = (array) get_option('active_plugins', []);
        if ( is_multisite() ) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        $self   = plugin_basename($main_file);
        $copies = [];
        foreach ( array_unique($active) as $basename ) {
            if ( $basename !== $self && basename($basename) === basename($main_file) ) {
                $copies[ $basename ] = is_dir(WP_PLUGIN_DIR . '/' . dirname($basename) . '/src/Premium');
            }
        }
        return $copies;
    }
}

if ( ! function_exists('yayrev_step_aside_reason') ) {
    /**
     * Why the copy at $main_file must not boot: 'pro_active' for a Free copy while Pro is active,
     * 'duplicate' when another copy already loaded in this request, or null to boot.
     */
    function yayrev_step_aside_reason( string $main_file ): ?string {
        $is_pro = is_dir(dirname($main_file) . '/src/Premium');
        if ( ! $is_pro && in_array(true, yayrev_other_active_copies($main_file), true) ) {
            return 'pro_active';
        }
        if ( function_exists('yayrev_init') ) {
            return 'duplicate';
        }
        return null;
    }
}

if ( ! function_exists('yayrev_step_aside') ) {
    /**
     * Deactivate the copy at $main_file on the next admin request and say why.
     */
    function yayrev_step_aside( string $main_file, string $reason ): void {
        $basename = plugin_basename($main_file);

        // A copy loads second only in its own activation request, so its activation never ran
        // (activating Pro while Free runs). The copy that stays runs it on its next load.
        if ( 'duplicate' === $reason ) {
            register_activation_hook($main_file, static function () {
                update_option('yayrev_pending_activation', 1);
            });
        }

        add_action('admin_init', static function () use ( $basename ) {
            deactivate_plugins($basename);
        });

        add_action('admin_notices', static function () use ( $reason ) {
            if ( ! current_user_can('activate_plugins') ) {
                return;
            }
            $message = 'pro_active' === $reason
                ? __('YayReviews Pro is active, so the free version of YayReviews was deactivated. Your reviews and settings are kept.', 'yay-customer-reviews-woocommerce')
                : __('Another copy of YayReviews is already active, so this copy was deactivated. Your reviews and settings are kept. Delete the copy you no longer need.', 'yay-customer-reviews-woocommerce');
            printf('<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html($message));
            // Hides WordPress's "Plugin activated." for the copy that was just switched off.
            unset($_GET['activate']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        });
    }
}
