<?php
/**
 * YayMail Element Template: Product Cards
 *
 * Renders product cards with images and review links.
 *
 * @var array $element Element data with attributes
 * @var array $render_data Email render data (products, review_url, etc.)
 * @var object $template YayMail template instance
 */

defined('ABSPATH') || exit;

if ( !isset($args['element']) ) {
    return;
}

$element = $args['element'];

$data = $element['data'] ?? [];

// Extract attributes with defaults
$padding               = $data['padding'] ?? ['top' => 15, 'right' => 15, 'bottom' => 15, 'left' => 15];
$background_color      = $data['background_color'] ?? 'transparent';
$card_background_color = $data['card_background_color'] ?? '#ffffff';
$card_border_color     = $data['card_border_color'] ?? '#e5e5e5';
$card_border_radius  = (int) ($data['card_border_radius'] ?? 8);
$product_name_color  = $data['product_name_color'] ?? '#333333';
$link_color          = $data['link_color'] ?? YAYMAIL_COLOR_WC_DEFAULT;
$link_text           = $data['link_text'] ?? __('Write a review', 'yay-customer-reviews-woocommerce');
$image_size          = (int) ($data['image_size'] ?? 60);
$image_border_radius = (int) ($data['image_border_radius'] ?? 4);
$show_product_image  = $data['show_product_image'] ?? true;
$show_rating_stars   = $data['show_rating_stars'] ?? true;

// Resolve render data (order-aware) so the element reflects the selected order
// in preview, or coherent sample products when no order is selected. The
// resolver always returns products (real WC_Product objects or sample objects).
$raw_render_data = isset($render_data) && is_array($render_data)
    ? $render_data
    : ($args['render_data'] ?? []);

$email_id = '';
if (isset($args['template']) && is_object($args['template']) && method_exists($args['template'], 'get_name')) {
    $email_id = (string) $args['template']->get_name();
}

$resolved   = \YayRev\Integrations\YayMail\RenderDataResolver::resolve($email_id, $raw_render_data);
$products   = $resolved['products'] ?? [];
$review_url = $resolved['review_url'] ?? '#';
$order      = !empty($resolved['rating_links']) ? $resolved['order'] : null;
$email_template = $show_rating_stars
    ? new \YayRev\Services\EmailTemplate(yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class))
    : null;

// Build wrapper style (section background + padding)
$wrapper_style = sprintf(
    'padding: %dpx %dpx %dpx %dpx; background-color: %s;',
    (int) ($padding['top'] ?? 15),
    (int) ($padding['right'] ?? 15),
    (int) ($padding['bottom'] ?? 15),
    (int) ($padding['left'] ?? 15),
    esc_attr($background_color)
);

// Card container style (card background + border)
$card_style = sprintf(
    'margin: 10px 0; border: 1px solid %s; border-radius: %dpx; overflow: hidden; background-color: %s;',
    esc_attr($card_border_color),
    $card_border_radius,
    esc_attr($card_background_color)
);

// Image style
$image_style = sprintf(
    'width: %dpx; height: %dpx; border-radius: %dpx; object-fit: cover;',
    $image_size,
    $image_size,
    $image_border_radius
);

?>
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="<?php echo esc_attr($wrapper_style); ?>">
    <?php foreach ($products as $product) :
        // Handle both WC_Product objects and sample objects
        if ($product instanceof \WC_Product) {
            $product_name = $product->get_name();
            $product_image = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
            if (!$product_image && function_exists('wc_placeholder_img_src')) {
                $product_image = wc_placeholder_img_src('thumbnail');
            }
        } else {
            $product_name = $product->name ?? '';
            $product_image = $product->image ?? '';
        }
        ?>
        <tr>
            <td>
                <table border="0" cellpadding="0" cellspacing="0" width="100%" style="<?php echo esc_attr($card_style); ?>">
                    <tr>
                        <?php if ($show_product_image && $product_image) : ?>
                        <td width="<?php echo $image_size + 30; ?>" style="padding: 15px;">
                            <img src="<?php echo esc_url($product_image); ?>"
                                 alt="<?php echo esc_attr($product_name); ?>"
                                 style="<?php echo esc_attr($image_style); ?>" />
                        </td>
                        <?php endif; ?>
                        <td style="padding: 15px <?php echo $show_product_image && $product_image ? '15px 15px 0' : '15px'; ?>; text-align: left;">
                            <p style="margin: 0 0 8px; font-weight: 600; color: <?php echo esc_attr($product_name_color); ?>;">
                                <?php echo esc_html($product_name); ?>
                            </p>
                            <?php $card_star_links = ($email_template && $order && $product instanceof \WC_Product) ? $email_template->get_rating_star_links($product, $order) : ''; ?>
                            <?php if ($card_star_links !== '') : ?>
                                <?php echo $card_star_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in EmailTemplate. ?>
                            <?php elseif ($email_template) : ?>
                                <p style="margin: 0 0 8px;"><?php echo $email_template->get_star_icons(5); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static star markup. ?></p>
                            <?php endif; ?>
                            <?php $card_review_url = ($order && $product instanceof \WC_Product) ? yayrev_container()->get(\YayRev\Services\RatingLinkService::class)->write_url($product, $order) : $review_url; ?>
                            <a href="<?php echo esc_url($card_review_url); ?>"
                               style="color: <?php echo esc_attr($link_color); ?>; text-decoration: none; font-size: 14px;">
                                <?php echo esc_html($link_text); ?> &rarr;
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
