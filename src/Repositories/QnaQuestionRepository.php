<?php
namespace YayRev\Repositories;

use YayRev\Models\QnaQuestion;

defined('ABSPATH') || exit;

class QnaQuestionRepository {
    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'yayrev_qna_questions';
    }

    public function get_table(): string {
        return $this->table;    
    }

    public function find(int $id): ?QnaQuestion {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)
        );

        return $row ? QnaQuestion::from_row($row) : null;
    }

    /**
     * Persist denormalized helpful_yes/helpful_no vote counters onto the question row.
     * Used by the Premium Q&A vote feature (see YayRev\Premium\Qna\QnaVote\QnaVoteService).
     */
    public function update_vote_counts(int $id, int $yes, int $no): void {
        global $wpdb;

        $wpdb->update(
            $this->table,
            ['helpful_yes' => $yes, 'helpful_no' => $no],
            ['id' => $id],
            ['%d', '%d'],
            ['%d']
        );
    }

    public function create(QnaQuestion $question): int {
        global $wpdb;

        $now  = current_time('mysql');
        $data = $question->to_array();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        $wpdb->insert($this->table, $data);

        return (int) $wpdb->insert_id;
    }

    public function update(QnaQuestion $question): bool {
        global $wpdb;

        $data = $question->to_array();
        $data['updated_at'] = current_time('mysql');

        $result = $wpdb->update(
            $this->table,
            $data,
            ['id' => $question->id]
        );

        return $result !== false;
    }

    public function delete(int $id): bool {
        global $wpdb;

        return $wpdb->delete($this->table, ['id' => $id]) !== false;
    }

    /**
     * Paginated list with filters — used by admin inbox + public display.
     * $args: page, per_page, product_id, status (string|string[]), search, orderby, order,
     *        require_published_answer (bool), exclude_with_answer (bool)
     * Returns: ['items' => QnaQuestion[], 'total', 'pages', 'page', 'per_page']
     */
    public function paginate(array $args = []): array {
        global $wpdb;

        $defaults = [
            'page'                     => 1,
            'per_page'                 => 20,
            'product_id'               => 0,
            'status'                   => null,
            'search'                   => null,
            'orderby'                  => 'created_at',
            'order'                    => 'DESC',
            'require_published_answer' => false,
            'exclude_with_answer'      => false,
            'owner_user_id'            => 0,
            'include_owner_rejected'   => 0,
        ];

        $args         = wp_parse_args($args, $defaults);
        $offset       = ($args['page'] - 1) * $args['per_page'];
        $answers_table = $wpdb->prefix . 'yayrev_qna_answers';

        $where  = ['1=1'];
        $params = [];

        if (!empty($args['product_id'])) {
            $where[]  = 'product_id = %d';
            $params[] = (int) $args['product_id'];
        }

        $owner_user_id          = (int) $args['owner_user_id'];
        $include_owner_rejected = (int) $args['include_owner_rejected'];
        $has_owner_bypass       = $owner_user_id > 0 && !empty($args['require_published_answer']);

        if (!$has_owner_bypass && !empty($args['status'])) {
            if (is_array($args['status'])) {
                $placeholders = implode(',', array_fill(0, count($args['status']), '%s'));
                if ($include_owner_rejected > 0) {
                    $where[]  = "(status IN ($placeholders) OR (status = 'rejected' AND author_user_id = %d))";
                    $params   = array_merge($params, $args['status']);
                    $params[] = $include_owner_rejected;
                } else {
                    $where[] = "status IN ($placeholders)";
                    $params  = array_merge($params, $args['status']);
                }
            } else {
                if ($include_owner_rejected > 0) {
                    $where[]  = "(status = %s OR (status = 'rejected' AND author_user_id = %d))";
                    $params[] = $args['status'];
                    $params[] = $include_owner_rejected;
                } else {
                    $where[]  = 'status = %s';
                    $params[] = $args['status'];
                }
            }
        }

        if (!empty($args['search'])) {
            $where[]  = '(question_text LIKE %s OR author_name LIKE %s OR author_email LIKE %s)';
            $search   = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        if ($has_owner_bypass) {
            $where[]  = "(
                (status = 'published' AND EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent')))
                OR
                (author_user_id = %d AND status IN ('published', 'rejected'))
            )";
            $params[] = $owner_user_id;
        } elseif (!empty($args['require_published_answer'])) {
            $where[] = "EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent'))";
        }

        if (!empty($args['exclude_with_answer'])) {
            $where[] = "NOT EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent'))";
        }

        $where_sql = implode(' AND ', $where);
        $orderby   = sanitize_sql_orderby("{$args['orderby']} {$args['order']}") ?: 'created_at DESC';

        $total_sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$where_sql}";
        $total     = $params
            ? (int) $wpdb->get_var($wpdb->prepare($total_sql, $params))
            : (int) $wpdb->get_var($total_sql);

        $sql      = "SELECT * FROM {$this->table} WHERE {$where_sql} ORDER BY {$orderby} LIMIT %d OFFSET %d";
        $params[] = (int) $args['per_page'];
        $params[] = $offset;

        $rows  = $wpdb->get_results($wpdb->prepare($sql, $params));
        $items = array_map([QnaQuestion::class, 'from_row'], $rows);

        return [
            'items'    => $items,
            'total'    => $total,
            'pages'    => (int) ceil($total / $args['per_page']),
            'page'     => (int) $args['page'],
            'per_page' => (int) $args['per_page'],
        ];
    }

    /**
     * Count by status — used for admin tab badges.
     * Returns: ['pending' => N, 'published' => N, 'rejected' => N, 'spam' => N]
     */
    public function count_by_status(int $product_id = 0): array {
        global $wpdb;

        $counts = [
            QnaQuestion::STATUS_PENDING  => 0,
            QnaQuestion::STATUS_PUBLISHED => 0,
            QnaQuestion::STATUS_REJECTED => 0,
            QnaQuestion::STATUS_SPAM     => 0,
        ];

        if ($product_id > 0) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT status, COUNT(*) as count FROM {$this->table}
                     WHERE product_id = %d GROUP BY status",
                    $product_id
                )
            );
        } else {
            $rows = $wpdb->get_results(
                "SELECT status, COUNT(*) as count FROM {$this->table} GROUP BY status"
            );
        }

        foreach ($rows as $row) {
            if (isset($counts[$row->status])) {
                $counts[$row->status] = (int) $row->count;
            }
        }

        return $counts;
    }

    /**
     * Returns count of questions from this IP in last $minutes minutes.
     * Used by QnaSpamService for rate limiting.
     */
    public function count_recent_by_ip(string $ip, int $minutes = 60): int {
        global $wpdb;

        $since = date('Y-m-d H:i:s', strtotime("-{$minutes} minutes"));

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE author_ip = %s AND created_at >= %s",
                $ip,
                $since
            )
        );
    }

    /**
     * Count publicly visible questions for a product (used for the Q&A tab badge).
     * $include_unanswered=false → only published questions that have any answer (published or private)
     * $include_unanswered=true  → all published questions (answered or not)
     */
    public function count_published_for_product(int $product_id, bool $include_unanswered = false): int {
        global $wpdb;
        $answers_table = $wpdb->prefix . 'yayrev_qna_answers';

        if ($include_unanswered) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->table}
                     WHERE product_id = %d AND status = 'published'",
                    $product_id
                )
            );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d AND status = 'published'
                 AND EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent'))",
                $product_id
            )
        );
    }

    /**
     * Count published questions that have any answer (published or private) — for filter button counts.
     */
    public function count_published_with_answer(int $product_id): int {
        global $wpdb;
        $answers_table = $wpdb->prefix . 'yayrev_qna_answers';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d AND status = 'published'
                 AND EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent'))",
                $product_id
            )
        );
    }

    /**
     * Count published questions that have no answer at all — for filter button counts.
     */
    public function count_published_without_answer(int $product_id): int {
        global $wpdb;
        $answers_table = $wpdb->prefix . 'yayrev_qna_answers';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d AND status = 'published'
                 AND NOT EXISTS (SELECT 1 FROM {$answers_table} WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent'))",
                $product_id
            )
        );
    }

    /**
     * Count questions visible to a specific logged-in user when unanswered questions are hidden.
     * Includes: all answered published questions (any answer) + the user's own unanswered/rejected published questions.
     */
    public function count_published_for_product_with_user_unanswered(int $product_id, int $user_id): int {
        global $wpdb;
        $answers_table = $wpdb->prefix . 'yayrev_qna_answers';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d
                 AND (
                     (status = 'published' AND EXISTS (
                         SELECT 1 FROM {$answers_table}
                         WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent')
                     ))
                     OR
                     (status = 'published' AND author_user_id = %d AND NOT EXISTS (
                         SELECT 1 FROM {$answers_table}
                         WHERE question_id = {$this->table}.id AND status IN ('published', 'private_sent')
                     ))
                     OR
                     (status = 'rejected' AND author_user_id = %d)
                 )",
                $product_id,
                $user_id,
                $user_id
            )
        );
    }

    /**
     * Count a user's own rejected questions for a product.
     */
    public function count_owner_rejected_for_product(int $product_id, int $user_id): int {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d AND status = 'rejected' AND author_user_id = %d",
                $product_id,
                $user_id
            )
        );
    }

    /**
     * Check if a user already asked a question for this product (by email).
     */
    public function exists_for_product_by_email(int $product_id, string $email): bool {
        global $wpdb;

        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table}
                 WHERE product_id = %d AND author_email = %s",
                $product_id,
                $email
            )
        );

        return (int) $count > 0;
    }
}
