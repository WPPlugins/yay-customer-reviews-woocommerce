<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayMail\Utils\TemplateHelpers;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;
use YayRev\Integrations\YayMail\RenderDataResolver;

defined('ABSPATH') || exit;

/**
 * Shared shortcodes for all YayReviews emails
 *
 * These shortcodes are available in both Review Request and Reward emails.
 */
class SharedShortcodes extends BaseShortcode {
    use SingletonTrait;

    protected function __construct() {
        // Get all registered YayReviews email IDs from Bootstrap
        $this->available_email_ids = Bootstrap::get_all_registered_email_ids();

        // Only proceed if we have email IDs
        if (!empty($this->available_email_ids)) {
            parent::__construct();
        }
    }

    /**
     * Define shared shortcodes
     */
    public function get_shortcodes() {
        $group = 'yayreviews';

        return [
            [
                'name'        => 'yaymail_yayrev_customer_name',
                'description' => __('Customer first name', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'customer_name'],
            ],
            [
                'name'        => 'yaymail_yayrev_order_id',
                'description' => __('Order ID/number', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'order_id'],
            ],
            [
                'name'        => 'yaymail_yayrev_store_name',
                'description' => __('Store name', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'store_name'],
            ],
            [
                'name'        => 'yaymail_yayrev_shop_url',
                'description' => __('Shop page URL', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'shop_url'],
            ],
            [
                'name'        => 'yaymail_yayrev_unsubscribe_url',
                'description' => __('Unsubscribe URL (raw)', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'unsubscribe_url'],
            ],
            [
                'name'        => 'yaymail_yayrev_unsubscribe_link',
                'description' => __('Unsubscribe link with text', 'yay-customer-reviews-woocommerce'),
                'attributes'  => [
                    'text' => __('Unsubscribe', 'yay-customer-reviews-woocommerce'),
                ],
                'group'       => $group,
                'callback'    => [$this, 'unsubscribe_link'],
            ],
        ];
    }

    /**
     * Resolve render_data for the current email (order-aware, sample fallback).
     */
    private function resolved(array $args): array {
        $email_id = '';
        $template = $args['template'] ?? null;
        if ($template && method_exists($template, 'get_name')) {
            $email_id = (string) $template->get_name();
        }
        return RenderDataResolver::resolve($email_id, $args['render_data'] ?? []);
    }

    /**
     * Customer name shortcode
     */
    public function customer_name(array $args) {
        $name = $this->resolved($args)['customer_name'] ?? '';
        return $name !== '' ? $name : __('Customer', 'yay-customer-reviews-woocommerce');
    }

    /**
     * Order ID shortcode
     */
    public function order_id(array $args) {
        return $this->resolved($args)['order_id'] ?? '';
    }

    /**
     * Store name shortcode
     */
    public function store_name(array $args) {
        return $this->resolved($args)['store_name'] ?? get_bloginfo('name');
    }

    /**
     * Shop URL shortcode
     */
    public function shop_url(array $args) {
        return function_exists('wc_get_page_permalink')
            ? wc_get_page_permalink('shop')
            : home_url('/shop');
    }

    /**
     * Unsubscribe URL shortcode
     */
    public function unsubscribe_url(array $args) {
        $url = $this->resolved($args)['unsubscribe_url'] ?? '';
        return $url !== '' ? $url : '#';
    }

    /**
     * Unsubscribe link with text shortcode
     */
    public function unsubscribe_link(array $args, array $shortcode_atts = []) {
        $template = $args['template'] ?? null;
        $is_placeholder = $args['is_placeholder'] ?? false;

        $text = $shortcode_atts['text'] ?? TemplateHelpers::get_content_as_placeholder(
            'text',
            __('Unsubscribe', 'yay-customer-reviews-woocommerce'),
            $is_placeholder
        );

        $text_link_color = $template
            ? $template->get_text_link_color()
            : YAYMAIL_COLOR_WC_DEFAULT;

        return sprintf(
            '<a href="%s" style="color:%s;font-size:12px;">%s</a>',
            esc_url($this->unsubscribe_url($args)),
            esc_attr($text_link_color),
            esc_html($text)
        );
    }
}
