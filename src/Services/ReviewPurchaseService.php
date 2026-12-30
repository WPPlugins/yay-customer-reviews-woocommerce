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
    private ReviewLimitService $limit_service;

    /** @var array<string, array|WP_Error> Runtime cache for validated selection data */
    private array $selection_cache = [];

    public function __construct(ReviewLimitService $limit_service, ?PurchaseQueryService $query_service = null, ?PurchaseLabelBuilder $label_builder = null) {
        $this->query_service = $query_service ?? new PurchaseQueryService();
        $this->limit_service = $limit_service;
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
        $per_purchase   = $this->limit_service->is_per_purchase();
        if (!$parent_product || (!$per_purchase && !$parent_product->is_type('variable'))) {
            return [];
        }

        $mode      = $this->limit_service->mode();
        $cache_key = $this->get_purchase_cache_key($user_id, $parent_product_id, $mode . '_' . $this->limit_service->effective_unit());
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $user    = get_userdata($user_id);
        $email   = $user ? (string) $user->user_email : '';
        $reviews = $this->limit_service->get_reviewer_reviews($parent_product_id, $user_id, $email);

        $review_of   = [];
        $any_tie_of  = [];
        $untied      = [];
        $reviewed_at = [];
        foreach ($reviews as $review) {
            $meta    = ReviewMeta::for_review((int) $review->comment_ID);
            $item_id = (int) $meta->get(ReviewMeta::PURCHASE_ORDER_ITEM_ID, 0);
            if ($item_id > 0 && !$meta->get(ReviewMeta::PURCHASE_INFERRED) && !isset($review_of[$item_id])) {
                $review_of[$item_id] = $review;
            }
            if ($item_id > 0) {
                $any_tie_of[$item_id] = $any_tie_of[$item_id] ?? $review;
            } else {
                $untied[] = $review;
            }
            $variation_id = (int) $meta->get(ReviewMeta::PURCHASE_VARIATION_ID, 0);
            if ($variation_id > 0 && !isset($reviewed_at[$variation_id])) {
                $reviewed_at[$variation_id] = (string) $review->comment_date_gmt;
            }
        }

        $entries = [];
        if ($mode === ReviewLimitService::MODE_CUSTOMER) {
            $left = array_column($this->limit_service->unreviewed_units($parent_product_id, $user_id, $email, ReviewLimitService::UNIT_VARIATION), 'variation_id');
            $tied = [];
            foreach ($this->limit_service->get_purchase_units($parent_product_id, $user_id, $email, ReviewLimitService::UNIT_ITEM) as $line) {
                $variation_id        = (int) $line['variation_id'];
                $tied[$variation_id] = $tied[$variation_id] ?? ($any_tie_of[$line['item_ids'][0]] ?? null);
                $entries[$variation_id] = [
                    'order_id' => $line['order_id'],
                    'item_id'  => $line['item_ids'][0],
                    'review'   => in_array($variation_id, $left, true) ? null : ($tied[$variation_id] ?? (end($untied) ?: (end($reviews) ?: null))),
                ];
            }
            $entries = array_values($entries);
        } elseif ($mode === ReviewLimitService::MODE_NONE) {
            foreach ($this->limit_service->get_purchase_units($parent_product_id, $user_id, $email, ReviewLimitService::UNIT_ITEM) as $line) {
                if (!isset($review_of[$line['item_ids'][0]])) {
                    $entries[] = ['order_id' => $line['order_id'], 'item_id' => $line['item_ids'][0], 'review' => null];
                }
            }
        } else {
            foreach ($this->limit_service->unreviewed_units($parent_product_id, $user_id, $email) as $purchase) {
                $entries[] = ['order_id' => $purchase['order_id'], 'item_id' => $purchase['item_ids'][0], 'item_ids' => $purchase['item_ids'], 'review' => null];
            }
        }

        $limit = (int) apply_filters('yayrev_purchase_dropdown_order_limit', 20, $parent_product_id, $user_id);
        if ($limit > 0) {
            $entries = array_slice(array_reverse($entries), 0, $limit);
        }

        $statuses = $this->get_eligible_order_statuses($parent_product_id, $user_id);
        $options = [];
        $parent_name = $parent_product->get_name();

        foreach ($entries as $entry) {
            $order = \wc_get_order($entry['order_id']);
            if (!$order instanceof \WC_Order || !in_array($order->get_status(), $statuses, true)
                || !in_array((int) $order->get_customer_id(), [$user_id, 0], true)) {
                continue;
            }

            $item_id = (int) $entry['item_id'];
            $item    = $order->get_item($item_id);
            if (!$item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $variation_id = (int) $item->get_variation_id();
            if ($variation_id <= 0 && !$per_purchase) {
                continue;
            }

            $item_ids   = $entry['item_ids'] ?? [$item_id];
            $attributes = $this->label_builder->get_purchase_attributes($item);
            if (count($item_ids) > 1) {
                $attribute_sets = [];
                foreach ($item_ids as $line_id) {
                    $line = $order->get_item($line_id);
                    if ($line instanceof \WC_Order_Item_Product) {
                        $attribute_sets[] = $this->label_builder->get_purchase_attributes($line);
                    }
                }
                $label        = $this->label_builder->build_order_label((int) $order->get_id(), $attribute_sets, $order->get_date_created());
                $variation_id = 0;
                $attributes   = [];
            } else {
                $label = $this->label_builder->build_purchase_label($item, $attributes, $order->get_date_created());
            }

            $review      = $entry['review'];
            $reviewed_on = $review ? (string) $review->comment_date_gmt : ($mode === ReviewLimitService::MODE_NONE ? ($reviewed_at[$variation_id] ?? '') : '');
            if ($reviewed_on !== '') {
                /* translators: %s: date of the customer's earlier review of this option */
                $label['label'] .= ' · ' . sprintf(__('Reviewed %s', 'yay-customer-reviews-woocommerce'), \yayrev_format_date($reviewed_on, 'absolute'));
            }

            $options[] = [
                'order_id' => (int) $order->get_id(),
                'order_item_id' => $item_id,
                'item_ids' => $item_ids,
                'parent_product_id' => $parent_product_id,
                'variation_id' => $variation_id,
                'attributes' => is_array($attributes) ? $attributes : [],
                'label' => $label['label'],
                'attributes_label' => $label['attributes_label'],
                'product_name' => $parent_name ?: $item->get_name(),
                'image_url' => $this->query_service->get_purchase_image_url($variation_id, $parent_product_id),
                'reviewed' => $review !== null,
                'review_id' => $review ? (int) $review->comment_ID : 0,
            ];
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
            $this->delete_purchase_cache($user_id, (int) $product_id);
        }
    }

    /**
     * Check if purchase dropdown is required for a product/user combination
     */
    public function is_purchase_dropdown_required(array $options, int $product_id, int $user_id): bool {
        $required = (bool) apply_filters('yayrev_purchase_dropdown_required', $this->limit_service->is_per_purchase(), $product_id, $user_id);
        return $required && !empty($options);
    }

    /**
     * Label, placeholder and required message of the purchase dropdown under the active limit
     *
     * @return array{label: string, placeholder: string, required_message: string}
     */
    public function get_dropdown_texts(): array {
        if ($this->limit_service->is_per_purchase()) {
            return [
                'label'            => __('Which purchase are you reviewing?', 'yay-customer-reviews-woocommerce'),
                'placeholder'      => __('Choose a purchase', 'yay-customer-reviews-woocommerce'),
                'required_message' => __('Please choose the purchase you\'re reviewing.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        return [
            'label'            => __('Which option did you buy?', 'yay-customer-reviews-woocommerce'),
            'placeholder'      => __('Choose an option', 'yay-customer-reviews-woocommerce'),
            'required_message' => __('Please select the purchased variation for this review.', 'yay-customer-reviews-woocommerce'),
        ];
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
        $this->delete_purchase_cache($user_id, $parent_product_id);

        return true;
    }

    /**
     * Tie a review to the reviewer's purchase it is for: the order item from the link,
     * else the linked order, else the oldest purchase without a review. A purchase
     * that isn't the reviewer's own, or is already reviewed, is never picked. With no
     * limit and no option given, only the order is saved, so no option is used up.
     */
    public function tie_review_to_purchase(int $comment_id, int $product_id, int $user_id, string $email, int $link_order_id = 0, int $link_item_id = 0): bool {
        $units = $this->limit_service->unreviewed_units($product_id, $user_id, $email, null, $comment_id, $this->limit_service->untied_reviews_cover_purchases());
        if (empty($units)) {
            return false;
        }

        $order_item_id = 0;
        foreach ($units as $purchase) {
            if ($link_item_id > 0 && in_array($link_item_id, $purchase['item_ids'], true)) {
                $order_item_id = $link_item_id;
                break;
            }
        }
        $known_item = $order_item_id > 0;
        $from_link  = $known_item;
        $order_only = !$known_item && $this->limit_service->mode() === ReviewLimitService::MODE_NONE;
        if ($order_item_id <= 0 && $link_order_id > 0) {
            $link_order = \wc_get_order($link_order_id);
            $link_items = $link_order instanceof \WC_Order ? array_keys($link_order->get_items('line_item')) : [];
            foreach ($units as $purchase) {
                $in_link = array_values(array_intersect($purchase['item_ids'], $link_items));
                if ($in_link) {
                    $order_item_id = $in_link[0];
                    $known_item    = count($in_link) === 1;
                    $from_link     = true;
                    break;
                }
            }
        }
        if ($order_item_id <= 0) {
            $order_item_id = $units[0]['item_ids'][0];
        }

        $item  = \WC_Order_Factory::get_order_item($order_item_id);
        $order = $item instanceof \WC_Order_Item_Product ? $item->get_order() : null;
        if (!$order instanceof \WC_Order) {
            return false;
        }

        $attributes = $known_item ? $this->label_builder->get_purchase_attributes($item) : [];
        $meta = ReviewMeta::for_review($comment_id);
        $meta->set_purchase_meta([
            'order_id' => (int) $order->get_id(),
            'order_item_id' => $order_only ? 0 : $order_item_id,
            'variation_id' => $known_item ? (int) $item->get_variation_id() : 0,
            'attributes' => $attributes,
            'attributes_label' => $known_item ? $this->label_builder->build_purchase_label($item, $attributes, $order->get_date_created())['attributes_label'] : '',
        ]);
        if (!$from_link) {
            $meta->set(ReviewMeta::PURCHASE_INFERRED, 1);
        }

        if ($user_id > 0) {
            $this->delete_purchase_cache($user_id, $product_id);
        }

        return true;
    }

    /**
     * Order statuses whose items can be picked in the dropdown and pass submit
     * validation. One list for both, so a listed purchase is always accepted.
     * The yayrev_purchase_dropdown_order_statuses filter can only narrow it: the
     * dropdown lists purchases yayrev_review_limit_order_statuses counts.
     */
    private function get_eligible_order_statuses(int $parent_product_id, int $user_id): array {
        return (array) apply_filters('yayrev_purchase_dropdown_order_statuses', $this->limit_service->eligible_statuses($parent_product_id, $user_id), $parent_product_id, $user_id);
    }

    private function get_purchase_cache_key(int $user_id, int $parent_product_id, string $limit_mode): string {
        return sprintf('yayrev_purchase_options_%d_%d_%s', $user_id, $parent_product_id, $limit_mode);
    }

    /**
     * Delete the cached dropdown for every review limit, so switching the limit never shows a stale list.
     */
    private function delete_purchase_cache(int $user_id, int $parent_product_id): void {
        foreach ([ReviewLimitService::MODE_NONE, ReviewLimitService::MODE_CUSTOMER, ReviewLimitService::MODE_PURCHASE] as $limit_mode) {
            foreach ([ReviewLimitService::UNIT_ORDER, ReviewLimitService::UNIT_ITEM, ReviewLimitService::UNIT_VARIATION] as $unit) {
                delete_transient($this->get_purchase_cache_key($user_id, $parent_product_id, $limit_mode . '_' . $unit));
            }
        }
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
        if ($variation_id <= 0 && !$this->limit_service->is_per_purchase()) {
            return new WP_Error('purchase_not_variation', __('Please select a purchased variation.', 'yay-customer-reviews-woocommerce'));
        }

        if ((int) $item->get_product_id() !== $parent_product_id) {
            return new WP_Error('purchase_wrong_product', __('Selected purchase does not match this product.', 'yay-customer-reviews-woocommerce'));
        }

        $order = \wc_get_order($item->get_order_id());
        if (!$order instanceof \WC_Order) {
            return new WP_Error('purchase_invalid_order', __('Selected purchase is invalid.', 'yay-customer-reviews-woocommerce'));
        }

        $user = get_userdata($user_id);
        if ((int) $order->get_customer_id() !== $user_id
            && ((int) $order->get_customer_id() !== 0 || !$user || strcasecmp($order->get_billing_email(), (string) $user->user_email) !== 0)) {
            return new WP_Error('purchase_invalid_owner', __('Selected purchase does not belong to your account.', 'yay-customer-reviews-woocommerce'));
        }

        $statuses = $this->get_eligible_order_statuses($parent_product_id, $user_id);
        if (!in_array($order->get_status(), $statuses, true)) {
            return new WP_Error('purchase_invalid_status', __('Selected purchase is not in a valid order status.', 'yay-customer-reviews-woocommerce'));
        }

        if ($this->query_service->is_item_fully_refunded($order, $order_item_id, $item)) {
            return new WP_Error('purchase_refunded', __('Selected purchase has been refunded.', 'yay-customer-reviews-woocommerce'));
        }

        $allow_duplicate = (bool) apply_filters('yayrev_purchase_dropdown_allow_duplicate', false, $parent_product_id, $user_id, $order_item_id);
        if (!$allow_duplicate) {
            $reviewed_item_ids = $this->query_service->get_reviewed_purchase_order_item_ids($user_id, $parent_product_id);
            if (in_array((int) $order_item_id, $reviewed_item_ids, true)) {
                return new WP_Error('purchase_already_reviewed', __('This purchased item has already been reviewed.', 'yay-customer-reviews-woocommerce'));
            }
        }

        $order_lines = 0;
        if ($this->limit_service->is_per_purchase() && $this->limit_service->purchase_unit() === ReviewLimitService::UNIT_ORDER) {
            foreach ($order->get_items('line_item') as $line) {
                if ($line instanceof \WC_Order_Item_Product && (int) $line->get_product_id() === $parent_product_id) {
                    $order_lines++;
                }
            }
        }

        if ($order_lines > 1) {
            $variation_id = 0;
            $attributes   = [];
            $label        = '';
        } else {
            $attributes = $this->label_builder->get_purchase_attributes($item);
            $label = $this->label_builder->build_purchase_label($item, $attributes, $order->get_date_created())['attributes_label'];
        }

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
