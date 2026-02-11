<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayMail\Utils\TemplateHelpers;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Shortcodes specific to Review Request emails
 *
 * These shortcodes provide product and review-related data.
 */
class ReviewRequestShortcodes extends BaseShortcode {
    use SingletonTrait;

    protected function __construct() {
        // Get only review request email IDs
        $this->available_email_ids = Bootstrap::get_review_request_email_ids();

        if (!empty($this->available_email_ids)) {
            parent::__construct();
        }
    }

    /**
     * Define review request specific shortcodes
     */
    public function get_shortcodes() {
        $group = 'yayreviews_review';

        return [
            [
                'name'        => 'yaymail_yayrev_product_name',
                'description' => __('Product name(s) from order', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'product_name'],
            ],
            [
                'name'        => 'yaymail_yayrev_product_count',
                'description' => __('Number of products to review', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'product_count'],
            ],
            [
                'name'        => 'yaymail_yayrev_review_url',
                'description' => __('Review page URL', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'review_url'],
            ],
            [
                'name'        => 'yaymail_yayrev_review_link',
                'description' => __('Review link with custom text', 'yay-customer-reviews-woocommerce'),
                'attributes'  => [
                    'text' => __('Write a Review', 'yay-customer-reviews-woocommerce'),
                ],
                'group'       => $group,
                'callback'    => [$this, 'review_link'],
            ],
            [
                'name'        => 'yaymail_yayrev_product_list',
                'description' => __('Simple product list (names)', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'product_list'],
            ],
            [
                'name'        => 'yaymail_yayrev_product_cards',
                'description' => __('Product cards with images', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'product_cards'],
            ],
            [
                'name'        => 'yaymail_yayrev_star_rating',
                'description' => __('Star rating icons', 'yay-customer-reviews-woocommerce'),
                'attributes'  => ['count' => '5'],
                'group'       => $group,
                'callback'    => [$this, 'star_rating'],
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
     * Get render data value
     */
    private function get_data(array $args, string $key, $default = '') {
        $render_data = $args['render_data'] ?? [];
        return $render_data[$key] ?? $default;
    }

    /**
     * Product name(s) shortcode
     */
    public function product_name(array $args) {
        if ($this->is_sample($args)) {
            return __('Sample Product, Another Product', 'yay-customer-reviews-woocommerce');
        }
        return $this->get_data($args, 'product_name', '');
    }

    /**
     * Product count shortcode
     */
    public function product_count(array $args) {
        if ($this->is_sample($args)) {
            return '2';
        }
        $products = $this->get_data($args, 'products', []);
        return (string) count($products);
    }

    /**
     * Review URL shortcode
     */
    public function review_url(array $args) {
        if ($this->is_sample($args)) {
            return home_url('/product/sample-product/#reviews');
        }
        return $this->get_data($args, 'review_url', home_url());
    }

    /**
     * Review link with text shortcode
     */
    public function review_link(array $args, array $shortcode_atts = []) {
        $template = $args['template'] ?? null;
        $is_placeholder = $args['is_placeholder'] ?? false;

        $text = $shortcode_atts['text'] ?? TemplateHelpers::get_content_as_placeholder(
            'text',
            __('Write a Review', 'yay-customer-reviews-woocommerce'),
            $is_placeholder
        );

        $text_link_color = $template
            ? $template->get_text_link_color()
            : YAYMAIL_COLOR_WC_DEFAULT;

        return sprintf(
            '<a href="%s" style="color:%s;">%s</a>',
            esc_url($this->review_url($args)),
            esc_attr($text_link_color),
            esc_html($text)
        );
    }

    /**
     * Simple product list shortcode
     */
    public function product_list(array $args) {
        if ($this->is_sample($args)) {
            return '<ul style="margin:0;padding:0 0 0 20px;"><li>' .
                __('Sample Product', 'yay-customer-reviews-woocommerce') . '</li><li>' .
                __('Another Product', 'yay-customer-reviews-woocommerce') . '</li></ul>';
        }

        $products = $this->get_data($args, 'products', []);
        if (empty($products)) {
            return '';
        }

        $html = '<ul style="margin:0;padding:0 0 0 20px;">';
        foreach ($products as $product) {
            if ($product instanceof \WC_Product) {
                $html .= '<li>' . esc_html($product->get_name()) . '</li>';
            }
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Product cards with images shortcode
     */
    public function product_cards(array $args) {
        $is_sample = $this->is_sample($args);
        $template = $args['template'] ?? null;
        $review_url = $this->review_url($args);

        if ($is_sample) {
            return $this->get_sample_product_cards($template);
        }

        $products = $this->get_data($args, 'products', []);
        if (empty($products)) {
            return '';
        }

        $html = '';
        foreach ($products as $product) {
            if ($product instanceof \WC_Product) {
                $html .= $this->render_product_card($product, $review_url, $template);
            }
        }

        return $html;
    }

    /**
     * Render single product card
     */
    private function render_product_card(\WC_Product $product, string $review_url, $template): string {
        $image_url = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail')
            ?: wc_placeholder_img_src('thumbnail');

        $link_color = $template
            ? $template->get_text_link_color()
            : YAYMAIL_COLOR_WC_DEFAULT;

        return sprintf(
            '<table border="0" cellpadding="0" cellspacing="0" width="100%%" style="margin:15px 0;border:1px solid #e5e5e5;border-radius:8px;overflow:hidden;">
                <tr>
                    <td width="80" style="padding:15px;">
                        <img src="%s" alt="%s" width="60" height="60" style="border-radius:4px;object-fit:cover;" />
                    </td>
                    <td style="padding:15px 15px 15px 0;">
                        <p style="margin:0 0 8px;font-weight:600;color:#333;">%s</p>
                        <a href="%s" style="color:%s;text-decoration:none;font-size:14px;">%s &rarr;</a>
                    </td>
                </tr>
            </table>',
            esc_url($image_url),
            esc_attr($product->get_name()),
            esc_html($product->get_name()),
            esc_url($review_url),
            esc_attr($link_color),
            esc_html__('Write a review', 'yay-customer-reviews-woocommerce')
        );
    }

    /**
     * Get sample product cards for preview
     */
    private function get_sample_product_cards($template): string {
        $link_color = $template
            ? $template->get_text_link_color()
            : YAYMAIL_COLOR_WC_DEFAULT;

        $sample_image = wc_placeholder_img_src('thumbnail');
        $sample_products = [
            __('Sample Product', 'yay-customer-reviews-woocommerce'),
            __('Another Product', 'yay-customer-reviews-woocommerce'),
        ];

        $html = '';
        foreach ($sample_products as $name) {
            $html .= sprintf(
                '<table border="0" cellpadding="0" cellspacing="0" width="100%%" style="margin:15px 0;border:1px solid #e5e5e5;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td width="80" style="padding:15px;">
                            <img src="%s" alt="%s" width="60" height="60" style="border-radius:4px;object-fit:cover;" />
                        </td>
                        <td style="padding:15px 15px 15px 0;">
                            <p style="margin:0 0 8px;font-weight:600;color:#333;">%s</p>
                            <a href="#" style="color:%s;text-decoration:none;font-size:14px;">%s &rarr;</a>
                        </td>
                    </tr>
                </table>',
                esc_url($sample_image),
                esc_attr($name),
                esc_html($name),
                esc_attr($link_color),
                esc_html__('Write a review', 'yay-customer-reviews-woocommerce')
            );
        }

        return $html;
    }

    /**
     * Star rating shortcode
     */
    public function star_rating(array $args, array $shortcode_atts = []) {
        $count = (int) ($shortcode_atts['count'] ?? 5);
        $count = max(1, min(5, $count));

        $stars = '';
        for ($i = 0; $i < $count; $i++) {
            $stars .= '<span style="color:#f59e0b;font-size:24px;">&#9733;</span>';
        }

        return '<span style="display:inline-block;">' . $stars . '</span>';
    }
}
