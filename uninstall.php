<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package YayReviews
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

// Deleting a copy another YayReviews copy replaced (Free after Pro took over): the active copy
// still uses the jobs, capabilities and files cleaned up below.
require_once __DIR__ . '/includes/edition-guard.php';
if ( yayrev_other_active_copies(__DIR__ . '/yay-customer-reviews-woocommerce.php') ) {
    return;
}

// Define constants for autoloader
define('YAYREV_PLUGIN_DIR', plugin_dir_path(__FILE__));

// Load autoloader
require_once YAYREV_PLUGIN_DIR . 'includes/autoload.php';

// Delete transients
delete_transient('yayrev_activated');

// Remove the yayrev_* capabilities from every role and the grant version option
\YayRev\Support\Capabilities::uninstall();

// Clear all scheduled actions
if (function_exists('as_unschedule_all_actions')) {
    $scheduled_hooks = [
        'yayrev_process_email_queue', // TODO: consider to do not unschedule this hook
        'yayrev_send_review_request', // TODO: consider to do not unschedule this hook
        'yayrev_anonymize_tracking_data',
        'yayrev_process_import',
        'yayrev_cleanup_import_files',
        'yayrev_process_export',
        'yayrev_cleanup_export_files',
        'yayrev_google_feed_build',
    ];

    foreach ($scheduled_hooks as $hook) {
        as_unschedule_all_actions($hook, [], 'yayrev');
    }
    // Feed chunks carry a build_id argument, so they're cancelled by hook alone.
    as_unschedule_all_actions('yayrev_google_feed_build_chunk');
    // AI summary checks and the owner's run carry a product id, so the same.
    as_unschedule_all_actions('yayrev_generate_ai_summary');
    as_unschedule_all_actions('yayrev_bulk_generate_ai_summary');
}

// AI run state only; summaries and the saved key stay (no merchant data is removed on uninstall).
delete_option('yayrev_ai_bulk_run');
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'yayrev\\_ai\\_lock\\_%'");

// Clean up import/export file directories. Export CSVs carry reviewer
// names/emails, so they must not outlive the plugin.
$upload_dir = wp_upload_dir();
$purge_dir = static function (string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    // scandir, not glob('*'): both dirs hold a protective .htaccess that a
    // glob skips, which would leave rmdir() failing silently.
    foreach (scandir($dir) ?: [] as $entry) {
        if (is_file($dir . '/' . $entry)) {
            @unlink($dir . '/' . $entry);
        }
    }
    @rmdir($dir);
};
$purge_dir($upload_dir['basedir'] . '/yayrev-imports');
$purge_dir($upload_dir['basedir'] . '/yayrev-exports');
$purge_dir($upload_dir['basedir'] . '/yayrev-google-feed');

// Clean up comment meta (optional - uncomment to remove all review metadata)
// global $wpdb;
// $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key LIKE '_yayrev_%'");
// $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key = 'rating'");
