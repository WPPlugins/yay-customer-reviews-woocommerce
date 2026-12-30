<?php
namespace YayRev\Integrations\YayMail\Elements;

use YayMail\Abstracts\BaseElement;
use YayMail\Elements\ElementsHelper;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;

defined('ABSPATH') || exit;

/**
 * ProductCardsElement
 *
 * Renders product cards with images and review links
 * for Review Request emails in YayMail editor.
 */
class ProductCardsElement extends BaseElement {
    use SingletonTrait;

    protected static $type = 'yayrev_product_cards';

    protected function __construct() {
        // Available only in YayReviews review request emails
        $this->available_email_ids = Bootstrap::get_review_request_email_ids();

        // Fallback to order-based emails if no specific IDs registered yet
        if (empty($this->available_email_ids)) {
            $this->available_email_ids = [YAYMAIL_WITH_ORDER_EMAILS];
        }
    }

    /**
     * Get element configuration and attributes
     */
    public static function get_data($attributes = []) {
        self::$icon = self::get_icon();

        return [
            'id'              => uniqid(),
            'type'            => self::$type,
            'name'            => __('YayReviews Product Cards', 'yay-customer-reviews-woocommerce'),
            'icon'            => self::$icon,
            'group'           => 'woocommerce',
            'position'        => 300,
            'available'       => true,
            'addon_namespace' => 'YayRev\\Integrations\\YayMail',
            'data'            => [
                'padding' => ElementsHelper::get_spacing(
                    $attributes,
                    [
                        'default_value' => [
                            'top'    => 15,
                            'right'  => 15,
                            'bottom' => 15,
                            'left'   => 15,
                        ],
                    ]
                ),
                'background_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'background_color',
                        'title'         => __('Section background', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#ffffff',
                    ]
                ),
                'card_background_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'card_background_color',
                        'title'         => __('Card background', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#ffffff',
                    ]
                ),
                'card_border_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'card_border_color',
                        'title'         => __('Card border color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#e5e5e5',
                    ]
                ),
                'card_border_radius' => [
                    'value_path'    => 'card_border_radius',
                    'component'     => 'Slider',
                    'title'         => __('Card border radius', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['card_border_radius'] ?? 8,
                    'min'           => 0,
                    'max'           => 20,
                    'type'          => 'style',
                ],
                'product_name_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'product_name_color',
                        'title'         => __('Product name color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => '#333333',
                    ]
                ),
                'link_color' => ElementsHelper::get_color(
                    $attributes,
                    [
                        'value_path'    => 'link_color',
                        'title'         => __('Link color', 'yay-customer-reviews-woocommerce'),
                        'default_value' => YAYMAIL_COLOR_WC_DEFAULT,
                    ]
                ),
                'link_text' => ElementsHelper::get_text_input(
                    $attributes,
                    [
                        'value_path'    => 'link_text',
                        'title'         => __('Link text', 'yay-customer-reviews-woocommerce'),
                        'default_value' => $attributes['link_text'] ?? __('Write a review', 'yay-customer-reviews-woocommerce'),
                    ]
                ),
                'image_size' => [
                    'value_path'    => 'image_size',
                    'component'     => 'Slider',
                    'title'         => __('Image size (px)', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['image_size'] ?? 60,
                    'min'           => 40,
                    'max'           => 100,
                    'type'          => 'style',
                ],
                'image_border_radius' => [
                    'value_path'    => 'image_border_radius',
                    'component'     => 'Slider',
                    'title'         => __('Image border radius', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['image_border_radius'] ?? 4,
                    'min'           => 0,
                    'max'           => 50,
                    'type'          => 'style',
                ],
                'show_product_image' => [
                    'value_path'    => 'show_product_image',
                    'component'     => 'Toggle',
                    'title'         => __('Show product image', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['show_product_image'] ?? true,
                    'type'          => 'content',
                ],
                'show_rating_stars' => [
                    'value_path'    => 'show_rating_stars',
                    'component'     => 'Toggle',
                    'title'         => __('Show rating stars', 'yay-customer-reviews-woocommerce'),
                    'default_value' => $attributes['show_rating_stars'] ?? true,
                    'type'          => 'content',
                ],
            ],
        ];
    }

    /**
     * Render element layout
     */
    public static function get_layout($element, $args) {
        $path = 'src/Integrations/YayMail/templates/elements/product-cards.php';

        return yaymail_get_content(
            $path,
            array_merge(['element' => $element], $args),
            YAYREV_PLUGIN_DIR
        );
    }

    /**
     * Get element icon SVG
     */
    private static function get_icon(): string {
        return '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="3" y="3" width="7" height="7" rx="1" stroke="currentColor" stroke-width="1.5"/>
            <rect x="14" y="3" width="7" height="7" rx="1" stroke="currentColor" stroke-width="1.5"/>
            <rect x="3" y="14" width="7" height="7" rx="1" stroke="currentColor" stroke-width="1.5"/>
            <rect x="14" y="14" width="7" height="7" rx="1" stroke="currentColor" stroke-width="1.5"/>
        </svg>';
    }
}
