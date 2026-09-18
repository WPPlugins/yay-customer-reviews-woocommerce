<?php
namespace YayRev\Http\Controllers;

use YayRev\Services\EmailTrackingService;
use YayRev\Support\RateLimiter;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * TrackingController - Handles email tracking (open pixel & link clicks)
 */
class TrackingController {
    private EmailTrackingService $tracking_service;

    private const NAMESPACE = 'yayrev/v1';

    // 1x1 transparent GIF
    private const TRANSPARENT_GIF = "\x47\x49\x46\x38\x39\x61\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00\x21\xf9\x04\x01\x00\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";

    public function __construct(EmailTrackingService $tracking_service) {
        $this->tracking_service = $tracking_service;
    }

    /**
     * Register hooks for tracking
     */
    public function register(): void {
        // Handle tracking on init (for pixel and click tracking)
        add_action('init', [$this, 'handle_tracking_request'], 1);
    }

    /**
     * Register REST routes for admin tracking data
     */
    public function register_routes(): void {
        // Get tracking events for email
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)/tracking', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_email_tracking'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Get aggregate tracking stats
        register_rest_route(self::NAMESPACE, '/tracking/stats', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_tracking_stats'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'start_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
                'end_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
            ],
        ]);

        // Get daily tracking stats
        register_rest_route(self::NAMESPACE, '/tracking/daily', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_daily_stats'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'days' => [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 1,
                    'maximum' => 365,
                ],
            ],
        ]);

        // Get click breakdown
        register_rest_route(self::NAMESPACE, '/tracking/clicks', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_click_breakdown'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'start_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
                'end_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
            ],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_REMINDERS);
    }

    /**
     * Handle tracking requests (pixel and clicks)
     */
    public function handle_tracking_request(): void {
        if (!isset($_GET['yayrev_track'])) {
            return;
        }

        $track_type = sanitize_text_field(wp_unslash($_GET['yayrev_track']));
        $queue_id = isset($_GET['qid']) ? absint($_GET['qid']) : 0;
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';

        // For pixel requests, always return an image to avoid broken images in emails
        $is_pixel = ($track_type === 'pixel');

        if (!$queue_id || !$token) {
            if ($is_pixel) {
                $this->send_tracking_pixel();
            }
            return;
        }

        // Rate limiting: 100 requests per minute per IP
        $ip = RateLimiter::get_client_ip();
        $is_rate_limited = RateLimiter::check('tracking', $ip, 100, 60);

        if ($is_rate_limited) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                yayrev_log('Tracking rate limited', [
                    'type' => $track_type,
                    'ip' => $ip,
                    'queue_id' => $queue_id,
                ]);
            }
            if ($is_pixel) {
                $this->send_tracking_pixel();
            }
            return;
        }

        // Verify token
        if (!$this->tracking_service->verify_tracking_token($queue_id, $token)) {
            // Log failed token verification for debugging
            yayrev_log('Tracking token verification failed', [
                'type' => $track_type,
                'queue_id' => $queue_id,
                'expected' => $this->tracking_service->generate_tracking_token($queue_id),
                'received' => $token,
            ]);

            if ($is_pixel) {
                $this->send_tracking_pixel();
            }
            return;
        }

        switch ($track_type) {
            case 'pixel':
                $this->handle_pixel_request($queue_id);
                break;

            case 'click':
                $this->handle_click_request($queue_id);
                break;

            case 'test':
                // Test endpoint for debugging - requires admin
                if (Capabilities::can(Capabilities::MANAGE_REMINDERS)) {
                    $this->handle_test_request($queue_id);
                }
                break;
        }
    }

    /**
     * Send tracking pixel without recording
     */
    private function send_tracking_pixel(): void {
        nocache_headers();
        header('Content-Type: image/gif');
        header('Content-Length: ' . strlen(self::TRANSPARENT_GIF));
        echo self::TRANSPARENT_GIF;
        exit;
    }

    /**
     * Handle tracking pixel request
     */
    private function handle_pixel_request(int $queue_id): void {
        // Record open event
        $result = $this->tracking_service->record_open($queue_id);

        // Log for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            yayrev_log('Email open tracking', [
                'queue_id' => $queue_id,
                'recorded' => $result > 0,
                'tracking_id' => $result,
            ]);
        }

        // Send 1x1 transparent GIF
        nocache_headers();
        header('Content-Type: image/gif');
        header('Content-Length: ' . strlen(self::TRANSPARENT_GIF));

        echo self::TRANSPARENT_GIF;
        exit;
    }

    /**
     * Handle test request - shows debug info (admin only)
     */
    private function handle_test_request(int $queue_id): void {
        global $wpdb;

        $tracking_table = $this->tracking_service->get_table();

        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tracking_table)) !== null;

        // Get existing events for this queue_id
        $events = [];
        if ($table_exists) {
            $events = $wpdb->get_results($wpdb->prepare(
                "SELECT id, event_type, created_at FROM {$tracking_table} WHERE queue_id = %d ORDER BY created_at DESC LIMIT 10",
                $queue_id
            ), ARRAY_A);
        }

        // Test recording an open event
        $test_result = $this->tracking_service->record_open($queue_id);

        header('Content-Type: application/json');
        echo wp_json_encode([
            'success' => true,
            'debug' => [
                'queue_id' => $queue_id,
                'tracking_table' => $tracking_table,
                'table_exists' => $table_exists,
                'test_record_result' => $test_result,
                'test_recorded' => $test_result > 0,
                'existing_events' => $events,
                'token_valid' => true, // We got here, so token is valid
                'wp_debug' => defined('WP_DEBUG') && WP_DEBUG,
            ],
        ], JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Handle link click tracking
     */
    private function handle_click_request(int $queue_id): void {
        $url = isset($_GET['url']) ? urldecode($_GET['url']) : '';
        $link_type = isset($_GET['type']) ? sanitize_text_field($_GET['type']) : 'general';

        if (!$url) {
            wp_safe_redirect(home_url());
            exit;
        }

        // Record click
        $this->tracking_service->record_click($queue_id, $url, $link_type);

        // Validate and redirect to target URL
        $parsed = wp_parse_url($url);
        $site_host = wp_parse_url(home_url(), PHP_URL_HOST);

        // For same domain or relative URLs, use wp_safe_redirect
        if (!isset($parsed['host']) || $parsed['host'] === $site_host) {
            wp_safe_redirect($url);
            exit;
        }

        // For external URLs, validate URL format and redirect
        if (filter_var($url, FILTER_VALIDATE_URL) && in_array($parsed['scheme'] ?? '', ['http', 'https'], true)) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External URL validated
            wp_redirect($url);
            exit;
        }

        // Invalid URL format - fallback to home
        wp_safe_redirect(home_url());
        exit;
    }

    /**
     * Get tracking events for specific email
     */
    public function get_email_tracking(WP_REST_Request $request): WP_REST_Response {
        $queue_id = $request->get_param('id');

        $events = $this->tracking_service->get_events($queue_id);
        $stats = $this->tracking_service->get_stats($queue_id);

        return new WP_REST_Response([
            'events' => $events,
            'stats' => $stats,
        ]);
    }

    /**
     * Get aggregate tracking stats
     */
    public function get_tracking_stats(WP_REST_Request $request): WP_REST_Response {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');

        return new WP_REST_Response(
            $this->tracking_service->get_aggregate_stats($start_date, $end_date)
        );
    }

    /**
     * Get daily tracking stats
     */
    public function get_daily_stats(WP_REST_Request $request): WP_REST_Response {
        $days = $request->get_param('days');

        return new WP_REST_Response(
            $this->tracking_service->get_daily_stats($days)
        );
    }

    /**
     * Get click breakdown by link type
     */
    public function get_click_breakdown(WP_REST_Request $request): WP_REST_Response {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');

        return new WP_REST_Response(
            $this->tracking_service->get_click_breakdown($start_date, $end_date)
        );
    }
}
