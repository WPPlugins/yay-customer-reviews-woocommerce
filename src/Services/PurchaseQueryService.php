<?php
namespace YayRev\Services;

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * PurchaseQueryService - Database queries for purchase/variation data
 */
class PurchaseQueryService {

    /** @var array<string, string> Runtime cache for parent product images */
    private array $parent_image_cache = [];

    /**
     * Count the distinct orders in the given statuses that contain a product,
     * matched by customer ID or billing email like wc_customer_bought_product(),
     * so a member's earlier guest orders count too (HPOS-compatible).
     *
     * Reads order item meta rather than wc_order_product_lookup, which can lag
     * behind a new order. _product_id holds a variation's parent, so every
     * variation counts toward its parent product.
     */
    public function count_orders_for_customer_product(int $user_id, string $email, int $product_id, array $statuses): int {
        global $wpdb;

        if ($product_id <= 0 || ($user_id <= 0 && $email === '') || empty($statuses)) {
            return 0;
        }

        $status_in = array_map(function ($status) {
            return str_starts_with($status, 'wc-') ? $status : 'wc-' . $status;
        }, $statuses);
        $status_placeholders = implode(',', array_fill(0, count($status_in), '%s'));

        // An empty email never matches a real order, but a 0 customer ID would match every guest order.
        $customer_id = $user_id > 0 ? $user_id : -1;
        $email = $email !== '' ? $email : '-';

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT o.id)
                FROM {$wpdb->prefix}wc_orders o
                INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.id = oi.order_id AND oi.order_item_type = 'line_item'
                INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id'
                WHERE oim.meta_value = %d
                AND (o.customer_id = %d OR o.billing_email = %s)
                AND o.type = 'shop_order'
                AND o.status IN ($status_placeholders)",
                array_merge([$product_id, $customer_id, $email], $status_in)
            ));
        } else {
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID)
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON p.ID = oi.order_id AND oi.order_item_type = 'line_item'
                INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id'
                LEFT JOIN {$wpdb->postmeta} pm_user ON p.ID = pm_user.post_id AND pm_user.meta_key = '_customer_user'
                LEFT JOIN {$wpdb->postmeta} pm_email ON p.ID = pm_email.post_id AND pm_email.meta_key = '_billing_email'
                WHERE oim.meta_value = %d
                AND (pm_user.meta_value = %d OR pm_email.meta_value = %s)
                AND p.post_type = 'shop_order'
                AND p.post_status IN ($status_placeholders)",
                array_merge([$product_id, $customer_id, $email], $status_in)
            ));
        }

        return (int) $count;
    }

    /**
     * The customer's line items of a product in orders of the given statuses, oldest first,
     * matched by customer ID or billing email (HPOS-compatible). Reads order item meta,
     * so a variation counts toward its parent product.
     *
     * @return array<int, array{order_id: int, order_item_id: int, variation_id: int, date: string}>
     */
    public function fetch_customer_product_items(int $user_id, string $email, int $product_id, array $statuses): array {
        global $wpdb;

        if ($product_id <= 0 || ($user_id <= 0 && $email === '') || empty($statuses)) {
            return [];
        }

        $status_in = array_map(function ($status) {
            return str_starts_with($status, 'wc-') ? $status : 'wc-' . $status;
        }, $statuses);
        $status_placeholders = implode(',', array_fill(0, count($status_in), '%s'));

        $customer_id = $user_id > 0 ? $user_id : -1;
        $email = $email !== '' ? $email : '-';

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT o.id AS order_id, oi.order_item_id, COALESCE(vim.meta_value, 0) AS variation_id, o.date_created_gmt AS date
                FROM {$wpdb->prefix}wc_orders o
                INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.id = oi.order_id AND oi.order_item_type = 'line_item'
                INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id'
                LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta vim ON oi.order_item_id = vim.order_item_id AND vim.meta_key = '_variation_id'
                WHERE oim.meta_value = %d
                AND (o.customer_id = %d OR o.billing_email = %s)
                AND o.type = 'shop_order'
                AND o.status IN ($status_placeholders)
                ORDER BY o.date_created_gmt ASC, oi.order_item_id ASC",
                array_merge([$product_id, $customer_id, $email], $status_in)
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID AS order_id, oi.order_item_id, COALESCE(vim.meta_value, 0) AS variation_id, p.post_date_gmt AS date
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON p.ID = oi.order_id AND oi.order_item_type = 'line_item'
                INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id'
                LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta vim ON oi.order_item_id = vim.order_item_id AND vim.meta_key = '_variation_id'
                LEFT JOIN {$wpdb->postmeta} pm_user ON p.ID = pm_user.post_id AND pm_user.meta_key = '_customer_user'
                LEFT JOIN {$wpdb->postmeta} pm_email ON p.ID = pm_email.post_id AND pm_email.meta_key = '_billing_email'
                WHERE oim.meta_value = %d
                AND (pm_user.meta_value = %d OR pm_email.meta_value = %s)
                AND p.post_type = 'shop_order'
                AND p.post_status IN ($status_placeholders)
                ORDER BY p.post_date_gmt ASC, oi.order_item_id ASC",
                array_merge([$product_id, $customer_id, $email], $status_in)
            ), ARRAY_A);
        }

        $items = [];
        $refunded_orders = [];
        foreach ((array) $rows as $row) {
            $order_id = (int) $row['order_id'];
            if (!array_key_exists($order_id, $refunded_orders)) {
                $order = \wc_get_order($order_id);
                $refunded_orders[$order_id] = $order instanceof \WC_Order && $order->get_refunds() ? $order : null;
            }
            if ($refunded_orders[$order_id]) {
                $item = $refunded_orders[$order_id]->get_item((int) $row['order_item_id']);
                if ($item instanceof \WC_Order_Item_Product && $this->is_item_fully_refunded($refunded_orders[$order_id], (int) $row['order_item_id'], $item)) {
                    continue;
                }
            }
            $items[] = [
                'order_id' => (int) $row['order_id'],
                'order_item_id' => (int) $row['order_item_id'],
                'variation_id' => (int) $row['variation_id'],
                'date' => (string) $row['date'],
            ];
        }

        return $items;
    }

    /**
     * Get order item IDs already reviewed by this user for this product
     */
    public function get_reviewed_purchase_order_item_ids(int $user_id, int $parent_product_id): array {
        if ($user_id <= 0 || $parent_product_id <= 0) {
            return [];
        }

        $comment_ids = get_comments([
            'user_id' => $user_id,
            'post_id' => $parent_product_id,
            'type' => 'review',
            'status' => 'all',
            'fields' => 'ids',
            'meta_key' => ReviewMeta::PURCHASE_ORDER_ITEM_ID,
            'meta_compare' => 'EXISTS',
        ]);

        $reviewed_item_ids = [];
        foreach ($comment_ids as $comment_id) {
            $item_id = get_comment_meta((int) $comment_id, ReviewMeta::PURCHASE_ORDER_ITEM_ID, true);
            if ($item_id) {
                $reviewed_item_ids[] = (int) $item_id;
            }
        }

        return array_values(array_unique($reviewed_item_ids));
    }


    /**
     * Get variation image URL, fallback to parent product image
     */
    public function get_purchase_image_url(int $variation_id, int $parent_product_id): string {
        $variation = \wc_get_product($variation_id);
        $image_id = $variation ? $variation->get_image_id() : 0;

        if (!$image_id) {
            $image_id = $this->get_parent_image_id($parent_product_id);
        }

        if (!$image_id) {
            return '';
        }

        $url = wp_get_attachment_image_url($image_id, 'thumbnail');
        return $url ? $url : '';
    }

    /**
     * Get parent product image ID (cached per request to avoid repeated wc_get_product calls)
     */
    private function get_parent_image_id(int $parent_product_id): int {
        $cache_key = (string) $parent_product_id;
        if (!isset($this->parent_image_cache[$cache_key])) {
            $parent = \wc_get_product($parent_product_id);
            $this->parent_image_cache[$cache_key] = $parent ? (int) $parent->get_image_id() : 0;
        }
        return $this->parent_image_cache[$cache_key];
    }

    /**
     * Check if an order item is fully refunded
     */
    public function is_item_fully_refunded(\WC_Order $order, int $item_id, \WC_Order_Item_Product $item): bool {
        $refunded_qty = $order->get_qty_refunded_for_item($item_id);
        if (!$refunded_qty) {
            return false;
        }

        return abs($refunded_qty) >= $item->get_quantity();
    }
}
