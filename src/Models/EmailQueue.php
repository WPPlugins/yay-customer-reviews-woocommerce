<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

/**
 * EmailQueue Model - Represents a queued email
 */
class EmailQueue {
    // Email types
    public const TYPE_REVIEW_REQUEST       = 'review_request';
    public const TYPE_QNA_NEW_QUESTION     = 'qna_new_question';
    public const TYPE_QNA_ANSWER_PUBLISHED = 'qna_answer_published';
    public const TYPE_QNA_ANSWER_PRIVATE   = 'qna_answer_private';

    // Statuses
    public const STATUS_PENDING = 'pending';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public int $id = 0;
    public int $order_id = 0;
    public string $customer_email = '';
    public string $customer_name = '';
    public array $product_ids = [];
    public string $email_type = '';
    public string $status = self::STATUS_PENDING;
    public string $scheduled_at = '';
    public ?string $sent_at = null;
    public int $attempts = 0;
    public ?string $last_attempt_at = null;
    public ?string $last_error = null;
    public ?string $rule_id = null;
    /** Type-specific extras stored as JSON (store review requests keep review_token / vendor_id here). */
    public array $meta = [];
    public string $created_at = '';
    public string $updated_at = '';

    /**
     * Create from database row
     */
    public static function from_row(object $row): self {
        $email = new self();
        $email->id = (int) $row->id;
        $email->order_id = (int) $row->order_id;
        $email->customer_email = $row->customer_email;
        $email->customer_name = $row->customer_name ?? '';
        $email->product_ids = maybe_unserialize($row->product_ids) ?: [];
        $email->email_type = $row->email_type;
        $email->status = $row->status;
        $email->scheduled_at = $row->scheduled_at;
        $email->sent_at = $row->sent_at;
        $email->attempts = (int) $row->attempts;
        $email->last_attempt_at = $row->last_attempt_at;
        $email->last_error = $row->last_error;
        $email->rule_id = $row->rule_id ?? null;
        $email->meta = is_array($decoded = json_decode((string) ($row->meta ?? ''), true)) ? $decoded : [];
        $email->created_at = $row->created_at;
        $email->updated_at = $row->updated_at;

        return $email;
    }

    /**
     * Convert to array for database
     */
    public function to_array(): array {
        return [
            'order_id' => $this->order_id,
            'customer_email' => $this->customer_email,
            'customer_name' => $this->customer_name,
            'product_ids' => maybe_serialize($this->product_ids),
            'email_type' => $this->email_type,
            'rule_id' => $this->rule_id,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at,
            'sent_at' => $this->sent_at,
            'attempts' => $this->attempts,
            'last_attempt_at' => $this->last_attempt_at,
            'last_error' => $this->last_error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Get WC order
     */
    public function get_order(): ?\WC_Order {
        return wc_get_order($this->order_id) ?: null;
    }

    /**
     * Get products
     */
    public function get_products(): array {
        $products = [];
        foreach ($this->product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $products[] = $product;
            }
        }
        return $products;
    }

    /**
     * Check if can be sent
     */
    public function can_send(): bool {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_SCHEDULED], true);
    }

    /**
     * Check if is pending
     */
    public function is_pending(): bool {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if already sent
     */
    public function is_sent(): bool {
        return $this->status === self::STATUS_SENT;
    }

    /**
     * Check if failed
     */
    public function is_failed(): bool {
        return $this->status === self::STATUS_FAILED;
    }

    /**
     * Check if cancelled
     */
    public function is_cancelled(): bool {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Get status label
     */
    public function get_status_label(): string {
        $labels = [
            self::STATUS_PENDING => __('Pending', 'yay-customer-reviews-woocommerce'),
            self::STATUS_SCHEDULED => __('Scheduled', 'yay-customer-reviews-woocommerce'),
            self::STATUS_SENT => __('Sent', 'yay-customer-reviews-woocommerce'),
            self::STATUS_FAILED => __('Failed', 'yay-customer-reviews-woocommerce'),
            self::STATUS_CANCELLED => __('Cancelled', 'yay-customer-reviews-woocommerce'),
        ];

        return $labels[$this->status] ?? $this->status;
    }

    /**
     * Get email type label
     */
    public function get_type_label(): string {
        $labels = [
            self::TYPE_REVIEW_REQUEST => __('Review Request', 'yay-customer-reviews-woocommerce'),
            'store_review_request'    => __('Store Review Request', 'yay-customer-reviews-woocommerce'),
        ];

        return $labels[$this->email_type] ?? $this->email_type;
    }
}
