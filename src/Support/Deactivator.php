<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

class Deactivator {
    /**
     * Scheduled hooks used by the plugin
     */
    private const SCHEDULED_HOOKS = [
        'yayrev_process_email_queue',
        'yayrev_send_review_request',
        'yayrev_anonymize_tracking_data',
        'yayrev_process_import',
        'yayrev_cleanup_import_files',
    ];

    /**
     * Run on deactivation
     */
    public static function deactivate(): void {
        self::clear_scheduled_actions();
        self::clear_transients();

        // Clear permalinks
        flush_rewrite_rules();
    }

    /**
     * Clear all scheduled actions
     */
    private static function clear_scheduled_actions(): void {
        if (!function_exists('as_unschedule_all_actions')) {
            return;
        }

        foreach (self::SCHEDULED_HOOKS as $hook) {
            as_unschedule_all_actions($hook, [], 'yayrev');
        }
    }

    /**
     * Clear plugin transients
     */
    private static function clear_transients(): void {
        $transients = [
            'yayrev_activated',
            'yayrev_rating_stats',
        ];

        foreach ($transients as $transient) {
            delete_transient($transient);
        }
    }
}
