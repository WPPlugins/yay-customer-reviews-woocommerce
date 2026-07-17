<?php
namespace YayRev\Integrations\YayMail\Elements;

use YayMail\Abstracts\BaseElement;
use YayMail\Elements\ElementsHelper;
use YayRev\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * ProductRecommendationsElement
 *
 * Renders high-rated related products (≥4 stars) filtered by category/tag.
 * Outputs nothing when no qualifying products are found.
 */
class ProductRecommendationsElement extends BaseElement {
	use SingletonTrait;

	protected static $type = 'yayrev_product_recommendations';

	protected function __construct() {
		$this->available_email_ids = [ YAYMAIL_ALL_EMAILS ];
	}

	/**
	 * Get element configuration and attributes
	 */
	public static function get_data( $attributes = [] ) {
		self::$icon = self::get_icon();

		$buy_button_conditions = [
			[
				'comparison' => 'contain',
				'value'      => [ 'buy_button' ],
				'attribute'  => 'showing_items',
			],
		];

		$image_conditions = [
			[
				'comparison' => 'contain',
				'value'      => [ 'product_image' ],
				'attribute'  => 'showing_items',
			],
		];

		$result = [
			'id'              => uniqid(),
			'type'            => self::$type,
			'name'            => __( 'YayReviews Product Recommendations', 'yay-customer-reviews-woocommerce' ),
			'icon'            => self::$icon,
			'group'           => 'woocommerce',
			'position'        => 302,
			'available'       => true,
			'addon_namespace' => 'YayRev\\Integrations\\YayMail',
			'data'            => [
				'padding'                    => ElementsHelper::get_spacing(
					$attributes,
					[
						'default_value' => [
							'top'    => 15,
							'right'  => 50,
							'bottom' => 15,
							'left'   => 50,
						],
					]
				),
				'background_color'           => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'background_color',
						'title'         => __( 'Background color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#ffffff',
					]
				),
				'text_color'                 => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'text_color',
						'title'         => __( 'Text color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#333333',
					]
				),
				'font_family'                => [
					'value_path'    => 'font_family',
					'component'     => 'FontFamilySelector',
					'title'         => __( 'Font family', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['font_family'] ?? YAYMAIL_DEFAULT_FAMILY,
					'type'          => 'style',
				],

				// ── Content group ──────────────────────────────────────────
				'content_breaker'            => [ 'component' => 'LineBreaker' ],
				'content_group_definition'   => [
					'component'   => 'GroupDefinition',
					'title'       => __( 'Content', 'yay-customer-reviews-woocommerce' ),
					'description' => __( 'Handle block items settings', 'yay-customer-reviews-woocommerce' ),
				],
				'showing_items'              => [
					'value_path'    => 'showing_items',
					'component'     => 'CheckboxGroup',
					'title'         => __( 'Showing items', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['showing_items'] ?? [ 'top_content', 'product_image', 'product_name', 'product_price', 'buy_button' ],
					'type'          => 'content',
					'options'       => [
						[ 'label' => __( 'Top content', 'yay-customer-reviews-woocommerce' ), 'value' => 'top_content' ],
						[ 'label' => __( 'Product image', 'yay-customer-reviews-woocommerce' ), 'value' => 'product_image' ],
						[ 'label' => __( 'Product name', 'yay-customer-reviews-woocommerce' ), 'value' => 'product_name' ],
						[ 'label' => __( 'Product price', 'yay-customer-reviews-woocommerce' ), 'value' => 'product_price' ],
						[ 'label' => __( 'Buy button', 'yay-customer-reviews-woocommerce' ), 'value' => 'buy_button' ],
					],
				],
				'top_content'                => [
					'value_path'    => 'top_content',
					'component'     => 'RichTextEditor',
					'title'         => __( 'Top content', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['top_content'] ?? '<p style="text-align:center"><span style="font-size:18px"><strong>' . __( 'YOU MIGHT ALSO LIKE', 'yay-customer-reviews-woocommerce' ) . '</strong></span></p><p style="text-align:center;font-size:14px;color:#666666;">' . __( 'Highly-rated products our customers love', 'yay-customer-reviews-woocommerce' ) . '</p>',
					'type'          => 'content',
					'conditions'    => [
						[
							'comparison' => 'contain',
							'value'      => [ 'top_content' ],
							'attribute'  => 'showing_items',
						],
					],
				],
				'price_color'                => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'price_color',
						'title'         => __( 'Product price color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#333333',
						'conditions'    => [
							[
								'comparison' => 'contain',
								'value'      => [ 'product_price' ],
								'attribute'  => 'showing_items',
							],
						],
					]
				),

				// ── Button group ────────────────────────────────────────────
				'button_breaker'             => [
					'component'  => 'LineBreaker',
					'conditions' => $buy_button_conditions,
				],
				'button_group_definition'    => [
					'component'   => 'GroupDefinition',
					'title'       => __( 'Button', 'yay-customer-reviews-woocommerce' ),
					'description' => __( 'Handle buy button settings', 'yay-customer-reviews-woocommerce' ),
					'conditions'  => $buy_button_conditions,
				],
				'buy_button_label'           => ElementsHelper::get_text_input(
					$attributes,
					[
						'value_path'    => 'buy_button_label',
						'title'         => __( 'Buy button text', 'yay-customer-reviews-woocommerce' ),
						'default_value' => $attributes['buy_button_label'] ?? __( 'BUY NOW', 'yay-customer-reviews-woocommerce' ),
						'conditions'    => $buy_button_conditions,
					]
				),
				'buy_button_background_color' => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'buy_button_background_color',
						'title'         => __( 'Buy button background color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => YAYMAIL_COLOR_WC_DEFAULT,
						'conditions'    => $buy_button_conditions,
					]
				),
				'buy_button_text_color'      => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'buy_button_text_color',
						'title'         => __( 'Buy button text color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#ffffff',
						'conditions'    => $buy_button_conditions,
					]
				),

				// ── Products group ──────────────────────────────────────────
				'products_breaker'           => [ 'component' => 'LineBreaker' ],
				'products_group_definition'  => [
					'component'   => 'GroupDefinition',
					'title'       => __( 'Products', 'yay-customer-reviews-woocommerce' ),
					'description' => __( 'Handle minimum 4-star products settings', 'yay-customer-reviews-woocommerce' ),
				],
				'number_of_products'         => [
					'value_path'    => 'number_of_products',
					'component'     => 'NumberInput',
					'title'         => __( 'Max products to display', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['number_of_products'] ?? 3,
					'min'           => 1,
					'max'           => 20,
					'is_debounce'   => true,
					'type'          => 'content',
				],
				'categories'                 => [
					'value_path'    => 'categories',
					'component'     => 'EntitiesSelector',
					'title'         => __( 'Product categories', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['categories'] ?? [],
					'type'          => 'content',
					'entity_type'   => 'categories',
				],
				'tags'                       => [
					'value_path'    => 'tags',
					'component'     => 'EntitiesSelector',
					'title'         => __( 'Product tags', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['tags'] ?? [],
					'type'          => 'content',
					'entity_type'   => 'tags',
				],
				'card_background_color'      => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'card_background_color',
						'title'         => __( 'Card background', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#f9f9f9',
					]
				),
				'card_border_color'          => ElementsHelper::get_color(
					$attributes,
					[
						'value_path'    => 'card_border_color',
						'title'         => __( 'Card border color', 'yay-customer-reviews-woocommerce' ),
						'default_value' => '#e5e5e5',
					]
				),
				'card_border_radius'         => [
					'value_path'    => 'card_border_radius',
					'component'     => 'Slider',
					'title'         => __( 'Card border radius', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['card_border_radius'] ?? 8,
					'min'           => 0,
					'max'           => 20,
					'type'          => 'style',
				],
				'image_size'                 => [
					'value_path'    => 'image_size',
					'component'     => 'Slider',
					'title'         => __( 'Image size (px)', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['image_size'] ?? 80,
					'min'           => 40,
					'max'           => 150,
					'type'          => 'style',
					'conditions'    => $image_conditions,
				],
				'image_border_radius'        => [
					'value_path'    => 'image_border_radius',
					'component'     => 'Slider',
					'title'         => __( 'Image border radius', 'yay-customer-reviews-woocommerce' ),
					'default_value' => $attributes['image_border_radius'] ?? 4,
					'min'           => 0,
					'max'           => 50,
					'type'          => 'style',
					'conditions'    => $image_conditions,
				],
			],
		];

		return $result;
	}

	/**
	 * Render element layout
	 */
	public static function get_layout( $element, $args ) {
		$path = 'src/Integrations/YayMail/templates/elements/product-recommendations.php';

		return yaymail_get_content(
			$path,
			array_merge( [ 'element' => $element ], $args ),
			YAYREV_PLUGIN_DIR
		);
	}

	/**
	 * Get element icon SVG
	 */
	private static function get_icon(): string {
		return '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M12 3L13.8 8.2H19.2L14.7 11.4L16.5 16.6L12 13.4L7.5 16.6L9.3 11.4L4.8 8.2H10.2L12 3Z"
                  stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
            <rect x="3" y="18" width="4" height="4" rx="1" stroke="currentColor" stroke-width="1.5"/>
            <rect x="10" y="18" width="4" height="4" rx="1" stroke="currentColor" stroke-width="1.5"/>
            <rect x="17" y="18" width="4" height="4" rx="1" stroke="currentColor" stroke-width="1.5"/>
        </svg>';
	}
}
