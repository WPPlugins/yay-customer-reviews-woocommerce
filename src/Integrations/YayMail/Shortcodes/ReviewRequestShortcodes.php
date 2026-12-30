<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayMail\Utils\TemplateHelpers;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;
use YayRev\Integrations\YayMail\RenderDataResolver;

defined('ABSPATH') || exit;

/**
 * Shortcodes specific to Review Request emails
 *
 * These shortcodes provide product and review-related data. All data is
 * resolved through RenderDataResolver, so previews reflect the selected order
 * (or coherent samples when none is selected).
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
     * Normalize a product (WC_Product or sample object) to name + image.
     */
    private function product_view($product): array {
        if ($product instanceof \WC_Product) {
            $image = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail')
                ?: wc_placeholder_img_src('thumbnail');
            return ['name' => $product->get_name(), 'image' => $image];
        }
        return [
            'name'  => is_object($product) ? ($product->name ?? '') : '',
            'image' => is_object($product) ? ($product->image ?? '') : '',
        ];
    }

    /**
     * Product name(s) shortcode
     */
    public function product_name(array $args) {
        return $this->resolved($args)['product_name'] ?? '';
    }

    /**
     * Product count shortcode
     */
    public function product_count(array $args) {
        return (string) count($this->resolved($args)['products'] ?? []);
    }

    /**
     * Review URL shortcode
     */
    public function review_url(array $args) {
        return $this->resolved($args)['review_url'] ?? home_url();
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
        $products = $this->resolved($args)['products'] ?? [];
        if (empty($products)) {
            return '';
        }

        $html = '<ul style="margin:0;padding:0 0 0 20px;">';
        foreach ($products as $product) {
            $view = $this->product_view($product);
            if ($view['name'] !== '') {
                $html .= '<li>' . esc_html($view['name']) . '</li>';
            }
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Product cards with images shortcode
     */
    public function product_cards(array $args) {
        $render_data = $this->resolved($args);
        $products    = $render_data['products'] ?? [];
        $review_url  = $render_data['review_url'] ?? '#';
        $template    = $args['template'] ?? null;
        $order       = !empty($render_data['rating_links']) ? $render_data['order'] : null;

        if (empty($products)) {
            return '';
        }

        $html = '';
        foreach ($products as $product) {
            $view = $this->product_view($product);
            $url  = ($order && $product instanceof \WC_Product) ? yayrev_container()->get(\YayRev\Services\RatingLinkService::class)->write_url($product, $order) : $review_url;
            $html .= $this->render_product_card($view['name'], $view['image'], $url, $template);
        }

        return $html;
    }

    /**
     * Render single product card
     */
    private function render_product_card(string $name, string $image_url, string $review_url, $template): string {
        if (empty($image_url) && function_exists('wc_placeholder_img_src')) {
            $image_url = wc_placeholder_img_src('thumbnail');
        }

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
            esc_attr($name),
            esc_html($name),
            esc_url($review_url),
            esc_attr($link_color),
            esc_html__('Write a review', 'yay-customer-reviews-woocommerce')
        );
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
