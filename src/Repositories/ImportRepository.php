<?php
namespace YayRev\Repositories;

use YayRev\Models\ImportJob;

defined('ABSPATH') || exit;

/**
 * ImportRepository - Database operations for import jobs
 */
class ImportRepository {
    private const TABLE_SUFFIX = 'yayrev_import_jobs';

    /**
     * Get table name
     */
    public function get_table(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Find job by ID
     */
    public function find(int $id): ?ImportJob {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->get_table()} WHERE id = %d",
            $id
        ), ARRAY_A);

        return $row ? ImportJob::from_row($row) : null;
    }

    /**
     * Get all jobs (paginated)
     */
    public function paginate(array $args = []): array {
        global $wpdb;

        $defaults = [
            'page' => 1,
            'per_page' => 20,
            'status' => null,
            'source' => null,
        ];

        $args = wp_parse_args($args, $defaults);
        $offset = ($args['page'] - 1) * $args['per_page'];

        $where = "1=1";
        $params = [];

        if ($args['status']) {
            $where .= " AND status = %s";
            $params[] = $args['status'];
        }

        if ($args['source']) {
            $where .= " AND source = %s";
            $params[] = $args['source'];
        }

        $query = "SELECT * FROM {$this->get_table()} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $params[] = $args['per_page'];
        $params[] = $offset;

        $results = $wpdb->get_results($wpdb->prepare($query, $params), ARRAY_A);

        // Get total
        $count_query = "SELECT COUNT(*) FROM {$this->get_table()} WHERE {$where}";
        $count_params = array_slice($params, 0, -2);
        if (!empty($count_params)) {
            $total = $wpdb->get_var($wpdb->prepare($count_query, $count_params));
        } else {
            $total = $wpdb->get_var("SELECT COUNT(*) FROM {$this->get_table()} WHERE 1=1");
        }

        return [
            'items' =>  $results ? array_map([ImportJob::class, 'from_row'], $results) : [],
            'total' => (int) $total,
            'pages' => ceil($total / $args['per_page']),
            'page' => $args['page'],
            'per_page' => $args['per_page'],
        ];
    }

    /**
     * Create job
     */
    public function create(ImportJob $job): int {
        global $wpdb;

        $data = $job->to_array();
        $data['created_at'] = current_time('mysql');

        $wpdb->insert($this->get_table(), $data);

        return (int) $wpdb->insert_id;
    }

    /**
     * Update job
     */
    public function update(ImportJob $job): bool {
        global $wpdb;

        return $wpdb->update(
            $this->get_table(),
            $job->to_array(),
            ['id' => $job->id]
        ) !== false;
    }

    /**
     * Update progress
     */
    public function update_progress(int $id, int $processed, int $imported, int $skipped, int $errors): bool {
        global $wpdb;

        return $wpdb->update(
            $this->get_table(),
            [
                'processed_rows' => $processed,
                'imported_count' => $imported,
                'skipped_count' => $skipped,
                'error_count' => $errors,
            ],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Update job options (e.g., column mapping for generic imports)
     */
    public function update_options(int $id, array $options): bool {
        global $wpdb;

        // Use wp_json_encode to match ImportJob::to_array() format
        return $wpdb->update(
            $this->get_table(),
            ['options' => wp_json_encode($options)],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Mark as started
     */
    public function mark_started(int $id): bool {
        global $wpdb;

        return $wpdb->update(
            $this->get_table(),
            [
                'status' => ImportJob::STATUS_PROCESSING,
                'started_at' => current_time('mysql'),
            ],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Mark as completed
     */
    public function mark_completed(int $id): bool {
        global $wpdb;

        return $wpdb->update(
            $this->get_table(),
            [
                'status' => ImportJob::STATUS_COMPLETED,
                'completed_at' => current_time('mysql'),
            ],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Mark as failed
     */
    public function mark_failed(int $id, string $error = ''): bool {
        global $wpdb;

        $job = $this->find($id);
        if ($job && $error) {
            $job->add_error(0, $error);
        }

        return $wpdb->update(
            $this->get_table(),
            [
                'status' => ImportJob::STATUS_FAILED,
                'completed_at' => current_time('mysql'),
                'errors' => $job ? wp_json_encode($job->errors) : null,
            ],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Mark as cancelled
     */
    public function mark_cancelled(int $id): bool {
        global $wpdb;

        return $wpdb->update(
            $this->get_table(),
            [
                'status' => ImportJob::STATUS_CANCELLED,
                'completed_at' => current_time('mysql'),
            ],
            ['id' => $id]
        ) !== false;
    }

    /**
     * Delete job
     */
    public function delete(int $id): bool {
        global $wpdb;

        // Get job to delete file
        $job = $this->find($id);
        if ($job && $job->file_path && file_exists($job->file_path)) {
            @unlink($job->file_path);
        }

        return $wpdb->delete($this->get_table(), ['id' => $id]) !== false;
    }

    /**
     * Get pending jobs
     */
    public function find_pending(int $limit = 1): array {
        global $wpdb;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->get_table()}
            WHERE status IN ('pending', 'processing')
            ORDER BY created_at ASC
            LIMIT %d",
            $limit
        ), ARRAY_A);

        return array_map([ImportJob::class, 'from_row'], $results ?: []);
    }

    /**
     * Get statistics
     */
    public function get_stats(): array {
        global $wpdb;

        $stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(imported_count) as total_imported
            FROM {$this->get_table()}",
            ARRAY_A
        );

        return [
            'total' => (int) ($stats['total'] ?? 0),
            'completed' => (int) ($stats['completed'] ?? 0),
            'processing' => (int) ($stats['processing'] ?? 0),
            'failed' => (int) ($stats['failed'] ?? 0),
            'total_imported' => (int) ($stats['total_imported'] ?? 0),
        ];
    }
}
