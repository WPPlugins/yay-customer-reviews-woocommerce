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
        'yayrev_google_feed_build',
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
        wp_clear_scheduled_hook('yayrev_daily_ai_summary_cron');

        if (!function_exists('as_unschedule_all_actions')) {
            return;
        }

        foreach (self::SCHEDULED_HOOKS as $hook) {
            as_unschedule_all_actions($hook, [], 'yayrev');
        }
        // Feed chunks carry a build_id argument, so they're cancelled by hook alone.
        as_unschedule_all_actions('yayrev_google_feed_build_chunk');
        // AI summary checks and the owner's run carry a product id, so the same.
        as_unschedule_all_actions('yayrev_generate_ai_summary');
        as_unschedule_all_actions('yayrev_bulk_generate_ai_summary');
        delete_option('yayrev_ai_bulk_run');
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
