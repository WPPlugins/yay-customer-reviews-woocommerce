<?php

use YayRev\Modules\ReviewForm\ReviewOrder;
use YayRev\Modules\ReviewForm\ReviewProductAttributes;

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! is_user_logged_in() ) {
	return;
}

if ( ! $product ) {
	return;
}

if ( $product->get_type() !== 'variable' ) {
	return;
}

$customer       = wp_get_current_user();
$customer_email = $customer->email;
$customer_id    = $customer->ID;

if ( ! \wc_customer_bought_product( $customer_email, $customer_id, $product->get_id() ) ) {
	return;
}

$reviewed_orders = array();

$args = array(
	'customer_id' => $customer_id,
	'status'      => array( 'completed' ),
	'limit'       => -1,
);

$_orders = \wc_get_orders( $args );

foreach ( $_orders as $_order ) {
	$items = $_order->get_items();
	foreach ( $items as $item ) {
		if ( $item->get_product_id() === $product->get_id() || $item->get_variation_id() === $product->get_id() ) {
			// Check if this order ID exists in any comment meta
			$comments_with_order = get_comments(
				array(
					'post_id'    => $product->get_id(),
					'count'      => true,
					'user_id'    => $customer_id,
					'meta_query' => array(
						array(
							'key'   => ReviewOrder::META_KEY,
							'value' => $_order->get_id(),
						),
					),
				)
			);

			if ( ! $comments_with_order ) {
				$_order_data       = array(
					'id'     => $_order->get_id(),
					'number' => $_order->get_order_number(),
					'date'   => $_order->get_date_created()->date_i18n( get_option( 'date_format' ) ),
					'status' => $_order->get_status(),
					'total'  => $_order->get_total(),
					'items'  => ReviewOrder::get_reviewing_order_items( $_order->get_id(), $product->get_id() ),
				);
				$reviewed_orders[] = $_order_data;
			}
			break;
		}
	}
}

if ( empty( $reviewed_orders ) ) {
	return;
}

?>

<div class="yayrev-orders">
	<?php if ( count( $reviewed_orders ) > 1 ) : ?>
	<label for="yayrev-order-select" class="yayrev-orders__title"><?php echo esc_html__( 'Select order', 'yay-customer-reviews-woocommerce' ); ?></label>
	<select 
		id="yayrev-order-select"
		name="<?php echo esc_attr( ReviewOrder::FORM_FIELD_NAME ); ?>"
		class="yayrev-orders__select"
	>
		<?php
		foreach ( $reviewed_orders as $order_index => $reviewed_order ) :
			$option_text  = sprintf( esc_html__( 'Order #%s', 'yay-customer-reviews-woocommerce' ), $reviewed_order['number'] );
			$option_text .= sprintf( esc_html__( ' (%s)', 'yay-customer-reviews-woocommerce' ), $reviewed_order['date'] );
			?>
			<option <?php selected( $order_index, 0 ); ?> value="<?php echo esc_attr( $reviewed_order['id'] ); ?>"><?php echo esc_html( $option_text ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php else : ?>
		<input type="hidden" name="<?php echo esc_attr( ReviewOrder::FORM_FIELD_NAME ); ?>" value="<?php echo esc_attr( $reviewed_orders[0]['id'] ); ?>" />
	<?php endif; ?>
	<div class="yayrev-selected-order">
		<?php foreach ( $reviewed_orders[0]['items'] as $order_item ) : ?>
			<div class="yayrev-selected-order__item">
				<div class="yayrev-selected-order__item-image">
					<img width="50" height="50" src="<?php echo esc_url( $order_item['image'] ); ?>" alt="<?php echo esc_attr( $order_item['name'] ); ?>">
				</div>
				<div class="yayrev-selected-order__item-content">
					<div class="yayrev-selected-order__item-name"><?php echo esc_html( $order_item['name'] ); ?></div>
					<div class="yayrev-selected-order__item-meta">
						<?php
						echo implode(
							'<span class="yayrev-selected-order__item-meta-divider">//</span>',
							array_map(
								function ( $meta ) {
									return '<div class="yayrev-selected-order__item-meta-item"><span>' . $meta['key'] . '</span>' . ': ' . $meta['value'] . '</div>';
								},
								$order_item['meta_data']
							)
						);
						?>
					</div>
				</div>

			</div>
		<?php endforeach; ?>
	</div>
	<script>
		jQuery(document).ready(function($) {
			window.yayrev_orders = <?php echo json_encode( $reviewed_orders ); ?>;
		});
		jQuery(document).ready(function ($) {
			$(document).on("change", ".yayrev-orders__select", function () {
				const selectedOrder = $(this).val();
				const orders = window.yayrev_orders;
				const order = orders.find((order) => order.id == selectedOrder);
				if ( ! order ) {
					return;
				}
				$(".yayrev-selected-order__item img").attr("src", order.items[0].image);
				$(".yayrev-selected-order__item-name").text(order.items[0].name);
				$(".yayrev-selected-order__item-meta").html(
				order.items[0].meta_data
					.map(
					(meta) =>
						`<div class="yayrev-selected-order__item-meta-item"><span>${meta.key}</span>: ${meta.value}</div>`
					)
					.join(`<span class="yayrev-selected-order__item-meta-divider">//</span>`)
				);
			});
		});
	</script>
</div>
