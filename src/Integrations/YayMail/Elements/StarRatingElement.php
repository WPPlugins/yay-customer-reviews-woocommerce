<?php
namespace YayRev\Integrations\YayMail\Elements;

use YayMail\Abstracts\BaseElement;
use YayMail\Elements\ElementsHelper;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;
use YayRev\Integrations\YayMail\RenderDataResolver;
use YayRev\Contracts\SettingsInterface;
use YayRev\Services\EmailTemplate;

defined('ABSPATH') || exit;

/**
 * StarRatingElement
 *
 * Renders customizable star rating icons for Review Request emails.
 */
class StarRatingElement extends BaseElement {
    use SingletonTrait;

    protected static $type = 'yayrev_star_rating';

    protected function __construct() {
        // Available only in YayReviews review request emails
        $this->available_email_ids = Bootstrap::get_review_request_email_ids();

        // Fallback to order-based emails if no specific IDs registered yet
        if (empty($this->available_email_ids)) {
            $this->available_email_ids = [YAYMAIL_WITH_ORDER_EMAILS];
        }
    }

    /**
     * Get element configuration
     */
    public static function get_data($attributes = []) {
        self::$icon = self::get_icon();

        return [
            'id'              => uniqid(),
            'type'            => self::$type,
            'name'            => __('YayReviews Star Rating', 'yay-customer-reviews-woocommerce'),
            'icon'            => self::$icon,
            'group'           => 'woocommerce',
            'position'        => 301,
            'available'       => true,
            'addon_namespace' => 'YayRev\\Integrations\\YayMail',
            'data'            => [
                'padding' => ElementsHelper::get_spacing(
                    $attributes,
                    [
                        'default_value' => [
                            'top'    => 20,
                            'right'  => 15,
                            'bottom' => 20,
                            'left'   => 15,
                        ],
                    ]
                ),
                'background_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'background_color',
                        'title'         => __('Background color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#ffffff',
                    ]
                ),
                'alignment' => [
                    'value_path'    => 'alignment',
                    'component'     => 'Select',
                    'title'         => __('Alignment', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['alignment'] ?? 'center',
                    'options'       => [
                        ['value' => 'left', 'label' => __('Left', 'yay-customer-reviews-woocommerce')],
                        ['value' => 'center', 'label' => __('Center', 'yay-customer-reviews-woocommerce')],
                        ['value' => 'right', 'label' => __('Right', 'yay-customer-reviews-woocommerce')],
                    ],
                    'type'          => 'style',
                ],
                'star_count' => [
                    'value_path'    => 'star_count',
                    'component'     => 'Slider',
                    'title'         => __('Number of stars', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['star_count'] ?? 5,
                    'min'           => 1,
                    'max'           => 5,
                    'type'          => 'content',
                ],
                'star_size' => [
                    'value_path'    => 'star_size',
                    'component'     => 'Slider',
                    'title'         => __('Star size (px)', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['star_size'] ?? 32,
                    'min'           => 16,
                    'max'           => 64,
                    'type'          => 'style',
                ],
                'star_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'star_color',
                        'title'         => __('Star color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#f59e0b',
                    ]
                ),
                'star_spacing' => [
                    'value_path'    => 'star_spacing',
                    'component'     => 'Slider',
                    'title'         => __('Star spacing (px)', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['star_spacing'] ?? 4,
                    'min'           => 0,
                    'max'           => 16,
                    'type'          => 'style',
                ],
                'prompt_text' => ElementsHelper::get_text_input(
                    $attributes,
                    [
                        'value_path'    => 'prompt_text',
                        'title'         => __('Prompt text', 'yay-customer-reviews-woocommerce'),
                        'default_value' => $attributes['prompt_text'] ?? __('How would you rate your purchase?', 'yay-customer-reviews-woocommerce'),
                    ]
                ),
                'prompt_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'prompt_color',
                        'title'         => __('Prompt text color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#666666',
                    ]
                ),
            ],
        ];
    }

    /**
     * Render element layout
     */
    public static function get_layout($element, $args) {
        $data = $element['data'] ?? [];

        $padding          = $data['padding'] ?? ['top' => 20, 'right' => 15, 'bottom' => 20, 'left' => 15];
        $background_color = $data['background_color'] ?? 'transparent';
        $alignment        = $data['alignment'] ?? 'center';
        $star_count       = (int) ($data['star_count'] ?? 5);
        $star_size        = (int) ($data['star_size'] ?? 32);
        $star_color       = $data['star_color'] ?? '#f59e0b';
        $star_spacing     = (int) ($data['star_spacing'] ?? 4);
        $prompt_text      = $data['prompt_text'] ?? '';
        $prompt_color     = $data['prompt_color'] ?? '#666666';

        $wrapper_style = sprintf(
            'padding: %dpx %dpx %dpx %dpx; background-color: %s;',
            (int) ($padding['top'] ?? 20),
            (int) ($padding['right'] ?? 15),
            (int) ($padding['bottom'] ?? 20),
            (int) ($padding['left'] ?? 15),
            esc_attr($background_color)
        );

        $star_style = sprintf(
            'color: %s; font-size: %dpx; margin: 0 %dpx;',
            esc_attr($star_color),
            $star_size,
            $star_spacing
        );

        $stars = '';
        for ($i = 0; $i < $star_count; $i++) {
            $stars .= '<span style="' . esc_attr($star_style) . '">&#9733;</span>';
        }

        $email_id = isset($args['template']) && is_object($args['template']) && method_exists($args['template'], 'get_name')
            ? (string) $args['template']->get_name()
            : '';
        $resolved = RenderDataResolver::resolve($email_id, isset($args['render_data']) && is_array($args['render_data']) ? $args['render_data'] : []);
        $products = array_values(array_filter($resolved['products'] ?? [], static function ($product) {
            return $product instanceof \WC_Product;
        }));
        if (!empty($resolved['rating_links']) && count($products) === 1) {
            // A linked row is always five stars, so each star stays the rating it saves.
            $email_template = new EmailTemplate(yayrev_container()->get(SettingsInterface::class));
            $star_links     = $email_template->get_rating_star_links($products[0], $resolved['order'], (string) $star_color, $star_size);
            if ($star_links !== '') {
                $stars = '<table border="0" cellpadding="0" cellspacing="0" role="presentation" align="' . esc_attr($alignment) . '"><tr><td>' . $star_links . '</td></tr></table>';
            }
        }

        $prompt_html = '';
        if (!empty($prompt_text)) {
            $prompt_html = sprintf(
                '<p style="margin: 0 0 10px; font-size: 14px; color: %s;">%s</p>',
                esc_attr($prompt_color),
                esc_html($prompt_text)
            );
        }

        return sprintf(
            '<table border="0" cellpadding="0" cellspacing="0" width="100%%" style="%s">
                <tr>
                    <td align="%s">
                        %s
                        <div style="letter-spacing: %dpx;">%s</div>
                    </td>
                </tr>
            </table>',
            esc_attr($wrapper_style),
            esc_attr($alignment),
            $prompt_html,
            $star_spacing,
            $stars
        );
    }

    /**
     * Get element icon SVG
     */
    private static function get_icon(): string {
        return '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"
                  stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
        </svg>';
    }
}
