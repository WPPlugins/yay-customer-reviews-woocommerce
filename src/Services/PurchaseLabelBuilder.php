<?php
namespace YayRev\Services;

defined('ABSPATH') || exit;

/**
 * PurchaseLabelBuilder - Build display labels for purchase variation dropdowns
 */
class PurchaseLabelBuilder {

    /**
     * Extract variation attributes from an order item
     */
    public function get_purchase_attributes(\WC_Order_Item_Product $item): array {
        $normalized = [];
        foreach ($item->get_meta_data() as $meta) {
            $key = (string) ($meta->key ?? '');
            if ($key === '' || str_starts_with($key, '_')) {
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
     * Build a label for dropdown option
     */
    public function build_purchase_label(\WC_Order_Item_Product $item, array $attributes, $order_date): array {
        $order_id = (int) $item->get_order_id();
        $order_label = $order_id > 0
            ? sprintf(__('Order #%s', 'yay-customer-reviews-woocommerce'), $order_id)
            : __('Order', 'yay-customer-reviews-woocommerce');

        $attributes_label = $this->format_purchase_attributes($attributes);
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
