<?php
namespace YayRev\Services;

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * PurchaseLabelBuilder - Build display labels for purchase variation dropdowns
 */
class PurchaseLabelBuilder {

    /**
     * Extract variation attributes from an order item.
     *
     * Only the purchased variation's own attributes: the label is shown on the
     * public review, and other plugins store shopper input (emails, passwords,
     * account IDs) as visible order item meta too.
     */
    public function get_purchase_attributes(\WC_Order_Item_Product $item): array {
        $allowed = $this->get_variation_attribute_keys($item);
        if (empty($allowed)) {
            return [];
        }

        $normalized = [];
        foreach ($item->get_meta_data() as $meta) {
            $key = preg_replace('/^attribute_/', '', (string) ($meta->key ?? ''));
            if ($key === '' || !isset($allowed[$key])) {
                continue;
            }

            $value = $meta->value ?? '';
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            if (!is_scalar($value) || $value === '') {
                continue;
            }

            $normalized[$key] = (string) $value;
        }

        return $normalized;
    }

    /**
     * Rebuild a review's stored purchase attributes and label from its order
     * item. Reviews saved before 1.4.4 may hold every visible item meta field;
     * when the item is gone the stored values are removed, since they can't be
     * checked.
     */
    public function refresh_review_purchase_meta(int $comment_id): void {
        $item_id = (int) get_comment_meta($comment_id, ReviewMeta::PURCHASE_ORDER_ITEM_ID, true);
        $item    = $item_id > 0 ? \WC_Order_Factory::get_order_item($item_id) : null;

        if (!$item instanceof \WC_Order_Item_Product) {
            delete_comment_meta($comment_id, ReviewMeta::PURCHASE_ATTRIBUTES);
            delete_comment_meta($comment_id, ReviewMeta::PURCHASE_ATTRIBUTES_LABEL);
            return;
        }

        $attributes = $this->get_purchase_attributes($item);
        $order      = $item->get_order();
        $label      = $this->build_purchase_label($item, $attributes, $order ? $order->get_date_created() : null);

        update_comment_meta($comment_id, ReviewMeta::PURCHASE_ATTRIBUTES, $attributes);
        update_comment_meta($comment_id, ReviewMeta::PURCHASE_ATTRIBUTES_LABEL, sanitize_text_field($label['attributes_label']));
    }

    /**
     * Attribute names (without the attribute_ prefix) that vary the item's
     * product: the variation's own, plus the parent's variation attributes in
     * case the variation was deleted. Keyed for isset().
     *
     * @return array<string, true>
     */
    private function get_variation_attribute_keys(\WC_Order_Item_Product $item): array {
        $keys = [];

        $variation = $item->get_variation_id() ? wc_get_product($item->get_variation_id()) : null;
        if ($variation instanceof \WC_Product_Variation) {
            foreach (array_keys($variation->get_variation_attributes(false)) as $name) {
                $keys[(string) $name] = true;
            }
        }

        $parent = $item->get_product_id() ? wc_get_product($item->get_product_id()) : null;
        if ($parent) {
            foreach ($parent->get_attributes() as $name => $attribute) {
                if ($attribute instanceof \WC_Product_Attribute && $attribute->get_variation()) {
                    $keys[(string) $name] = true;
                }
            }
        }

        return $keys;
    }

    /**
     * Build a label for dropdown option
     */
    public function build_purchase_label(\WC_Order_Item_Product $item, array $attributes, $order_date): array {
        return $this->build_order_label((int) $item->get_order_id(), [$attributes], $order_date);
    }

    /**
     * Build a label for an order's dropdown option, listing each line's attributes
     *
     * @param array[] $attribute_sets Attributes of each line, as get_purchase_attributes() returns them.
     */
    public function build_order_label(int $order_id, array $attribute_sets, $order_date): array {
        $order_label = $order_id > 0
            ? sprintf(__('Order #%s', 'yay-customer-reviews-woocommerce'), $order_id)
            : __('Order', 'yay-customer-reviews-woocommerce');

        $attributes_label = implode(', ', array_unique(array_filter(array_map([$this, 'format_purchase_attributes'], $attribute_sets))));
        $attributes_text = $attributes_label !== ''
            ? ' - ' . sprintf(__('attributes ( %s )', 'yay-customer-reviews-woocommerce'), $attributes_label)
            : '';
        $label = $order_label . $attributes_text;

        $date_label = $this->format_purchase_order_date($order_date);
        if (!empty($date_label)) {
            $label .= ' ' . $date_label;
        }

        return [
            'label' => $label,
            'attributes_label' => $attributes_label,
        ];
    }

    /**
     * Format attributes for label display
     */
    private function format_purchase_attributes(array $attributes): string {
        $label_attributes = [];
        foreach ($attributes as $taxonomy => $value) {
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            if (!is_scalar($value) || $value === '') {
                continue;
            }

            $taxonomy = preg_replace('/^attribute_/', '', (string) $taxonomy);
            $label = wc_attribute_label($taxonomy);
            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', (string) $value, $taxonomy);
                if ($term && !is_wp_error($term)) {
                    $value = $term->name;
                }
            }

            $label_attributes[] = sprintf('%s %s', $label, (string) $value);
        }

        return implode(' // ', $label_attributes);
    }

    /**
     * Format order date for label display
     */
    private function format_purchase_order_date($order_date): string {
        if ($order_date instanceof \WC_DateTime) {
            return wc_format_datetime($order_date);
        }

        if (is_int($order_date) && $order_date > 0) {
            return date_i18n(wc_date_format(), $order_date);
        }

        return '';
    }
}
