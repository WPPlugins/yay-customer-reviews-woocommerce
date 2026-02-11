<?php
/**
 * YayMail Reward Email Template
 *
 * This template is used by YayMail for rendering reward emails (Premium).
 * Variables are passed from YayMailBridge via render_data.
 *
 * @var string $customer_name Customer first name
 * @var string $reward_amount Discount amount (e.g., "10%" or "$5")
 * @var string $reward_code Coupon code
 * @var string $reward_expiry Expiration date
 * @var string $store_name Site name
 * @var string $reviewed_product_name Name of reviewed product
 * @var string $reward_id Reward item ID
 * @var string $shop_url Shop page URL
 */

defined('ABSPATH') || exit;

// This template is intentionally minimal as YayMail handles
// the actual template rendering via its drag-and-drop editor.
// This file exists primarily to satisfy YayMail's template path requirement.
//
// All email content is defined in:
// - RewardEmail::get_default_elements() for initial template
// - YayMail editor for user customizations
// - YayMail shortcodes for dynamic content

// Fallback content if YayMail fails to render
if (!defined('YAYMAIL_RENDERING')) {
    $shop_url = $shop_url ?? (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop'));
    ?>
    <div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color: #333; text-align: center;">
            <?php esc_html_e('Thank you for your review!', 'yay-customer-reviews-woocommerce'); ?>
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
            <?php esc_html_e('Thank you for taking the time to share your feedback! As a token of our appreciation, here is a special reward for your next purchase:', 'yay-customer-reviews-woocommerce'); ?>
        </p>

        <?php if (!empty($reward_code)) : ?>
        <div style="background: #f8f9fa; border-radius: 8px; padding: 25px; text-align: center; margin: 25px 0;">
            <p style="margin: 0 0 10px; font-size: 14px; color: #666;">
                <?php esc_html_e('Your coupon code:', 'yay-customer-reviews-woocommerce'); ?>
            </p>
            <p style="margin: 0 0 10px; font-size: 28px; font-weight: bold; color: #2ecc71; letter-spacing: 2px;">
                <?php echo esc_html($reward_code); ?>
            </p>
            <?php if (!empty($reward_amount)) : ?>
            <p style="margin: 0; font-size: 16px; color: #333;">
                <?php
                printf(
                    /* translators: %s: Reward amount */
                    esc_html__('Save %s on your next purchase', 'yay-customer-reviews-woocommerce'),
                    esc_html($reward_amount)
                );
                ?>
            </p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($reward_expiry)) : ?>
        <p style="text-align: center; font-size: 12px; color: #999; margin: 0 0 20px;">
            <?php
            printf(
                /* translators: %s: Expiry date */
                esc_html__('Valid until: %s', 'yay-customer-reviews-woocommerce'),
                esc_html($reward_expiry)
            );
            ?>
        </p>
        <?php endif; ?>

        <p style="text-align: center; margin: 30px 0;">
            <a href="<?php echo esc_url($shop_url); ?>"
               style="display: inline-block; padding: 14px 32px; background-color: #2ecc71; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: 600;">
                <?php esc_html_e('Shop Now', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </p>
    </div>
    <?php
}
