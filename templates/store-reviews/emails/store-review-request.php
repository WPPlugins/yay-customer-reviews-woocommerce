<?php
/**
 * Store Review Request Email Template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/store-reviews/emails/store-review-request.php
 *
 * @var WC_Order|null $order Order object (null in admin preview / test send)
 * @var string $customer_name Customer first name
 * @var string $store_name Store/vendor name
 * @var string $order_number Order number for display
 * @var string $order_date Localized order date
 * @var string $review_url URL to leave review
 * @var int $vendor_id Vendor ID (0 for main store)
 * @var string $unsubscribe_url Unsubscribe URL
 * @var string $custom_body Admin-configured body (already placeholder-replaced, kses'd, nl2br'd); empty = use defaults below
 */

defined('ABSPATH') || exit;
?>

<div style="margin: 0 0 30px; color: #333; line-height: 1.6; text-align: center;">
    <?php if (!empty($custom_body)) : ?>
        <div style="font-size: 16px; color: #555;">
            <?php echo $custom_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized with wp_kses_post() in build_email() ?>
        </div>
    <?php else : ?>
        <p style="font-size: 18px; margin: 0 0 15px;">
            <?php
            printf(
                /* translators: %s is customer name */
                esc_html__('Hi %s,', 'yay-customer-reviews-woocommerce'),
                esc_html($customer_name)
            );
            ?>
        </p>

        <p style="font-size: 16px; margin: 0 0 15px; color: #555;">
            <?php esc_html_e('Thank you for your recent order! We hope everything arrived safely and met your expectations.', 'yay-customer-reviews-woocommerce'); ?>
        </p>

        <p style="font-size: 16px; margin: 0 0 25px; color: #555;">
            <?php esc_html_e('We would love to hear about your shopping experience. Your feedback helps us improve and helps other customers make informed decisions.', 'yay-customer-reviews-woocommerce'); ?>
        </p>
    <?php endif; ?>
</div>

<!-- Star rating visual -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 25px 0; text-align: center;">
    <tr>
        <td align="center">
            <p style="margin: 0 0 15px; font-size: 14px; color: #666;">
                <?php esc_html_e('How would you rate your experience?', 'yay-customer-reviews-woocommerce'); ?>
            </p>
            <div style="font-size: 36px; letter-spacing: 8px; color: #fbbf24;">
                &#9733;&#9733;&#9733;&#9733;&#9733;
            </div>
        </td>
    </tr>
</table>

<!-- CTA Button -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 30px 0;">
    <tr>
        <td align="center">
            <a href="<?php echo esc_url($review_url); ?>"
               style="display: inline-block; background-color: #2563eb; color: #ffffff; padding: 16px 40px; border-radius: 8px; text-decoration: none; font-size: 16px; font-weight: 600; mso-padding-alt: 0;">
                <!--[if mso]>
                <i style="letter-spacing: 40px; mso-font-width: -100%; mso-text-raise: 30pt;">&nbsp;</i>
                <![endif]-->
                <span style="mso-text-raise: 15pt;">
                    <?php esc_html_e('Share Your Experience', 'yay-customer-reviews-woocommerce'); ?>
                </span>
                <!--[if mso]>
                <i style="letter-spacing: 40px; mso-font-width: -100%;">&nbsp;</i>
                <![endif]-->
            </a>
        </td>
    </tr>
</table>

<!-- Order Summary -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 30px 0; background-color: #f9fafb; border-radius: 8px;">
    <tr>
        <td style="padding: 20px;">
            <p style="font-size: 14px; color: #6b7280; margin: 0 0 10px;">
                <strong><?php esc_html_e('Order Reference:', 'yay-customer-reviews-woocommerce'); ?></strong>
                #<?php echo esc_html($order_number); ?>
            </p>
            <p style="font-size: 14px; color: #6b7280; margin: 0 0 10px;">
                <strong><?php esc_html_e('Order Date:', 'yay-customer-reviews-woocommerce'); ?></strong>
                <?php echo esc_html($order_date); ?>
            </p>
            <?php if ($vendor_id > 0) : ?>
                <p style="font-size: 14px; color: #6b7280; margin: 0;">
                    <strong><?php esc_html_e('Store:', 'yay-customer-reviews-woocommerce'); ?></strong>
                    <?php echo esc_html($store_name); ?>
                </p>
            <?php endif; ?>
        </td>
    </tr>
</table>

<p style="margin: 30px 0 0; font-size: 14px; color: #9ca3af; text-align: center;">
    <?php esc_html_e('It only takes a minute and means a lot to us!', 'yay-customer-reviews-woocommerce'); ?>
</p>

<?php if (!empty($unsubscribe_url)) : ?>
<p style="margin: 30px 0 0; font-size: 12px; color: #9ca3af; text-align: center;">
    <?php esc_html_e("Don't want to receive these emails?", 'yay-customer-reviews-woocommerce'); ?>
    <a href="<?php echo esc_url($unsubscribe_url); ?>" style="color: #6b7280;">
        <?php esc_html_e('Unsubscribe', 'yay-customer-reviews-woocommerce'); ?>
    </a>
</p>
<?php endif; ?>
