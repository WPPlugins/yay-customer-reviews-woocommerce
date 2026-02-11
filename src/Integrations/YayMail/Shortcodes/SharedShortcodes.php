<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayMail\Utils\TemplateHelpers;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;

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
     * Check if in sample/preview mode
     */
    private function is_sample(array $args): bool {
        $render_data = $args['render_data'] ?? [];
        return !empty($render_data['is_sample'])
            || !empty($args['is_placeholder'])
            || !empty($render_data['is_customized_preview']);
    }

    /**
     * Get render data value with fallback
     */
    private function get_data(array $args, string $key, $default = '') {
        $render_data = $args['render_data'] ?? [];
        return $render_data[$key] ?? $default;
    }

    /**
     * Customer name shortcode
     */
    public function customer_name(array $args) {
        if ($this->is_sample($args)) {
            return __('John', 'yay-customer-reviews-woocommerce');
        }
        return $this->get_data($args, 'customer_name', __('Customer', 'yay-customer-reviews-woocommerce'));
    }

    /**
     * Order ID shortcode
     */
    public function order_id(array $args) {
        if ($this->is_sample($args)) {
            return '12345';
        }
        return $this->get_data($args, 'order_id', '');
    }

    /**
     * Store name shortcode
     */
    public function store_name(array $args) {
        return get_bloginfo('name') ?: __('Your Store', 'yay-customer-reviews-woocommerce');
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
        if ($this->is_sample($args)) {
            return home_url('/?yayrev_unsubscribe=sample');
        }
        return $this->get_data($args, 'unsubscribe_url', '#');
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
