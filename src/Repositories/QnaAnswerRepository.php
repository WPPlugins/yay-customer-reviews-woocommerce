<?php
namespace YayRev\Repositories;

use YayRev\Models\QnaAnswer;

defined('ABSPATH') || exit;

class QnaAnswerRepository {
    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'yayrev_qna_answers';
    }

    public function get_table(): string {
        return $this->table;
    }

    public function find(int $id): ?QnaAnswer {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)
        );

        return $row ? QnaAnswer::from_row($row) : null;
    }

    /**
     * Persist denormalized helpful_yes/helpful_no vote counters onto the answer row.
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


    /**
     * Returns all answers for a question, ordered by created_at ASC.
     * @return QnaAnswer[]
     */
    public function find_all_by_question(int $question_id): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE question_id = %d ORDER BY created_at ASC",
                $question_id
            )
        );

        return array_map([QnaAnswer::class, 'from_row'], $rows ?: []);
    }

    /**
     * Returns the most recent answer for a question matching a given status.
     */
    public function find_latest_by_question_and_status(int $question_id, string $status): ?QnaAnswer {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE question_id = %d AND status = %s ORDER BY created_at DESC LIMIT 1",
                $question_id,
                $status
            )
        );

        return $row ? QnaAnswer::from_row($row) : null;
    }

    /**
     * Returns all published answers for a question, ordered by created_at ASC.
     * @return QnaAnswer[]
     */
    public function find_all_published_by_question(int $question_id): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE question_id = %d AND status = 'published' ORDER BY created_at ASC",
                $question_id
            )
        );

        return array_map([QnaAnswer::class, 'from_row'], $rows ?: []);
    }

    /**
     * Returns answers visible to the current viewer.
     * Always includes published answers; also includes private_sent when $include_private is true
     * (i.e. the viewer is the question's author).
     * @return QnaAnswer[]
     */
    public function find_all_visible_by_question(int $question_id, bool $include_private = false): array {
        global $wpdb;

        $statuses = $include_private ? "'published', 'private_sent'" : "'published'";
        $rows     = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE question_id = %d AND status IN ({$statuses}) ORDER BY created_at ASC",
                $question_id
            )
        );

        return array_map([QnaAnswer::class, 'from_row'], $rows ?: []);
    }

    /**
     * Returns true if the question has at least one private (private_sent) answer.
     */
    public function has_private_answer(int $question_id): bool {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table} WHERE question_id = %d AND status = 'private_sent'",
                $question_id
            )
        ) > 0;
    }

    /**
     * Always inserts a new answer row (V2: no upsert).
     * Returns the new answer ID.
     */
    public function create(QnaAnswer $answer): int {
        global $wpdb;

        $now  = current_time('mysql');
        $data = $answer->to_array();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        $wpdb->insert($this->table, $data);

        return (int) $wpdb->insert_id;
    }


    public function update(QnaAnswer $answer): bool {
        global $wpdb;

        $data = $answer->to_array();
        $data['updated_at'] = current_time('mysql');

        $result = $wpdb->update(
            $this->table,
            $data,
            ['id' => $answer->id]
        );

        return $result !== false;
    }

    public function delete(int $id): bool {
        global $wpdb;

        return $wpdb->delete($this->table, ['id' => $id]) !== false;
    }

}
