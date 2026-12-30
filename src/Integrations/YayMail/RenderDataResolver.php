<?php
namespace YayRev\Integrations\YayMail;

use YayRev\Services\EmailService;

defined('ABSPATH') || exit;

/**
 * RenderDataResolver
 *
 * Single source of truth for YayMail render_data, shared by the live send path
 * (YayMailBridge) and the YayMail editor preview (shortcodes + elements).
 *
 * Decides sample-vs-real from whether a real order / real send data is present,
 * NOT from YayMail's is_customized_preview flag (which YayMail sets on every
 * preview, including real-order previews). For each key: an explicit value in
 * $context wins, otherwise it is derived from the order, otherwise a sample
 * value is used.
 *
 * @package YayRev\Integrations\YayMail
 */
class RenderDataResolver {

    /** @var array Memo cache of products derived from an order, keyed by order id */
    private static array $product_cache = [];

    /**
     * Build the full render_data array for an email.
     *
     * @param string $email_id YayMail email ID (yayrev_review_request_* / yayrev_reward_*)
     * @param array  $context  Send data, or YayMail preview render_data, or []
     * @return array
     */
    public static function resolve(string $email_id, array $context): array {
        $order = isset($context['order']) && $context['order'] instanceof \WC_Order
            ? $context['order']
            : null;

        // Sample only when there is neither a real order nor real send data.
        // The send path always passes customer_name, so its render_data stays
        // non-sample even for reward emails (which carry no order).
        $is_sample = ($order === null) && empty($context['customer_name']);

        $render_data = [
            'is_sample'       => $is_sample,
            'email_id'        => $email_id,
            'customer_name'   => $context['customer_name']
                ?? ($order ? $order->get_billing_first_name() : ($is_sample ? __('John', 'yay-customer-reviews-woocommerce') : '')),
            'order_id'        => $context['order_id']
                ?? ($order ? $order->get_order_number() : ($is_sample ? '12345' : '')),
            'order'           => $order,
            'store_name'      => get_bloginfo('name') ?: __('Your Store', 'yay-customer-reviews-woocommerce'),
            'unsubscribe_url' => $context['unsubscribe_url']
                ?? ($is_sample ? home_url('/?yayrev_unsubscribe=sample') : ''),
        ];

        if (strpos($email_id, 'yayrev_review_request_') === 0) {
            $render_data = array_merge($render_data, self::review_request_data($email_id, $context, $order));
        }

        if (strpos($email_id, 'yayrev_reward_') === 0) {
            $render_data = array_merge($render_data, self::reward_data($email_id, $context, $order));
        }

        return apply_filters('yayrev_yaymail_render_data', $render_data, $email_id, $context);
    }

    /**
     * Review-request specific keys.
     */
    private static function review_request_data(string $email_id, array $context, ?\WC_Order $order): array {
        $products = self::resolve_products($context, $order);
        $first    = $products[0] ?? null;

        $review_url = $context['review_url'] ?? null;
        if ($review_url === null) {
            if ($first instanceof \WC_Product) {
                $service    = self::email_service();
                // Only a real send gets a signed link; a preview or test send must not review as the order's customer.
                $review_url = $service ? $service->get_review_url($first, !empty($context['rating_links']) ? $order : null) : $first->get_permalink() . '#reviews';
            } else {
                $review_url = home_url('/product/sample-product/#reviews');
            }
        }

        return [
            'products'     => $products,
            'review_url'   => $review_url,
            'product_name' => $context['product_name'] ?? self::product_names($products),
            'rule_id'      => $context['rule_id'] ?? substr($email_id, strlen('yayrev_review_request_')),
            'rating_links' => !empty($context['rating_links']) && $order instanceof \WC_Order,
        ];
    }

    /**
     * Reward specific keys. reward_code / expiry have no per-order source in a
     * preview (the coupon claim is created at review time), so they fall back to
     * placeholders; amount / type are pulled from the saved reward config.
     */
    private static function reward_data(string $email_id, array $context, ?\WC_Order $order): array {
        $reward_id = $context['reward_id'] ?? substr($email_id, strlen('yayrev_reward_'));
        $coupon    = self::reward_coupon_config($reward_id);

        $type = $context['reward_type'] ?? ($coupon['type'] ?? 'percent');

        if (isset($context['reward_amount'])) {
            $amount = $context['reward_amount'];
        } elseif (!empty($coupon)) {
            $amount = ($coupon['type'] ?? 'percent') === 'percent'
                ? ($coupon['amount'] ?? 10) . '%'
                : wc_price($coupon['amount'] ?? 10);
        } else {
            $amount = '10%';
        }

        $expiry = $context['reward_expiry'] ?? null;
        if ($expiry === null) {
            $days   = (int) ($coupon['expires_days'] ?? 30);
            $expiry = date_i18n(get_option('date_format'), strtotime("+{$days} days"));
        }

        $reviewed = $context['reviewed_product_name'] ?? self::first_product_name($order);

        return [
            'reward_amount'         => $amount,
            'reward_type'           => $type,
            'reward_code'           => $context['reward_code'] ?? 'THANKYOU10',
            'reward_expiry'         => $expiry,
            'reviewed_product_name' => $reviewed,
            'reward_id'             => $reward_id,
        ];
    }

    /**
     * Resolve products: explicit list, else all order line items, else samples.
     *
     * @return array WC_Product objects, or sample stdClass objects ({name,image})
     */
    private static function resolve_products(array $context, ?\WC_Order $order): array {
        if (!empty($context['products'])) {
            return $context['products'];
        }

        if ($order) {
            $oid = $order->get_id();
            if (!isset(self::$product_cache[$oid])) {
                $products = [];
                foreach ($order->get_items() as $item) {
                    $product = $item->get_product();
                    if ($product instanceof \WC_Product) {
                        $products[] = $product;
                    }
                }
                self::$product_cache[$oid] = $products;
            }
            if (!empty(self::$product_cache[$oid])) {
                return self::$product_cache[$oid];
            }
        }

        $image = function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src('thumbnail') : '';
        return [
            (object) ['name' => __('Sample Product', 'yay-customer-reviews-woocommerce'), 'image' => $image],
            (object) ['name' => __('Another Product', 'yay-customer-reviews-woocommerce'), 'image' => $image],
        ];
    }

    /**
     * Comma-separated product names (handles WC_Product and sample objects).
     */
    private static function product_names(array $products): string {
        $names = [];
        foreach ($products as $product) {
            if ($product instanceof \WC_Product) {
                $names[] = $product->get_name();
            } elseif (is_object($product) && isset($product->name)) {
                $names[] = $product->name;
            }
        }

        if (empty($names)) {
            return __('Sample Product, Another Product', 'yay-customer-reviews-woocommerce');
        }

        return implode(', ', $names);
    }

    /**
     * First product name from an order, or a sample name.
     */
    private static function first_product_name(?\WC_Order $order): string {
        if ($order) {
            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                if ($product instanceof \WC_Product) {
                    return $product->get_name();
                }
            }
        }
        return __('Sample Product', 'yay-customer-reviews-woocommerce');
    }

    /**
     * Get a reward item's coupon config by reward ID.
     */
    private static function reward_coupon_config(string $reward_id): array {
        $settings = yayrev_get_service('settings');
        if (!$settings || !method_exists($settings, 'get_reward_items')) {
            return [];
        }
        foreach ($settings->get_reward_items() as $item) {
            if (($item['id'] ?? '') === $reward_id) {
                return $item['coupon'] ?? [];
            }
        }
        return [];
    }

    /**
     * Resolve the EmailService from the container (for review URL + token).
     */
    private static function email_service(): ?EmailService {
        $service = yayrev_get_service(EmailService::class);
        return $service instanceof EmailService ? $service : null;
    }
}
