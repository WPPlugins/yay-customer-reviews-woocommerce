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
                <?php echo $template->get_star_icons(5); ?>
            </div>
        </td>
    </tr>
</table>

<!-- Products to review -->
<p style="margin: 0 0 15px; font-weight: 600; color: #333; text-align: center;">
    <?php esc_html_e('Products from your order:', 'yay-customer-reviews-woocommerce'); ?>
</p>

<?php foreach ($products as $product) : 
    $product_row_review_url = get_permalink($product->get_id()) . '#reviews';
    ?>
    <?php echo $template->get_product_card($product, $product_row_review_url); ?>
<?php endforeach; ?>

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
