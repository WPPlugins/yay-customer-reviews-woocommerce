<?php
/**
 * YayMail Review Request Email Template
 *
 * This template is used by YayMail for rendering review request emails.
 * Variables are passed from YayMailBridge via render_data.
 *
 * @var string $customer_name Customer first name
 * @var int $order_id WC order number
 * @var WC_Order|null $order Order object
 * @var array $products Array of WC_Product objects
 * @var string $review_url URL to leave review
 * @var string $unsubscribe_url Unsubscribe link
 * @var string $store_name Site name
 * @var string $product_name Comma-separated product names
 * @var string $rule_id Automation rule ID
 */

defined('ABSPATH') || exit;

// This template is intentionally minimal as YayMail handles
// the actual template rendering via its drag-and-drop editor.
// This file exists primarily to satisfy YayMail's template path requirement.
//
// All email content is defined in:
// - ReviewRequestEmail::get_default_elements() for initial template
// - YayMail editor for user customizations
// - YayMail shortcodes for dynamic content

// Fallback content if YayMail fails to render
if (!defined('YAYMAIL_RENDERING')) {
    // Output basic fallback HTML
    ?>
    <div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color: #333; text-align: center;">
            <?php esc_html_e('How was your purchase?', 'yay-customer-reviews-woocommerce'); ?>
        </h2>

        <p style="color: #555; line-height: 1.6;">
            <?php
            printf(
                /* translators: %s: Customer name */
                esc_html__('Hi %s,', 'yay-customer-reviews-woocommerce'),
                esc_html($customer_name ?? __('there', 'yay-customer-reviews-woocommerce'))
            );
            ?>
        </p>

        <p style="color: #555; line-height: 1.6;">
            <?php esc_html_e("We'd love to hear your thoughts on your recent purchase. Your feedback helps us improve!", 'yay-customer-reviews-woocommerce'); ?>
        </p>

        <?php if (!empty($review_url)) : ?>
        <p style="text-align: center; margin: 30px 0;">
            <a href="<?php echo esc_url($review_url); ?>"
               style="display: inline-block; padding: 12px 30px; background-color: #3858e9; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600;">
                <?php esc_html_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </p>
        <?php endif; ?>

        <?php if (!empty($unsubscribe_url)) : ?>
        <p style="text-align: center; font-size: 12px; color: #999; margin-top: 30px;">
            <a href="<?php echo esc_url($unsubscribe_url); ?>" style="color: #999;">
                <?php esc_html_e('Unsubscribe from review requests', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </p>
        <?php endif; ?>
    </div>
    <?php
}
