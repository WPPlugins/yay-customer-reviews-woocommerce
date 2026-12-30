<?php
/**
 * Review Request Email Template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/emails/review-request.php
 *
 * @var string $customer_name Customer first name
 * @var WC_Order $order Order object
 * @var array $products Array of WC_Product objects
 * @var array $review_lines One line per product or per option bought: product, shown (option), item_id (0 for a product line), url
 * @var string $review_url URL to leave review
 * @var string $unsubscribe_url Unsubscribe URL
 * @var array $placeholders Placeholder values for replacement
 * @var array|null $email_template_content Custom template content (subject, heading, body)
 */

defined('ABSPATH') || exit;

$template = new \YayRev\Services\EmailTemplate($this->settings ?? new \YayRev\Repositories\SettingsRepository());

$store_name = get_bloginfo('name') ?: 'Your Store';
// Get custom body or use default
$email_body = $email_template_content['body'] ?? '';
if (!empty($email_body)) {
    // Replace placeholders in body
    $email_body = $template->replace_placeholders($email_body, $placeholders ?? []);
}
?>

<?php if (!empty($email_body)) : ?>
 <div style="margin: 0 0 20px; color: #333; line-height: 1.6; text-align: center;">
    <?php echo nl2br(wp_kses_post($email_body)); ?>
</div>
<?php endif; ?>

<!-- Star rating prompt -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 25px 0; text-align: center;">
    <tr>
        <td align="center">
            <p style="margin: 0 0 10px; font-size: 14px; color: #666; text-align: center;">
                <?php esc_html_e('How would you rate your purchase?', 'yay-customer-reviews-woocommerce'); ?>
            </p>
            <div style="font-size: 32px; letter-spacing: 4px;">
                <?php
                $first_product = count($products) === 1 ? reset($products) : null;
                $top_star_links = ($first_product instanceof \WC_Product && $order instanceof \WC_Order)
                    ? $template->get_rating_star_links($first_product, $order, '#f59e0b', 32)
                    : '';
                ?>
                <?php if ($top_star_links !== '') : ?>
                    <table border="0" cellpadding="0" cellspacing="0" role="presentation" align="center"><tr><td>
                        <?php echo $top_star_links; ?>
                    </td></tr></table>
                <?php else : ?>
                    <?php echo $template->get_star_icons(5); ?>
                <?php endif; ?>
            </div>
        </td>
    </tr>
</table>

<!-- Products to review -->
<p style="margin: 0 0 15px; font-weight: 600; color: #333; text-align: center;">
    <?php esc_html_e('Products from your order:', 'yay-customer-reviews-woocommerce'); ?>
</p>

<?php if (!empty($review_lines)) : ?>
    <?php foreach ($review_lines as $review_line) : ?>
        <?php echo $template->get_product_card($review_line['product'], $review_line['url'], empty($review_line['item_id']) && $order instanceof \WC_Order ? $order : null, $review_line['shown']); ?>
    <?php endforeach; ?>
<?php else : ?>
<?php foreach ($products as $product) : 
    $product_row_review_url = $order instanceof \WC_Order ? yayrev_container()->get(\YayRev\Services\RatingLinkService::class)->write_url($product, $order) : get_permalink($product->get_id()) . '#reviews';
    ?>
    <?php echo $template->get_product_card($product, $product_row_review_url, $order instanceof \WC_Order ? $order : null); ?>
<?php endforeach; ?>
<?php endif; ?>

<!-- CTA Button -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 30px 0;">
    <tr>
        <td align="center">
            <?php echo $template->get_button(__('Write a Review', 'yay-customer-reviews-woocommerce'), $review_url); ?>
        </td>
    </tr>
</table>

<p style="margin: 30px 0 0; font-size: 14px; color: #666; text-align: center;">
    <?php esc_html_e('It only takes a minute and means a lot to us!', 'yay-customer-reviews-woocommerce'); ?>
</p>
