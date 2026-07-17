<?php
namespace YayRev\Services;

use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * EmailTrackingService - Track email opens and link clicks
 */
class EmailTrackingService {
    private const TABLE_SUFFIX = 'yayrev_email_tracking';

    public const EVENT_OPEN = 'open';
    public const EVENT_CLICK = 'click';

    /**
     * Get table name
     */
    public function get_table(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Record tracking event
     */
    public function record(int $queue_id, string $event_type, array $event_data = []): int {
        global $wpdb;

        $result = $wpdb->insert(
            $this->get_table(),
            [
                'queue_id' => $queue_id,
                'event_type' => $event_type,
                'event_data' => !empty($event_data) ? wp_json_encode($event_data) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s']
        );

        if ($result === false) {
            // Log database error
            if (defined('WP_DEBUG') && WP_DEBUG) {
                yayrev_log('Failed to record tracking event', [
                    'queue_id' => $queue_id,
                    'event_type' => $event_type,
                    'db_error' => $wpdb->last_error,
                    'table' => $this->get_table(),
                ]);
            }
            return 0;
        }

        $tracking_id = (int) $wpdb->insert_id;

        // Invalidate dashboard cache so email stats update immediately
        Cache::invalidate_email_stats();

        do_action('yayrev_email_tracked', $tracking_id, $queue_id, $event_type, $event_data);

        return $tracking_id;
    }

    /**
     * Check if a queue item has any open event recorded
     */
    public function has_opened(int $queue_id): bool {
        global $wpdb;

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->get_table()} WHERE queue_id = %d AND event_type = %s",
            $queue_id,
            self::EVENT_OPEN
        ));

        return (int) $count > 0;
    }

    /**
     * Record email open
     */
    public function record_open(int $queue_id): int {
        // Don't record duplicate opens within short time (5 min)
        $has_recent = $this->has_recent_event($queue_id, self::EVENT_OPEN, 300);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            yayrev_log('record_open called', [
                'queue_id' => $queue_id,
                'has_recent_event' => $has_recent,
                'table' => $this->get_table(),
            ]);
        }

        if ($has_recent) {
            return 0;
        }

        return $this->record($queue_id, self::EVENT_OPEN, [
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '',
            'ip' => $this->get_client_ip(),
        ]);
    }

    /**
     * Record link click
     */
    public function record_click(int $queue_id, string $url, string $link_type = 'general'): int {
        return $this->record($queue_id, self::EVENT_CLICK, [
            'url' => $url,
            'link_type' => $link_type,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '',
            'ip' => $this->get_client_ip(),
        ]);
    }

    /**
     * Check if recent event exists (to prevent duplicate tracking)
     */
    private function has_recent_event(int $queue_id, string $event_type, int $seconds = 300): bool {
        global $wpdb;

        $cutoff = date('Y-m-d H:i:s', time() - $seconds);

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->get_table()}
            WHERE queue_id = %d AND event_type = %s AND created_at > %s",
            $queue_id,
            $event_type,
            $cutoff
        ));

        return (int) $count > 0;
    }

    /**
     * Get tracking events for queue item
     */
    public function get_events(int $queue_id): array {
        global $wpdb;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->get_table()}
            WHERE queue_id = %d
            ORDER BY created_at DESC",
            $queue_id
        ), ARRAY_A);

        return array_map(function ($row) {
            $row['event_data'] = $row['event_data'] ? json_decode($row['event_data'], true) : [];
            return $row;
        }, $results ?: []);
    }

    /**
     * Get tracking stats for queue item
     */
    public function get_stats(int $queue_id): array {
        global $wpdb;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT event_type, COUNT(*) as count, MIN(created_at) as first_at, MAX(created_at) as last_at
            FROM {$this->get_table()}
            WHERE queue_id = %d
            GROUP BY event_type",
            $queue_id
        ), ARRAY_A);

        $stats = [
            'opens' => 0,
            'clicks' => 0,
            'first_open' => null,
            'last_open' => null,
            'first_click' => null,
            'last_click' => null,
        ];

        foreach ($results ?: [] as $row) {
            if ($row['event_type'] === self::EVENT_OPEN) {
                $stats['opens'] = (int) $row['count'];
                $stats['first_open'] = $row['first_at'];
                $stats['last_open'] = $row['last_at'];
            } elseif ($row['event_type'] === self::EVENT_CLICK) {
                $stats['clicks'] = (int) $row['count'];
                $stats['first_click'] = $row['first_at'];
                $stats['last_click'] = $row['last_at'];
            }
        }

        return $stats;
    }

    /**
     * Get aggregate stats for date range
     */
    public function get_aggregate_stats($start_date = null, $end_date = null): array {
        global $wpdb;

        // Bind date bounds unconditionally (full DATETIME range when unfiltered) so the query stays fully prepared
        $start = $start_date ? $start_date . ' 00:00:00' : '1000-01-01 00:00:00';
        $end   = $end_date ? $end_date . ' 23:59:59' : '9999-12-31 23:59:59';

        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT
            COUNT(DISTINCT CASE WHEN t.event_type = 'open' THEN t.queue_id END) as emails_opened,
            COUNT(DISTINCT CASE WHEN t.event_type = 'click' THEN t.queue_id END) as emails_clicked,
            COUNT(CASE WHEN t.event_type = 'open' THEN 1 END) as total_opens,
            COUNT(CASE WHEN t.event_type = 'click' THEN 1 END) as total_clicks
            FROM {$this->get_table()} t
            WHERE t.created_at >= %s
            AND t.created_at <= %s",
            $start,
            $end
        ), ARRAY_A);

        return [
            'emails_opened' => (int) ($result['emails_opened'] ?? 0),
            'emails_clicked' => (int) ($result['emails_clicked'] ?? 0),
            'total_opens' => (int) ($result['total_opens'] ?? 0),
            'total_clicks' => (int) ($result['total_clicks'] ?? 0),
        ];
    }

    /**
     * Get daily stats for charting
     */
    public function get_daily_stats(int $days = 30): array {
        global $wpdb;

        $start_date = date('Y-m-d', strtotime("-{$days} days"));

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                DATE(created_at) as date,
                event_type,
                COUNT(*) as count
            FROM {$this->get_table()}
            WHERE created_at >= %s
            GROUP BY DATE(created_at), event_type
            ORDER BY date ASC",
            $start_date . ' 00:00:00'
        ), ARRAY_A);

        // Build daily data
        $daily = [];
        $current = strtotime($start_date);
        $today = strtotime('today');

        while ($current <= $today) {
            $date = date('Y-m-d', $current);
            $daily[$date] = ['opens' => 0, 'clicks' => 0];
            $current = strtotime('+1 day', $current);
        }

        foreach ($results ?: [] as $row) {
            $date = $row['date'];
            if (isset($daily[$date])) {
                if ($row['event_type'] === self::EVENT_OPEN) {
                    $daily[$date]['opens'] = (int) $row['count'];
                } elseif ($row['event_type'] === self::EVENT_CLICK) {
                    $daily[$date]['clicks'] = (int) $row['count'];
                }
            }
        }

        return $daily;
    }

    /**
     * Get click breakdown by link type
     */
    public function get_click_breakdown($start_date = null, $end_date = null): array {
        global $wpdb;

        // Bind date bounds unconditionally (full DATETIME range when unfiltered) so the query stays fully prepared
        $start = $start_date ? $start_date . ' 00:00:00' : '1000-01-01 00:00:00';
        $end   = $end_date ? $end_date . ' 23:59:59' : '9999-12-31 23:59:59';

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT event_data, COUNT(*) as count
            FROM {$this->get_table()}
            WHERE event_type = 'click'
            AND created_at >= %s
            AND created_at <= %s
            GROUP BY event_data",
            $start,
            $end
        ), ARRAY_A);

        $breakdown = [
            'review' => 0,
            'product' => 0,
            'unsubscribe' => 0,
            'other' => 0,
        ];

        foreach ($results ?: [] as $row) {
            $data = json_decode($row['event_data'], true);
            $link_type = $data['link_type'] ?? 'other';

            if (isset($breakdown[$link_type])) {
                $breakdown[$link_type] += (int) $row['count'];
            } else {
                $breakdown['other'] += (int) $row['count'];
            }
        }

        return $breakdown;
    }

    /**
     * Generate tracking pixel URL
     */
    public function get_pixel_url(int $queue_id): string {
        $token = $this->generate_tracking_token($queue_id);

        return add_query_arg([
            'yayrev_track' => 'pixel',
            'qid' => $queue_id,
            'token' => $token,
        ], home_url('/'));
    }

    /**
     * Generate tracked link URL
     */
    public function get_tracked_link(int $queue_id, string $original_url, string $link_type = 'general'): string {
        $token = $this->generate_tracking_token($queue_id);

        return add_query_arg([
            'yayrev_track' => 'click',
            'qid' => $queue_id,
            'token' => $token,
            'type' => $link_type,
            'url' => urlencode($original_url),
        ], home_url('/'));
    }

    /**
     * Generate tracking token
     */
    public function generate_tracking_token(int $queue_id): string {
        return wp_hash($queue_id . 'yayrev_tracking');
    }

    /**
     * Verify tracking token
     */
    public function verify_tracking_token(int $queue_id, string $token): bool {
        return $token === $this->generate_tracking_token($queue_id);
    }

    /**
     * Get client IP address
     */
    private function get_client_ip(): string {
        $ip = '';

        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $ip = $_SERVER['HTTP_X_REAL_IP'];
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        // Anonymize IP (remove last octet for privacy)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = '0';
            return implode('.', $parts);
        }

        return '';
    }
}
