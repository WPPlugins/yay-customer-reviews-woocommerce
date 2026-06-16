<?php
namespace YayRev\Services;

use YayRev\Models\ReviewMeta;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * ReviewPurchaseService - Handle purchase/variation review logic
 */
class ReviewPurchaseService {
    private PurchaseQueryService $query_service;
    private PurchaseLabelBuilder $label_builder;

    /** @var array<string, array|WP_Error> Runtime cache for validated selection data */
    private array $selection_cache = [];

    public function __construct(?PurchaseQueryService $query_service = null, ?PurchaseLabelBuilder $label_builder = null) {
        $this->query_service = $query_service ?? new PurchaseQueryService();
        $this->label_builder = $label_builder ?? new PurchaseLabelBuilder();
    }

    /**
     * Get purchased variation options for dropdown
     */
    public function get_purchased_variation_options(int $parent_product_id, int $user_id): array {
        if ($parent_product_id <= 0 || $user_id <= 0) {
            return [];
        }

        $parent_product = \wc_get_product($parent_product_id);
        if (!$parent_product || !$parent_product->is_type('variable')) {
            return [];
        }

        $cache_key = $this->get_purchase_cache_key($user_id, $parent_product_id);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $statuses = apply_filters('yayrev_purchase_dropdown_order_statuses', ['completed', 'refunded'], $parent_product_id, $user_id);
        $order_ids = $this->query_service->fetch_order_ids_for_customer_product($user_id, $parent_product_id, $statuses);

        if (empty($order_ids)) {
            return [];
        }

        $orders = [];
        foreach ($order_ids as $order_id) {
            $order = \wc_get_order((int) $order_id);
            if ($order) {
                $orders[] = $order;
            }
        }

        $reviewed_item_ids = $this->query_service->get_reviewed_purchase_order_item_ids($user_id, $parent_product_id);
        $reviewed_variation_ids = $this->query_service->get_reviewed_variation_ids($user_id, $parent_product_id);
        $options = [];
        $parent_name = $parent_product->get_name();

        foreach ($orders as $order) {
            if (!$order instanceof \WC_Order) {
                continue;
            }

            foreach ($order->get_items('line_item') as $item_id => $item) {
                if (!$item instanceof \WC_Order_Item_Product) {
                    continue;
                }

                $variation_id = (int) $item->get_variation_id();
                if ($variation_id <= 0 || (int) $item->get_product_id() !== $parent_product_id) {
                    continue;
                }

                if (in_array((int) $item_id, $reviewed_item_ids, true)) {
                    continue;
                }

                if (in_array($variation_id, $reviewed_variation_ids, true)) {
                    continue;
                }

                $attributes = $this->label_builder->get_purchase_attributes($item);
                $label = $this->label_builder->build_purchase_label($item, $attributes, $order->get_date_created());

                $options[] = [
                    'order_id' => (int) $order->get_id(),
                    'order_item_id' => (int) $item_id,
                    'parent_product_id' => $parent_product_id,
                    'variation_id' => $variation_id,
                    'attributes' => is_array($attributes) ? $attributes : [],
                    'label' => $label['label'],
                    'attributes_label' => $label['attributes_label'],
                    'product_name' => $parent_name ?: $item->get_name(),
                    'image_url' => $this->query_service->get_purchase_image_url($variation_id, $parent_product_id),
                ];
            }
        }

        $options = apply_filters('yayrev_purchase_dropdown_options', $options, $parent_product_id, $user_id);

        $cache_ttl = (int) apply_filters('yayrev_purchase_dropdown_cache_ttl', 15 * MINUTE_IN_SECONDS);
        if ($cache_ttl > 0) {
            set_transient($cache_key, $options, $cache_ttl);
        }

        return $options;
    }

    /**
     * Invalidate purchase dropdown cache for an order
     */
    public function invalidate_cache_purchase_dropdown(int $order_id, string $new_status = ''): void {

        if (empty($new_status)) {
            return;
        }

        $order = \wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return;
        }

        $user_id = (int) $order->get_customer_id();
        if ($user_id <= 0) {
            return;
        }

        $product_ids = [];
        foreach ($order->get_items('line_item') as $item) {
            if (!$item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $product = $item->get_product();
            if ($product && $product->is_type('variation')) {
                $parent_id = (int) $product->get_parent_id();
                if ($parent_id > 0) {
                    $product_ids[] = $parent_id;
                }
                continue;
            }

            $product_id = (int) $item->get_product_id();
            if ($product_id > 0) {
                $product_ids[] = $product_id;
            }
        }

        foreach (array_unique($product_ids) as $product_id) {
            delete_transient($this->get_purchase_cache_key($user_id, (int) $product_id));
        }
    }

    /**
     * Check if purchase dropdown is required for a product/user combination
     */
    public function is_purchase_dropdown_required(array $options, int $product_id, int $user_id): bool {
        $required = (bool) apply_filters('yayrev_purchase_dropdown_required', false, $product_id, $user_id); //Temp not require purchase selection
        return $required && !empty($options);
    }

    /**
     * Validate selected purchased variation
     *
     * @return true|WP_Error
     */
    public function validate_purchase_selection(int $order_item_id, int $parent_product_id, int $user_id) {
        $data = $this->get_purchase_selection_data($order_item_id, $parent_product_id, $user_id);
        return is_wp_error($data) ? $data : true;
    }

    /**
     * Save purchase meta for review
     */
    public function save_purchase_meta(int $comment_id, int $order_item_id, int $parent_product_id, int $user_id): bool {
        $data = $this->get_purchase_selection_data($order_item_id, $parent_product_id, $user_id);
        if (is_wp_error($data)) {
            return false;
        }

        ReviewMeta::for_review($comment_id)->set_purchase_meta($data);

        // Invalidate dropdown cache after review is saved (item now reviewed)
        delete_transient($this->get_purchase_cache_key($user_id, $parent_product_id));

        return true;
    }

    private function get_purchase_cache_key(int $user_id, int $parent_product_id): string {
        return sprintf('yayrev_purchase_options_%d_%d', $user_id, $parent_product_id);
    }

    /**
     * Build and validate purchase selection data
     *
     * @return array|WP_Error
     */
    private function get_purchase_selection_data(int $order_item_id, int $parent_product_id, int $user_id) {
        $cache_key = sprintf('%d_%d_%d', $order_item_id, $parent_product_id, $user_id);
        if (isset($this->selection_cache[$cache_key])) {
            return $this->selection_cache[$cache_key];
        }

        if ($order_item_id <= 0 || $parent_product_id <= 0 || $user_id <= 0) {
            return new WP_Error('purchase_invalid', __('Selected purchase is invalid.', 'yay-customer-reviews-woocommerce'));
        }

        $item = null;
        if (\function_exists('wc_get_order_item')) {
            $item = \wc_get_order_item($order_item_id);
        } elseif (\class_exists('\WC_Order_Factory') && \method_exists('\WC_Order_Factory', 'get_order_item')) {
            $item = \WC_Order_Factory::get_order_item($order_item_id);
        }
        if (!$item instanceof \WC_Order_Item_Product) {
            return new WP_Error('purchase_invalid', __('Selected purchase is invalid.', 'yay-customer-reviews-woocommerce'));
        }

        $variation_id = (int) $item->get_variation_id();
        if ($variation_id <= 0) {
            return new WP_Error('purchase_not_variation', __('Please select a purchased variation.', 'yay-customer-reviews-woocommerce'));
        }

        if ((int) $item->get_product_id() !== $parent_product_id) {
            return new WP_Error('purchase_wrong_product', __('Selected purchase does not match this product.', 'yay-customer-reviews-woocommerce'));
        }

        $order = \wc_get_order($item->get_order_id());
        if (!$order instanceof \WC_Order) {
            return new WP_Error('purchase_invalid_order', __('Selected purchase is invalid.', 'yay-customer-reviews-woocommerce'));
        }

        if ((int) $order->get_customer_id() !== $user_id) {
            return new WP_Error('purchase_invalid_owner', __('Selected purchase does not belong to your account.', 'yay-customer-reviews-woocommerce'));
        }

        $statuses = apply_filters('yayrev_purchase_dropdown_order_statuses', ['completed'], $parent_product_id, $user_id);
        if (!in_array($order->get_status(), $statuses, true)) {
            return new WP_Error('purchase_invalid_status', __('Selected purchase is not in a valid order status.', 'yay-customer-reviews-woocommerce'));
        }

        // Allow review for refunded items
        // $skip_refunded = (bool) apply_filters('yayrev_purchase_dropdown_skip_refunded', true, $parent_product_id, $user_id);
        // if ($skip_refunded && $this->query_service->is_item_fully_refunded($order, $order_item_id, $item)) {
        //     return new WP_Error('purchase_refunded', __('Selected purchase has been refunded.', 'yay-customer-reviews-woocommerce'));
        // }

        $allow_duplicate = (bool) apply_filters('yayrev_purchase_dropdown_allow_duplicate', false, $parent_product_id, $user_id, $order_item_id);
        if (!$allow_duplicate) {
            $reviewed_item_ids = $this->query_service->get_reviewed_purchase_order_item_ids($user_id, $parent_product_id);
            if (in_array((int) $order_item_id, $reviewed_item_ids, true)) {
                return new WP_Error('purchase_already_reviewed', __('This purchased item has already been reviewed.', 'yay-customer-reviews-woocommerce'));
            }
        }

        $attributes = $this->label_builder->get_purchase_attributes($item);
        $label = $this->label_builder->build_purchase_label($item, $attributes, $order->get_date_created())['attributes_label'];

        $result = [
            'order_id' => (int) $order->get_id(),
            'order_item_id' => (int) $order_item_id,
            'variation_id' => $variation_id,
            'attributes' => is_array($attributes) ? $attributes : [],
            'attributes_label' => $label,
        ];

        $this->selection_cache[$cache_key] = $result;
        return $result;
    }
}
