<?php
/**
 * Reward Badge (shared partial)
 *
 * Renders a single reward's icon/type/code-or-link/amount/status/expiry.
 * Used by the Reviews tab and the Rewards tab
 *
 * @var array $reward Formatted reward data (see MyAccountService::format_reward_claim()).
 *                     $reward['detail_url'], when non-empty, renders a "View
 *                     details" link - opt-in, set only by the reviews-card
 *                     path (format_review()), never by format_reward_claim()
 *                     itself, so the Rewards tab's own rows/detail page
 *                     (which already link elsewhere) stay unlinked here.
 */

defined('ABSPATH') || exit;

if (empty($reward)) {
    return;
}

$reward_status = $reward['status'];
$reward_type = $reward['reward_type'] ?? 'personal';
$is_referral = $reward_type === 'referral';
$reward_icons = [
    'pending' => '⏳',
    'sent' => '🎁',
    'used' => '✓',
    'expired' => '⏰',
    'cancelled' => '✗',
];
$reward_icon = $reward_icons[$reward_status] ?? '🎁';
$reward_type_labels = [
    'personal' => __('Personal reward', 'yay-customer-reviews-woocommerce'),
    'referral' => __('Referral reward', 'yay-customer-reviews-woocommerce'),
];
?>
<div class="yayrev-my-review__reward yayrev-reward--<?php echo esc_attr($reward_status); ?> yayrev-reward-type--<?php echo esc_attr($reward_type); ?>">
    <span class="yayrev-my-review__reward-icon"><?php echo $reward_icon; ?></span>
    <div class="yayrev-my-review__reward-info">
        <span class="yayrev-my-review__reward-type"><?php echo esc_html($reward_type_labels[$reward_type] ?? $reward_type_labels['personal']); ?></span>
        <?php if ($is_referral && $reward['referral_link'] !== '') : ?>
            <span class="yayrev-my-review__reward-code yayrev-my-review__reward-link"><?php echo esc_html($reward['referral_link']); ?></span>
        <?php elseif (!$is_referral && $reward['coupon_code'] !== '') : ?>
            <span class="yayrev-my-review__reward-code"><?php echo esc_html($reward['coupon_code']); ?></span>
        <?php endif; ?>
        <?php 
        // No code/link at all here means MyAccountService::hide_code_if_unusable()
        // blanked it: claim pending/cancelled, or its coupon deleted/trashed,
        // The status pill and message below still explain why. Never render a code/link that would fail if used. ?>
        <span class="yayrev-my-review__reward-amount">
            <?php
            if ($reward['type'] === 'percent') {
                printf('%s%% off', esc_html($reward['amount']));
            } else {
                echo wp_kses_post(wc_price($reward['amount'])) . ' ' . esc_html__('off', 'yay-customer-reviews-woocommerce');
            }
            ?>
        </span>
        <span class="yayrev-my-review__reward-status yayrev-reward-status--<?php echo esc_attr($reward_status); ?>">
            <?php echo esc_html($reward['status_label']); ?>
        </span>
        <?php if ($reward_status === 'sent' && $reward['expires_at']) : ?>
            <span class="yayrev-my-review__reward-expires">
                <?php
                printf(
                    esc_html__('Expires: %s', 'yay-customer-reviews-woocommerce'),
                    date_i18n(get_option('date_format'), strtotime($reward['expires_at']))
                );
                ?>
            </span>
        <?php elseif ($reward_status === 'pending') : ?>
            <span class="yayrev-my-review__reward-expires">
                <?php esc_html_e('Your reward is being processed', 'yay-customer-reviews-woocommerce'); ?>
            </span>
        <?php elseif ($reward_status === 'expired') : ?>
            <span class="yayrev-my-review__reward-expires">
                <?php esc_html_e('This coupon has expired', 'yay-customer-reviews-woocommerce'); ?>
            </span>
        <?php elseif ($reward_status === 'used') : ?>
            <span class="yayrev-my-review__reward-expires">
                <?php esc_html_e('You have already used this coupon', 'yay-customer-reviews-woocommerce'); ?>
            </span>
        <?php endif; ?>
        <?php if (!empty($reward['detail_url'])) : ?>
            <a href="<?php echo esc_url($reward['detail_url']); ?>" class="yayrev-my-review__reward-detail-link">
                <?php esc_html_e('View details', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        <?php endif; ?>
    </div>
</div>
