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
     * Fetch order IDs for a customer's purchases of a specific product (HPOS-compatible)
     */
    public function fetch_order_ids_for_customer_product(int $user_id, int $parent_product_id, array $statuses): array {
        global $wpdb;
        $limit = (int) apply_filters('yayrev_purchase_dropdown_order_limit', 20, $parent_product_id, $user_id);
        // Non-positive filter value means "no limit": bind a max row count so LIMIT stays a prepared placeholder
        $row_limit = $limit > 0 ? $limit : PHP_INT_MAX;

        $status_in = array_map(function ($status) {
            return str_starts_with($status, 'wc-') ? $status : 'wc-' . $status;
        }, $statuses);
        $status_placeholders = implode(',', array_fill(0, count($status_in), '%s'));

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $order_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT o.id
                FROM {$wpdb->prefix}wc_orders o
                INNER JOIN {$wpdb->prefix}wc_order_product_lookup opl ON o.id = opl.order_id
                WHERE o.customer_id = %d
                AND opl.product_id = %d
                AND o.status IN ($status_placeholders)
                ORDER BY o.date_created_gmt DESC
                LIMIT %d",
                array_merge([$user_id, $parent_product_id], $status_in, [$row_limit])
            ));

            // Fallback: query order items directly
            if (empty($order_ids)) {
                $order_ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT o.id
                    FROM {$wpdb->prefix}wc_orders o
                    INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.id = oi.order_id AND oi.order_item_type = 'line_item'
                    INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id' AND oim.meta_value = %d
                    WHERE o.customer_id = %d
                    AND o.status IN ($status_placeholders)
                    ORDER BY o.date_created_gmt DESC
                    LIMIT %d",
                    array_merge([$parent_product_id, $user_id], $status_in, [$row_limit])
                ));
            }
        } else {
            $order_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_customer_user'
                INNER JOIN {$wpdb->prefix}wc_order_product_lookup opl ON p.ID = opl.order_id
                WHERE pm.meta_value = %d
                AND opl.product_id = %d
                AND p.post_type = 'shop_order'
                AND p.post_status IN ($status_placeholders)
                ORDER BY p.post_date DESC
                LIMIT %d",
                array_merge([$user_id, $parent_product_id], $status_in, [$row_limit])
            ));

            // Fallback: query order items directly
            if (empty($order_ids)) {
                $order_ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT p.ID
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_customer_user' AND pm.meta_value = %d
                    INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON p.ID = oi.order_id AND oi.order_item_type = 'line_item'
                    INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_product_id' AND oim.meta_value = %d
                    WHERE p.post_type = 'shop_order'
                    AND p.post_status IN ($status_placeholders)
                    ORDER BY p.post_date DESC
                    LIMIT %d",
                    array_merge([$user_id, $parent_product_id], $status_in, [$row_limit])
                ));
            }
        }

        return is_array($order_ids) ? $order_ids : [];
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
     * Get variation IDs already reviewed by this user for this product (any order)
     */
    public function get_reviewed_variation_ids(int $user_id, int $parent_product_id): array {
        if ($user_id <= 0 || $parent_product_id <= 0) {
            return [];
        }

        $comment_ids = get_comments([
            'user_id' => $user_id,
            'post_id' => $parent_product_id,
            'type' => 'review',
            'status' => 'all',
            'fields' => 'ids',
            'meta_key' => ReviewMeta::PURCHASE_VARIATION_ID,
            'meta_compare' => 'EXISTS',
        ]);

        $reviewed_variation_ids = [];
        foreach ($comment_ids as $comment_id) {
            $variation_id = get_comment_meta((int) $comment_id, ReviewMeta::PURCHASE_VARIATION_ID, true);
            if ($variation_id) {
                $reviewed_variation_ids[] = (int) $variation_id;
            }
        }

        return array_values(array_unique($reviewed_variation_ids));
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
