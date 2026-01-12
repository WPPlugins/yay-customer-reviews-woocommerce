<?php
namespace YayRev\Hooks;

use YayRev\Services\ImportService;

defined('ABSPATH') || exit;

/**
 * ImportHooks - Handle background import processing via Action Scheduler
 */
class ImportHooks {
    private ImportService $import_service;

    public function __construct(ImportService $import_service) {
        $this->import_service = $import_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Handle import processing
        add_action(ImportService::HOOK_PROCESS_IMPORT, [$this, 'handle_process_import'], 10, 2);

        // Cleanup old import files
        add_action('yayrev_cleanup_import_files', [$this, 'cleanup_old_files']);

        // Schedule cleanup
        add_action('init', [$this, 'schedule_cleanup']);
    }

    /**
     * Handle import processing action
     */
    public function handle_process_import(int $job_id, int $offset = 0): void {
        // Increase time and memory limits for large imports
        if (!ini_get('safe_mode')) {
            @set_time_limit(300);
            @ini_set('memory_limit', '512M');
        }

        $result = $this->import_service->process($job_id, $offset);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews Import: Job ' . $job_id . ' - ' . wp_json_encode($result));
        }
    }

    /**
     * Schedule cleanup task
     */
    public function schedule_cleanup(): void {
        if (!function_exists('as_next_scheduled_action')) {
            return;
        }

        if (!as_next_scheduled_action('yayrev_cleanup_import_files', [], 'yayrev')) {
            as_schedule_recurring_action(
                strtotime('tomorrow 3:00 AM'),
                DAY_IN_SECONDS,
                'yayrev_cleanup_import_files',
                [],
                'yayrev'
            );
        }
    }

    /**
     * Cleanup old import files
     */
    public function cleanup_old_files(): void {
        $upload_dir = wp_upload_dir();
        $import_dir = $upload_dir['basedir'] . '/yayrev-imports';

        if (!is_dir($import_dir)) {
            return;
        }

        $files = glob($import_dir . '/import-*.csv');
        $cutoff = strtotime('-7 days');
        $deleted = 0;

        foreach ($files as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $deleted++;
            }
        }

        if (defined('WP_DEBUG') && WP_DEBUG && $deleted > 0) {
            error_log('YayReviews Import: Cleaned up ' . $deleted . ' old import files');
        }
    }
}
