<?php
namespace YayRev\Services;

defined('ABSPATH') || exit;

/**
 * OrderReviewStatusService - Whether each purchase in an order has its review,
 * saved on the order so the WooCommerce Orders list can show and filter it.
 */
class OrderReviewStatusService {
    public const META_KEY = '_yayrev_review_status';

    public const ALL     = 'all';
    public const PARTIAL = 'partial';
    public const NONE    = 'none';

    public const BACKFILL_HOOK   = 'yayrev_backfill_order_review_status';
    public const BACKFILL_OPTION = 'yayrev_order_review_status_backfill';

    private const BATCH_SIZE = 50;

    private ReviewLimitService $limits;

    /** @var array<string, array{product_id: int, user_id: int, email: string}> Customer purchases to refresh at shutdown */
    private array $pending = [];

    public function __construct(ReviewLimitService $limits) {
        $this->limits = $limits;
    }

    public function register(): void {
        add_action('wp_insert_comment', [$this, 'on_review_changed'], 10, 1);
        add_action('wp_set_comment_status', [$this, 'on_review_changed'], 10, 1);
        add_action('edit_comment', [$this, 'on_review_changed'], 10, 1);
        add_action('delete_comment', [$this, 'on_review_changed'], 10, 1);
        add_filter('wp_update_comment_data', [$this, 'on_review_updating'], 10, 2);
        add_action('woocommerce_order_status_changed', [$this, 'on_order_changed'], 10, 1);
        add_action('woocommerce_order_refunded', [$this, 'on_order_changed'], 10, 1);
        add_action('update_option_yayrev_settings', [$this, 'on_settings_updated'], 10, 2);
        add_action('shutdown', [$this, 'flush']);
        add_action(self::BACKFILL_HOOK, [$this, 'backfill'], 10, 1);
        add_action('init', [$this, 'maybe_schedule_backfill'], 20);
    }

    /**
     * 'all', 'partial' or 'none' for an order whose purchases count, '' otherwise
     * (not completed, or fully refunded).
     */
    public function compute(\WC_Order $order): string {
        $user_id = (int) $order->get_customer_id();
        if (!in_array($order->get_status(), $this->limits->eligible_statuses(0, $user_id), true)) {
            return '';
        }

        $order_id = (int) $order->get_id();
        $email    = (string) $order->get_billing_email();
        $total    = 0;
        $reviewed = 0;
        foreach ($this->product_ids($order) as $product_id) {
            $in_order = count($this->limits->units_in_order($this->limits->get_purchase_units($product_id, $user_id, $email), $order_id));
            if (!$in_order) {
                continue;
            }
            $left      = count($this->limits->units_in_order($this->limits->unreviewed_units($product_id, $user_id, $email), $order_id));
            $total    += $in_order;
            $reviewed += $in_order - $left;
        }

        if ($total === 0) {
            return '';
        }

        return $reviewed === 0 ? self::NONE : ($reviewed === $total ? self::ALL : self::PARTIAL);
    }

    /**
     * @param int|\WC_Order $order
     */
    public function refresh($order): void {
        $order = $order instanceof \WC_Order ? $order : wc_get_order((int) $order);
        if (!$order instanceof \WC_Order || $order->get_type() !== 'shop_order') {
            return;
        }

        $status = $this->compute($order);
        if ($status === (string) $order->get_meta(self::META_KEY)) {
            return;
        }

        if ($status === '') {
            $order->delete_meta_data(self::META_KEY);
        } else {
            $order->update_meta_data(self::META_KEY, $status);
        }
        $order->save_meta_data();
    }

    public function on_review_changed($comment_id): void {
        $comment = get_comment((int) $comment_id);
        if ($comment instanceof \WP_Comment) {
            $this->queue_review((array) $comment->to_array());
        }
    }

    /**
     * Remember who a review belonged to before an edit, so a changed author's orders refresh too.
     *
     * @param array $data
     * @param array $old Comment row before the edit.
     * @return array
     */
    public function on_review_updating($data, $old) {
        if (is_array($old)) {
            $this->queue_review($old);
        }
        return $data;
    }

    public function on_order_changed($order_id): void {
        $order = wc_get_order((int) $order_id);
        if (!$order instanceof \WC_Order) {
            return;
        }

        $this->refresh($order);
        foreach ($this->product_ids($order) as $product_id) {
            $this->queue($product_id, (int) $order->get_customer_id(), (string) $order->get_billing_email());
        }
    }

    /**
     * Another review limit or purchase unit changes which purchases each review covers: fill every order again.
     *
     * @param mixed $old_value
     * @param mixed $value
     */
    public function on_settings_updated($old_value, $value): void {
        if (ReviewLimitService::effective_unit_for($old_value) === ReviewLimitService::effective_unit_for($value)) {
            return;
        }

        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::BACKFILL_HOOK, null, YAYREV_AS_GROUP);
        }
        update_option(self::BACKFILL_OPTION, 1, false);
    }

    /**
     * Refresh every order of the customers and products changed in this request.
     */
    public function flush(): void {
        $pending       = $this->pending;
        $this->pending = [];

        foreach ($pending as $purchase) {
            $units = $this->limits->get_purchase_units($purchase['product_id'], $purchase['user_id'], $purchase['email'], ReviewLimitService::UNIT_ORDER);
            foreach (array_unique(array_column($units, 'order_id')) as $order_id) {
                $this->refresh((int) $order_id);
            }
        }
    }

    /**
     * Queue the one-off fill for existing orders once the upgrade (or a purchase unit change) asked for it.
     */
    public function maybe_schedule_backfill(): void {
        if (!get_option(self::BACKFILL_OPTION) || !function_exists('as_enqueue_async_action')) {
            return;
        }

        if (as_has_scheduled_action(self::BACKFILL_HOOK, null, YAYREV_AS_GROUP) || as_enqueue_async_action(self::BACKFILL_HOOK, ['after_id' => 0], YAYREV_AS_GROUP) > 0) {
            delete_option(self::BACKFILL_OPTION);
        }
    }

    /**
     * Save the status of the next batch of completed orders after $after_id, then queue the next batch.
     */
    public function backfill($after_id = 0): void {
        $order_ids = $this->next_order_ids(max(0, (int) $after_id));

        foreach ($order_ids as $order_id) {
            $this->refresh($order_id);
        }

        if (count($order_ids) === self::BATCH_SIZE) {
            as_enqueue_async_action(self::BACKFILL_HOOK, ['after_id' => end($order_ids)], YAYREV_AS_GROUP);
        }
    }

    /**
     * @return int[]
     */
    private function next_order_ids(int $after_id): array {
        global $wpdb;

        $statuses     = array_map(static function ($status) {
            return 'wc-' . $status;
        }, $this->limits->eligible_statuses(0, 0));
        if (empty($statuses)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($statuses), '%s'));

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}wc_orders
                WHERE type = 'shop_order' AND status IN ($placeholders) AND id > %d
                ORDER BY id ASC LIMIT %d",
                array_merge($statuses, [$after_id, self::BATCH_SIZE])
            ));
        } else {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                WHERE post_type = 'shop_order' AND post_status IN ($placeholders) AND ID > %d
                ORDER BY ID ASC LIMIT %d",
                array_merge($statuses, [$after_id, self::BATCH_SIZE])
            ));
        }

        return array_map('intval', (array) $ids);
    }

    private function queue_review(array $comment): void {
        if (($comment['comment_type'] ?? '') !== 'review' || (int) ($comment['comment_parent'] ?? 0) > 0) {
            return;
        }

        $this->queue((int) ($comment['comment_post_ID'] ?? 0), (int) ($comment['user_id'] ?? 0), (string) ($comment['comment_author_email'] ?? ''));
    }

    private function queue(int $product_id, int $user_id, string $email): void {
        if ($product_id <= 0 || ($user_id <= 0 && $email === '')) {
            return;
        }

        $this->pending[$product_id . '|' . $user_id . '|' . strtolower($email)] = [
            'product_id' => $product_id,
            'user_id'    => $user_id,
            'email'      => $email,
        ];
    }

    /**
     * @return int[]
     */
    private function product_ids(\WC_Order $order): array {
        $product_ids = [];
        foreach ($order->get_items('line_item') as $item) {
            if ($item instanceof \WC_Order_Item_Product && $item->get_product_id() > 0) {
                $product_ids[(int) $item->get_product_id()] = true;
            }
        }
        return array_keys($product_ids);
    }
}
