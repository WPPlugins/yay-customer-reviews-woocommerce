<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

/**
 * ImportJob Model - Tracks review import jobs
 */
class ImportJob {
    public int $id = 0;

    // Import sources
    public const SOURCE_YOTPO = 'yotpo';
    public const SOURCE_JUDGEME = 'judgeme';
    public const SOURCE_LOOX = 'loox';
    public const SOURCE_STAMPED = 'stamped';
    public const SOURCE_GENERIC = 'generic';
    public const SOURCE_CUSREV = 'cusrev';
    public const SOURCE_YAYREVIEWS = 'yayreviews';

    public string $source = self::SOURCE_GENERIC;
    public string $file_path = '';
    public string $original_filename = '';

    // Status
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public string $status = self::STATUS_PENDING;

    // Progress tracking
    public int $total_rows = 0;
    public int $processed_rows = 0;
    public int $imported_count = 0;
    public int $skipped_count = 0;
    public int $error_count = 0;
    public array $errors = [];

    // Options
    public array $options = [];

    // Timestamps
    public ?string $started_at = null;
    public ?string $completed_at = null;
    public string $created_at = '';

    /**
     * Create from database row
     */
    public static function from_row(array $row): self {
        $job = new self();

        $job->id = (int) ($row['id'] ?? 0);
        $job->source = $row['source'] ?? self::SOURCE_GENERIC;
        $job->file_path = $row['file_path'] ?? '';
        $job->original_filename = $row['original_filename'] ?? '';
        $job->status = $row['status'] ?? self::STATUS_PENDING;
        $job->total_rows = (int) ($row['total_rows'] ?? 0);
        $job->processed_rows = (int) ($row['processed_rows'] ?? 0);
        $job->imported_count = (int) ($row['imported_count'] ?? 0);
        $job->skipped_count = (int) ($row['skipped_count'] ?? 0);
        $job->error_count = (int) ($row['error_count'] ?? 0);
        $job->errors = isset($row['errors']) && $row['errors'] && json_decode($row['errors'], true) ? json_decode($row['errors'], true) : [];
        $job->options = isset($row['options']) && $row['options'] && json_decode($row['options'], true) ? json_decode($row['options'], true) : [];
        $job->started_at = $row['started_at'] ?? null;
        $job->completed_at = $row['completed_at'] ?? null;
        $job->created_at = $row['created_at'] ?? '';

        return $job;
    }

    /**
     * Convert to array for database
     */
    public function to_array(): array {
        return [
            'source' => $this->source,
            'file_path' => $this->file_path,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'imported_count' => $this->imported_count,
            'skipped_count' => $this->skipped_count,
            'error_count' => $this->error_count,
            'errors' => wp_json_encode($this->errors),
            'options' => wp_json_encode($this->options),
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
        ];
    }

    /**
     * Get status label
     */
    public function get_status_label(): string {
        $labels = [
            self::STATUS_PENDING => __('Pending', 'yay-customer-reviews-woocommerce'),
            self::STATUS_PROCESSING => __('Processing', 'yay-customer-reviews-woocommerce'),
            self::STATUS_COMPLETED => __('Completed', 'yay-customer-reviews-woocommerce'),
            self::STATUS_FAILED => __('Failed', 'yay-customer-reviews-woocommerce'),
            self::STATUS_CANCELLED => __('Cancelled', 'yay-customer-reviews-woocommerce'),
        ];

        return $labels[$this->status] ?? $this->status;
    }

    /**
     * Get source label
     */
    public function get_source_label(): string {
        $labels = [
            self::SOURCE_YOTPO => 'Yotpo',
            self::SOURCE_JUDGEME => 'Judge.me',
            self::SOURCE_LOOX => 'Loox',
            self::SOURCE_STAMPED => 'Stamped.io',
            self::SOURCE_GENERIC => __('Generic CSV', 'yay-customer-reviews-woocommerce'),
            self::SOURCE_CUSREV => 'CusRev',
            self::SOURCE_YAYREVIEWS => 'YayReviews',
        ];

        return $labels[$this->source] ?? $this->source;
    }

    /**
     * Get progress percentage
     */
    public function get_progress(): float {
        if ($this->total_rows === 0) {
            return 0;
        }

        return round($this->processed_rows / $this->total_rows * 100, 1);
    }

    /**
     * Check if job can be processed
     */
    public function can_process(): bool {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }

    /**
     * Check if job is complete
     */
    public function is_complete(): bool {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED, self::STATUS_CANCELLED], true);
    }

    /**
     * Add error to log
     */
    public function add_error(int $row, string $message): void {
        $this->errors[] = [
            'row' => $row,
            'message' => $message,
            'time' => current_time('mysql'),
        ];
        $this->error_count++;
    }

    /**
     * Get available sources
     */
    public static function get_sources(): array {
        return [
            self::SOURCE_YOTPO => [
                'label' => 'Yotpo',
                'description' => __('Import reviews exported from Yotpo', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_JUDGEME => [
                'label' => 'Judge.me',
                'description' => __('Import reviews exported from Judge.me', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_LOOX => [
                'label' => 'Loox',
                'description' => __('Import reviews exported from Loox', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_STAMPED => [
                'label' => 'Stamped.io',
                'description' => __('Import reviews exported from Stamped.io', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_GENERIC => [
                'label' => __('Generic CSV', 'yay-customer-reviews-woocommerce'),
                'description' => __('Import from custom CSV format', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_CUSREV => [
                'label' => 'CusRev',
                'description' => __('Import reviews exported from CusRev', 'yay-customer-reviews-woocommerce'),
            ],
            self::SOURCE_YAYREVIEWS => [
                'label' => __('YayReviews (another site)', 'yay-customer-reviews-woocommerce'),
                'description' => __('Import reviews exported from YayReviews on another site (Tools > Export). Requires YayReviews Pro.', 'yay-customer-reviews-woocommerce'),
            ],
        ];
    }
}
