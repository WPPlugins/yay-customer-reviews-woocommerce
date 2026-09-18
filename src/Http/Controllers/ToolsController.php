<?php
namespace YayRev\Http\Controllers;

use YayRev\Support\Installer;
use YayRev\Support\HealthCheck;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * ToolsController - REST API for admin tools
 */
class ToolsController {
    private const NAMESPACE = 'yayrev/v1';

    public function __construct(
        ) {
        }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Database diagnostics
        register_rest_route(self::NAMESPACE, '/tools/database/status', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_database_status'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Database repair
        register_rest_route(self::NAMESPACE, '/tools/database/repair', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'repair_database'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Health check - quick status
        register_rest_route(self::NAMESPACE, '/tools/health', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_health_status'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Health check - full details
        register_rest_route(self::NAMESPACE, '/tools/health/full', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_health_details'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return Capabilities::can(Capabilities::RUN_TOOLS);
    }

    /**
     * Get database status and diagnostics
     */
    public function get_database_status(): WP_REST_Response {
        global $wpdb;

        $tables = [
            'email_queue' => $wpdb->prefix . 'yayrev_email_queue',
            'email_tracking' => $wpdb->prefix . 'yayrev_email_tracking',
            'import_jobs' => $wpdb->prefix . 'yayrev_import_jobs',
            'rewards' => $wpdb->prefix . 'yayrev_rewards',
            'reward_claims' => $wpdb->prefix . 'yayrev_reward_claims',
        ];

        $status = [];
        foreach ($tables as $key => $table) {
            $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== null;
            $count = $exists ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") : 0;
            $status[$key] = [
                'table' => $table,
                'exists' => $exists,
                'count' => $count,
            ];
        }

        // Get settings related to tracking
        $settings = get_option('yayrev_settings', []);
        $tracking_enabled = $settings['email']['tracking_enabled'] ?? true;

        // Get DB version
        $db_version = get_option('yayrev_db_version', 'not set');

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'db_version' => $db_version,
                'expected_version' => '1.2.0',
                'needs_upgrade' => version_compare($db_version, '1.2.0', '<'),
                'tracking_enabled' => $tracking_enabled,
                'tables' => $status,
            ],
        ]);
    }

    /**
     * Repair database tables
     */
    public function repair_database(): WP_REST_Response {
        // Recreate all tables
        Installer::create_tables();

        // Update DB version
        update_option('yayrev_db_version', '1.2.0');

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Database tables have been repaired/recreated.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Get quick health status
     */
    public function get_health_status(): WP_REST_Response {
        $status = HealthCheck::quickCheck();

        return new WP_REST_Response([
            'success' => true,
            'data' => $status,
        ]);
    }

    /**
     * Get full health check details
     */
    public function get_health_details(): WP_REST_Response {
        $details = HealthCheck::check();

        return new WP_REST_Response([
            'success' => true,
            'data' => $details,
        ]);
    }
}
