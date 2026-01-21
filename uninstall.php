<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package YayReviews
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

// Define constants for autoloader
define('YAYREV_PLUGIN_DIR', plugin_dir_path(__FILE__));

// Load autoloader
require_once YAYREV_PLUGIN_DIR . 'includes/autoload.php';

// Delete transients
delete_transient('yayrev_activated');

// Clear all scheduled actions
if (function_exists('as_unschedule_all_actions')) {
    $scheduled_hooks = [
        'yayrev_process_email_queue', // TODO: consider to do not unschedule this hook
        'yayrev_send_review_request', // TODO: consider to do not unschedule this hook
        'yayrev_anonymize_tracking_data',
        'yayrev_process_import',
        'yayrev_cleanup_import_files',
    ];

    foreach ($scheduled_hooks as $hook) {
        as_unschedule_all_actions($hook, [], 'yayrev');
    }
}

// Clean up import files directory
$upload_dir = wp_upload_dir();
$import_dir = $upload_dir['basedir'] . '/yayrev-imports';
if (is_dir($import_dir)) {
    $files = glob($import_dir . '/*');
    foreach ($files as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir($import_dir);
}

// Clean up comment meta (optional - uncomment to remove all review metadata)
// global $wpdb;
// $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key LIKE '_yayrev_%'");
// $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key = 'rating'");
