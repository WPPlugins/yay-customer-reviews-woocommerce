<?php

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use YayRev\Classes\Helpers;

defined('ABSPATH') || exit;

$email_improvements_enabled = FeaturesUtil::feature_is_enabled('email_improvements');

$content = $email_content;
$content = str_replace(
	array('{customer_name}', '{site_title}', '{review_products}', '{order_date}', '{order_number}'),
	array(
		$email->placeholders['{customer_name}'],
		$email->placeholders['{site_title}'],
		$email->placeholders['{review_products}'],
		$email->placeholders['{order_date}'],
		$email->placeholders['{order_number}'],
	),
	$content
);

do_action('woocommerce_email_header', $email_heading, $email); ?>

<?php echo $email_improvements_enabled ? '<div class="email-introduction">' : ''; ?>

<?php 
libxml_use_internal_errors( true );
$doc = new DOMDocument();

$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
libxml_clear_errors();

$anchors = $doc->getElementsByTagName( 'a' );

$anchor_nodes = array();
foreach ( $anchors as $anchor ) {
	$anchor_nodes[] = $anchor;
}

foreach ($anchor_nodes as $anchor) {
	$href = $anchor->getAttribute( 'href' );
	
	if (empty($href)) {
		continue;
	}

	if (!str_starts_with($href, 'http') && !str_starts_with($href, '//')) {
		continue;
	}

	$clicked_link_data = array(
		'order_id'     => $order->get_id(),
		'email_id'     => $email_queue_id,
		'u'            => Helpers::encrypt($href)
	);

	$tracking_url = rest_url(YAYREV_REST_URL . '/track-email-clicked-link') . '?' . http_build_query($clicked_link_data);
	
	$anchor->setAttribute('href', esc_url_raw($tracking_url));
}

$content_custom = $doc->saveHTML();
?>

<p><?php echo wp_kses_post($content_custom); ?></p>

<?php echo $email_improvements_enabled ? '</div>' : ''; ?>

<?php
if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
	echo '';
}

if ( ! $email_queue_id ) {
	echo '';
}

$tracking_data = array(
	'order_id'       => $order->get_id(),
	'email_id'       => $email_queue_id
);

$tracking_url = rest_url( YAYREV_REST_URL . '/track-email-open' ) . '?' . http_build_query( $tracking_data );

$tracking_pixel = sprintf(
	'<img src="%s" alt="" style="width:0px;height:0px;" />',
	esc_url_raw( $tracking_url )
);

echo $tracking_pixel;
?>
<?php 
	do_action( 'woocommerce_email_footer', $email );
?>
