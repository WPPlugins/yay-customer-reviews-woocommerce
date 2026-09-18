<?php
namespace YayRev\Repositories;

use YayRev\Models\EmailQueue;
use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * EmailQueueRepository - Database operations for email queue
 */
class EmailQueueRepository {
    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'yayrev_email_queue';
    }

    /**
     * Get table name
     */
    public function get_table(): string {
        return $this->table;
    }

    /**
     * Find by ID
     */
    public function find(int $id): ?EmailQueue {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)
        );

        return $row ? EmailQueue::from_row($row) : null;
    }

    /**
     * Find by order ID
     */
    public function find_by_order(int $order_id, ?string $email_type = null): array {
        global $wpdb;

        $sql = "SELECT * FROM {$this->table} WHERE order_id = %d";
        $params = [$order_id];

        if ($email_type) {
            $sql .= " AND email_type = %s";
            $params[] = $email_type;
        }

        $sql .= " ORDER BY created_at DESC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params));

        return array_map([EmailQueue::class, 'from_row'], $rows);
    }

    /**
     * Find pending emails ready to send
     */
    public function find_pending(int $limit = 50): array {
        global $wpdb;

        // scheduled_at is stored as a UTC wall-clock string (written via
        // date('Y-m-d H:i:s', ...) while WP runs PHP in UTC), so compare against
        // UTC now — not current_time('mysql'), which is site-local and would make
        // every row look overdue by the gmt_offset on non-UTC sites.
        $now = gmdate('Y-m-d H:i:s');

        // Only product review requests: EmailService::send() knows how to render
        // just that type. Q&A rows send immediately via their own service and
        // store review requests have their own Action Scheduler hook; picking
        // those up here would cancel them as "all products reviewed".
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table}
                WHERE status IN (%s, %s)
                AND email_type = %s
                AND scheduled_at <= %s
                ORDER BY scheduled_at ASC
                LIMIT %d",
                EmailQueue::STATUS_PENDING,
                EmailQueue::STATUS_SCHEDULED,
                EmailQueue::TYPE_REVIEW_REQUEST,
                $now,
                $limit
            )
        );

        return array_map([EmailQueue::class, 'from_row'], $rows);
    }

    /**
     * Find failed emails for retry
     */
    public function find_failed_for_retry(int $max_attempts = 3, int $limit = 20): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table}
                WHERE status = %s
                AND email_type = %s
                AND attempts < %d
                ORDER BY last_attempt_at ASC
                LIMIT %d",
                EmailQueue::STATUS_FAILED,
                EmailQueue::TYPE_REVIEW_REQUEST,
                $max_attempts,
                $limit
            )
        );

        return array_map([EmailQueue::class, 'from_row'], $rows);
    }

    /**
     * Check if email exists for order and type (optionally for a specific rule)
     */
    public function exists_for_order(int $order_id, string $email_type, ?string $rule_id = null): bool {
        global $wpdb;

        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE order_id = %d AND email_type = %s";
        $params = [$order_id, $email_type];

        if ($rule_id) {
            $sql .= " AND rule_id = %s";
            $params[] = $rule_id;
        }

        $count = $wpdb->get_var($wpdb->prepare($sql, $params));

        return (int) $count > 0;
    }

    /**
     * Check if a reminder has actually been sent for an order (any rule).
     *
     * Unlike exists_for_order(), this only counts rows with status 'sent',
     * so it answers "did the customer actually receive a reminder?" rather
     * than "is one queued?". Optionally scope to a specific email type.
     */
    public function has_sent_for_order(int $order_id, ?string $email_type = null): bool {
        global $wpdb;

        $sql    = "SELECT COUNT(*) FROM {$this->table} WHERE order_id = %d AND status = %s";
        $params = [$order_id, EmailQueue::STATUS_SENT];

        if ($email_type) {
            $sql     .= " AND email_type = %s";
            $params[] = $email_type;
        }

        $count = $wpdb->get_var($wpdb->prepare($sql, $params));

        return (int) $count > 0;
    }

    /**
     * Find the most recent sent queue entry for a given order + rule combination
     */
    public function find_sent_for_rule(int $order_id, string $rule_id): ?EmailQueue {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table}
             WHERE order_id = %d AND rule_id = %s AND status = 'sent'
             ORDER BY id DESC LIMIT 1",
            $order_id,
            $rule_id
        ));

        return $row ? EmailQueue::from_row($row) : null;
    }

    /**
     * Find the most recent automated sent email for an order (any rule).
     * Distinct from the manual reminder button's meta key — manual sends
     * never write to this table (EmailService::send_reminder_now() dispatches
     * a transient, unpersisted EmailQueue).
     */
    public function find_latest_sent_for_order(int $order_id, string $email_type = EmailQueue::TYPE_REVIEW_REQUEST): ?EmailQueue {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table}
             WHERE order_id = %d AND email_type = %s AND status = %s
             ORDER BY sent_at DESC, id DESC LIMIT 1",
            $order_id,
            $email_type,
            EmailQueue::STATUS_SENT
        ));

        return $row ? EmailQueue::from_row($row) : null;
    }

    /**
     * Create new queue entry
     */
    public function create(EmailQueue $email): int {
        global $wpdb;

        $now = current_time('mysql');
        $data = $email->to_array();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        $wpdb->insert($this->table, $data);

        $insert_id = (int) $wpdb->insert_id;

        if ($insert_id > 0) {
            // Invalidate dashboard cache for pending count
            Cache::invalidate_email_stats();
        }

        return $insert_id;
    }

    /**
     * Update queue entry
     */
    public function update(EmailQueue $email): bool {
        global $wpdb;

        $data = $email->to_array();
        $data['updated_at'] = current_time('mysql');

        $result = $wpdb->update(
            $this->table,
            $data,
            ['id' => $email->id]
        );

        return $result !== false;
    }

    /**
     * Mark as sent
     */
    public function mark_sent(int $id): bool {
        global $wpdb;

        $now = current_time('mysql');

        $result = $wpdb->update(
            $this->table,
            [
                'status' => EmailQueue::STATUS_SENT,
                'sent_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $id]
        ) !== false;

        if ($result) {
            Cache::invalidate_email_stats();
        }

        return $result;
    }

    /**
     * Mark as failed
     */
    public function mark_failed(int $id, string $error): bool {
        global $wpdb;

        $now = current_time('mysql');

        // Get current attempts
        $current = $this->find($id);
        $attempts = $current ? $current->attempts + 1 : 1;

        $result = $wpdb->update(
            $this->table,
            [
                'status' => EmailQueue::STATUS_FAILED,
                'attempts' => $attempts,
                'last_attempt_at' => $now,
                'last_error' => $error,
                'updated_at' => $now,
            ],
            ['id' => $id]
        ) !== false;

        if ($result) {
            Cache::invalidate_email_stats();
        }

        return $result;
    }

    /**
     * Mark as cancelled
     */
    public function mark_cancelled(int $id): bool {
        global $wpdb;

        $result = $wpdb->update(
            $this->table,
            [
                'status' => EmailQueue::STATUS_CANCELLED,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id]
        ) !== false;

        if ($result) {
            Cache::invalidate_email_stats();
        }

        return $result;
    }

    /**
     * Cancel all pending for order
     */
    public function cancel_for_order(int $order_id): int {
        global $wpdb;

        $affected = $wpdb->update(
            $this->table,
            [
                'status' => EmailQueue::STATUS_CANCELLED,
                'updated_at' => current_time('mysql'),
            ],
            [
                'order_id' => $order_id,
                'status' => EmailQueue::STATUS_PENDING,
            ]
        );

        if ($affected > 0) {
            Cache::invalidate_email_stats();
        }

        return $affected;
    }

    /**
     * Delete queue entry
     */
    public function delete(int $id): bool {
        global $wpdb;

        return $wpdb->delete($this->table, ['id' => $id]) !== false;
    }

    /**
     * Delete old entries
     */
    public function delete_old(int $days = 90): int {
        global $wpdb;

        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        return $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->table}
                WHERE status IN (%s, %s, %s)
                AND created_at < %s",
                EmailQueue::STATUS_SENT,
                EmailQueue::STATUS_FAILED,
                EmailQueue::STATUS_CANCELLED,
                $date
            )
        );
    }

    /**
     * Get counts by status, optionally scoped to a date range (created_at).
     * When no dates are passed, returns all-time totals (backward compatible).
     */
    public function get_counts(?string $start_date = null, ?string $end_date = null): array {
        global $wpdb;

        $qna_types    = $this->qna_email_types();

        $where = '1=1';
        $params = [];

        if ($start_date) {
            $where .= ' AND created_at >= %s';
            $params[] = $start_date . ' 00:00:00';
        }

        if ($end_date) {
            $where .= ' AND created_at <= %s';
            $params[] = $end_date . ' 23:59:59';
        }

        if (!empty($qna_types)) {
            $where .= ' AND email_type NOT IN (' . implode(', ', array_fill(0, count($qna_types), '%s')) . ')';
            $params = array_merge($params, $qna_types);
        }

        $sql = "SELECT status, COUNT(*) as count FROM {$this->table} WHERE {$where} GROUP BY status";
        $rows = empty($params)
            ? $wpdb->get_results($sql)
            : $wpdb->get_results($wpdb->prepare($sql, $params));

        $counts = [
            EmailQueue::STATUS_PENDING => 0,
            EmailQueue::STATUS_SCHEDULED => 0,
            EmailQueue::STATUS_SENT => 0,
            EmailQueue::STATUS_FAILED => 0,
            EmailQueue::STATUS_CANCELLED => 0,
        ];

        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->count;
        }

        return $counts;
    }

    /**
     * Get paginated list
     */
    public function paginate(array $args = []): array {
        global $wpdb;

        $defaults = [
            'page' => 1,
            'per_page' => 20,
            'status' => null,
            'email_type' => null,
            'search' => null,
            'orderby' => 'created_at',
            'order' => 'DESC',
        ];

        $args = wp_parse_args($args, $defaults);
        $offset = ($args['page'] - 1) * $args['per_page'];

        $qna_types    = $this->qna_email_types();
        $placeholders = implode(', ', array_fill(0, count($qna_types), '%s'));

        $where  = ["email_type NOT IN ({$placeholders})"];
        $params = $qna_types;

        if ($args['status']) {
            $where[] = 'status = %s';
            $params[] = $args['status'];
        }

        if ($args['email_type']) {
            $where[] = 'email_type = %s';
            $params[] = $args['email_type'];
        }

        if ($args['search']) {
            $where[] = '(customer_email LIKE %s OR customer_name LIKE %s)';
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }

        $where_sql = implode(' AND ', $where);
        $orderby = sanitize_sql_orderby("{$args['orderby']} {$args['order']}") ?: 'created_at DESC';

        // Get total
        $total_sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$where_sql}";
        $total = $params
            ? (int) $wpdb->get_var($wpdb->prepare($total_sql, $params))
            : (int) $wpdb->get_var($total_sql);

        // Get items
        $sql = "SELECT * FROM {$this->table} WHERE {$where_sql} ORDER BY {$orderby} LIMIT %d OFFSET %d";
        $params[] = $args['per_page'];
        $params[] = $offset;

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params));
        $items = array_map([EmailQueue::class, 'from_row'], $rows);

        return [
            'items' => $items,
            'total' => $total,
            'pages' => ceil($total / $args['per_page']),
            'page' => $args['page'],
            'per_page' => $args['per_page'],
        ];
    }

    private function qna_email_types(): array {
        return [
            EmailQueue::TYPE_QNA_NEW_QUESTION,
            EmailQueue::TYPE_QNA_ANSWER_PUBLISHED,
            EmailQueue::TYPE_QNA_ANSWER_PRIVATE,
        ];
    }
}
