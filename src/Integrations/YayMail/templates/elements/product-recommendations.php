<?php
/**
 * YayMail Element Template: Product Recommendations
 *
 * Renders high-rated related products (≥4 stars) by category/tag.
 * Outputs nothing when no qualifying products are found.
 *
 * @var array $args Template args: element, render_data, template
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $args['element'] ) || ! function_exists( 'wc_get_product' ) ) {
	return;
}

$element = $args['element'];
$data    = $element['data'] ?? [];

$order = $args['render_data']['order'] ?? null;
$products_in_order = [];
if ( ! empty( $order ) && $order instanceof \WC_Order ) {
	$products_in_order = array_map( fn( $item ) => $item->get_product_id(), array_values( $order->get_items() ) );
}

// Visibility flags
$showing_items  = is_array( $data['showing_items'] ?? null )
	? $data['showing_items']
	: [ 'top_content', 'product_image', 'product_name', 'product_price', 'buy_button' ];
$show_top       = in_array( 'top_content', $showing_items, true );
$show_image     = in_array( 'product_image', $showing_items, true );
$show_name      = in_array( 'product_name', $showing_items, true );
$show_price     = in_array( 'product_price', $showing_items, true );
$show_button    = in_array( 'buy_button', $showing_items, true );

// Styles
$padding              = $data['padding'] ?? [ 'top' => 15, 'right' => 50, 'bottom' => 15, 'left' => 50 ];
$background_color     = $data['background_color'] ?? '#ffffff';
$text_color           = $data['text_color'] ?? '#333333';
$font_family          = $data['font_family'] ?? 'inherit';
$top_content          = $data['top_content'] ?? '';
$price_color          = $data['price_color'] ?? '#333333';
$card_background_color = $data['card_background_color'] ?? '#f9f9f9';
$card_border_color    = $data['card_border_color'] ?? '#e5e5e5';
$card_border_radius   = (int) ( $data['card_border_radius'] ?? 8 );
$image_size           = (int) ( $data['image_size'] ?? 80 );
$image_border_radius  = (int) ( $data['image_border_radius'] ?? 4 );
$buy_button_label     = $data['buy_button_label'] ?? __( 'BUY NOW', 'yay-customer-reviews-woocommerce' );
$buy_button_bg        = $data['buy_button_background_color'] ?? '#96588a';
$buy_button_text      = $data['buy_button_text_color'] ?? '#ffffff';
$number_of_products   = max( 1, (int) ( $data['number_of_products'] ?? 3 ) );

// Resolve term IDs from EntitiesSelector (returns array of ints or objects with 'id')
$resolve_ids = fn( $raw ) => array_filter(
	array_map(
		fn( $item ) => is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : (int) $item,
		(array) $raw
	)
);
$category_ids = $resolve_ids( $data['categories'] ?? [] );
$tag_ids      = $resolve_ids( $data['tags'] ?? [] );

// Build tax_query; OR relation when both specified
$tax_query = [];
if ( ! empty( $category_ids ) ) {
	$tax_query[] = [
		'taxonomy' => 'product_cat',
		'field'    => 'term_id',
		'terms'    => array_values( $category_ids ),
		'operator' => 'IN',
	];
}
if ( ! empty( $tag_ids ) ) {
	$tax_query[] = [
		'taxonomy' => 'product_tag',
		'field'    => 'term_id',
		'terms'    => array_values( $tag_ids ),
		'operator' => 'IN',
	];
}
if ( count( $tax_query ) > 1 ) {
	$tax_query['relation'] = 'OR';
}

// Query products with average rating >= 4; unrated products (value 0 or missing) are excluded
$query_args = [
	'post_type'      => 'product',
	'post_status'    => 'publish',
	'posts_per_page' => $number_of_products,
	'post__not_in'        => $products_in_order,
	'orderby'        => 'meta_value_num',
	'order'          => 'DESC',
	'meta_key'       => '_wc_average_rating',
	'meta_query'     => [
		[
			'key'     => '_wc_average_rating',
			'value'   => '4',
			'compare' => '>=',
			'type'    => 'DECIMAL',
		],
	],
	'fields'         => 'ids',
	'no_found_rows'  => true,
];
if ( ! empty( $tax_query ) ) {
	$query_args['tax_query'] = $tax_query;
}

$result   = new WP_Query( $query_args );
$products = array_filter(
	array_map( 'wc_get_product', $result->posts ),
	fn( $p ) => $p instanceof \WC_Product
);

if ( empty( $products ) ) {
	// In the YayMail editor (admin AJAX) show placeholders so the element is
	// visible and configurable. On real email sends return nothing per spec.
	if ( ! ( is_admin() && wp_doing_ajax() ) || false === $args['render_data']['is_sample'] ) {
		return;
	}

	$placeholder_image = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'thumbnail' ) : '';
	$products = [
		(object) [ '_is_sample' => true, 'name' => 'Sample Product',  'price_html' => '$29.99', 'url' => '#', 'image' => $placeholder_image ],
		(object) [ '_is_sample' => true, 'name' => 'Another Product', 'price_html' => '$49.99', 'url' => '#', 'image' => $placeholder_image ],
		(object) [ '_is_sample' => true, 'name' => 'Popular Product', 'price_html' => '$19.99', 'url' => '#', 'image' => $placeholder_image ],
	];
}

// Shared styles
$wrapper_style = sprintf(
	'padding:%dpx %dpx %dpx %dpx;background-color:%s;font-family:%s;color:%s;',
	(int) ( $padding['top'] ?? 15 ),
	(int) ( $padding['right'] ?? 50 ),
	(int) ( $padding['bottom'] ?? 15 ),
	(int) ( $padding['left'] ?? 50 ),
	esc_attr( $background_color ),
	esc_attr( $font_family ),
	esc_attr( $text_color )
);

$card_style = sprintf(
	'margin:10px 0;border:1px solid %s;border-radius:%dpx;overflow:hidden;background-color:%s;',
	esc_attr( $card_border_color ),
	$card_border_radius,
	esc_attr( $card_background_color )
);

$image_style = sprintf(
	'width:%dpx;height:%dpx;border-radius:%dpx;object-fit:cover;display:block;',
	$image_size,
	$image_size,
	$image_border_radius
);

$button_style = sprintf(
	'display:inline-block;padding:8px 16px;background-color:%s;color:%s;text-decoration:none;border-radius:4px;font-size:13px;font-weight:700;',
	esc_attr( $buy_button_bg ),
	esc_attr( $buy_button_text )
);

?>
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="<?php echo esc_attr( $wrapper_style ); ?>">
	<?php if ( $show_top && ! empty( $top_content ) ) : ?>
	<tr>
		<td style="padding-bottom:12px;">
			<?php echo wp_kses_post( $top_content ); ?>
		</td>
	</tr>
	<?php endif; ?>
	<?php foreach ( $products as $product ) :
		if ( $product instanceof \WC_Product ) {
			$product_name  = $product->get_name();
			$product_url   = $product->get_permalink();
			$product_price = $product->get_price_html();
			$image_id      = $product->get_image_id();
			$product_image = $image_id
				? wp_get_attachment_image_url( $image_id, 'thumbnail' )
				: ( function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'thumbnail' ) : '' );
		} else {
			$product_name  = $product->name ?? '';
			$product_url   = $product->url ?? '#';
			$product_price = $product->price_html ?? '';
			$product_image = $product->image ?? '';
		}
		?>
	<tr>
		<td>
			<table border="0" cellpadding="0" cellspacing="0" width="100%" style="<?php echo esc_attr( $card_style ); ?>">
				<tr>
					<?php if ( $show_image && $product_image ) : ?>
					<td width="<?php echo $image_size + 30; ?>" style="padding:15px;vertical-align:middle;">
						<img src="<?php echo esc_url( $product_image ); ?>"
							 alt="<?php echo esc_attr( $product_name ); ?>"
							 style="<?php echo esc_attr( $image_style ); ?>" />
					</td>
					<?php endif; ?>
					<td style="padding:15px;text-align:left;vertical-align:middle;">
						<?php if ( $show_name ) : ?>
						<p style="margin:0 0 6px;font-size:15px;font-weight:600;color:<?php echo esc_attr( $text_color ); ?>;">
							<?php echo esc_html( $product_name ); ?>
						</p>
						<?php endif; ?>
						<?php if ( $show_price ) : ?>
						<p style="margin:0 0 10px;font-size:14px;color:<?php echo esc_attr( $price_color ); ?>;">
							<?php echo wp_kses_post( $product_price ); ?>
						</p>
						<?php endif; ?>
						<?php if ( $show_button ) : ?>
						<a href="<?php echo esc_url( $product_url ); ?>" style="<?php echo esc_attr( $button_style ); ?>">
							<?php echo esc_html( $buy_button_label ); ?>
						</a>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</td>
	</tr>
	<?php endforeach; ?>
</table>
