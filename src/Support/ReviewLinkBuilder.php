<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * ReviewLinkBuilder - Resolve an admin-configured review destination URL.
 *
 * Automation rules (email + WhatsApp) can override where the "Write a Review"
 * link points. The admin enters a URL template with {placeholders}; this class
 * fills them in and validates the result. Shared so both channels build the
 * exact same link for the same rule.
 */
class ReviewLinkBuilder {
    /** Placeholders accepted in a review link template, in the order shown to admins. */
    public const PLACEHOLDERS = ['product_url', 'product_id', 'order_id', 'order_number', 'my_account_reviews_url'];

    /**
     * Build the destination URL from a template.
     *
     * @param string $template Admin-entered URL, may contain {placeholders}. Empty = not configured.
     * @param \WC_Product|null $product Product the review is for (first product of the order for emails)
     * @param \WC_Order|null $order Order that triggered the request
     * @return string Sanitized URL, or '' when the template is empty or resolves to nothing usable
     *                so callers fall back to their default link.
     */
    public static function build(string $template, ?\WC_Product $product = null, ?\WC_Order $order = null): string {
        $template = trim($template);
        if ($template === '') {
            return '';
        }

        $values = [
            'product_url' => $product ? $product->get_permalink() : '',
            'product_id' => $product ? (string) $product->get_id() : '',
            'order_id' => $order ? (string) $order->get_id() : '',
            'order_number' => $order ? (string) $order->get_order_number() : '',
            'my_account_reviews_url' => function_exists('wc_get_account_endpoint_url')
                ? wc_get_account_endpoint_url('reviews')
                : '',
        ];

        foreach ($values as $key => $value) {
            $template = str_replace('{' . $key . '}', $value, $template);
        }

        // Braces are not URL-safe, so esc_url_raw() runs only after placeholders are filled in.
        return esc_url_raw($template);
    }
}
