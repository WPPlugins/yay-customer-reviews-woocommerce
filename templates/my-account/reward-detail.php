<?php
/**
 * My Account - Reward Detail
 *
 * @var array $reward Formatted reward detail data (see MyAccountService::get_customer_reward_detail())
 */

defined('ABSPATH') || exit;
?>

<div class="yayrev-my-rewards yayrev-my-rewards--detail">
    <a href="<?php echo esc_url(\YayRev\Support\MyAccountEndpoints::url(\YayRev\Support\MyAccountEndpoints::REWARDS)); ?>" class="yayrev-reward-detail__back">
        <?php
        /* translators: %s is the merchant-configured name of the My Account rewards tab. */
        echo esc_html(sprintf(
            __('Back to %s', 'yay-customer-reviews-woocommerce'),
            \YayRev\Support\MyAccountEndpoints::label(\YayRev\Support\MyAccountEndpoints::REWARDS)
        ));
        ?>
    </a>

    <?php if (!empty($reward['product']['name'])) : ?>
        <div class="yayrev-reward-earned-card">
            <?php if (!empty($reward['product']['image'])) : ?>
                <div class="yayrev-reward-earned-card__thumb">
                    <img src="<?php echo esc_url($reward['product']['image']); ?>" alt="<?php echo esc_attr($reward['product']['name']); ?>">
                </div>
            <?php endif; ?>
            <div class="yayrev-reward-earned-card__info">
                <span class="yayrev-reward-earned-card__label"><?php esc_html_e('Earned for reviewing', 'yay-customer-reviews-woocommerce'); ?></span>
                <span class="yayrev-reward-earned-card__product-name"><?php echo esc_html($reward['product']['name']); ?></span>
            </div>
            <?php if (!empty($reward['review_url'])) : ?>
                <a href="<?php echo esc_url($reward['review_url']); ?>" class="yayrev-single-review-page__btn yayrev-single-review-page__btn--primary">
                    <?php esc_html_e('View review', 'yay-customer-reviews-woocommerce'); ?>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="yayrev-reward-detail-card">
        <div class="yayrev-reward-detail-card__header">
            <h2 class="yayrev-reward-detail-card__title"><?php echo esc_html($reward['reward_name']); ?></h2>
            <span class="yayrev-reward-detail-card__date"><?php echo esc_html($reward['date_formatted']); ?></span>
        </div>

        <div class="yayrev-reward-detail-card__badge">
            <?php yayrev_get_template('components/reward-badge.php', ['reward' => $reward['reward']]); ?>
        </div>

        <?php if (!empty($reward['terms'])) : ?>
            <div class="yayrev-reward-detail__section">
                <h3 class="yayrev-reward-detail__section-title"><?php esc_html_e('Coupon Terms', 'yay-customer-reviews-woocommerce'); ?></h3>
                <ul class="yayrev-reward-detail__terms-list">
                    <?php if (!empty($reward['terms']['minimum_spend'])) : ?>
                        <li>
                            <?php
                            printf(
                                /* translators: %s: formatted minimum spend amount */
                                esc_html__('Minimum spend: %s', 'yay-customer-reviews-woocommerce'),
                                wp_kses_post($reward['terms']['minimum_spend'])
                            );
                            ?>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($reward['terms']['individual_use'])) : ?>
                        <li><?php esc_html_e("Can't be combined with other coupons", 'yay-customer-reviews-woocommerce'); ?></li>
                    <?php endif; ?>
                    <?php if (!empty($reward['terms']['exclude_sale_items'])) : ?>
                        <li><?php esc_html_e('Excludes sale items', 'yay-customer-reviews-woocommerce'); ?></li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($reward['redemption'])) : ?>
            <div class="yayrev-reward-detail__section yayrev-reward-detail__redemption">
                <span class="yayrev-reward-detail__redemption-label"><?php esc_html_e('Redemptions', 'yay-customer-reviews-woocommerce'); ?></span>
                <span class="yayrev-reward-detail__redemption-value">
                    <?php
                    if ($reward['redemption']['limit'] !== null) {
                        printf(
                            /* translators: 1: times redeemed so far, 2: total redemption limit */
                            esc_html__('%1$d of %2$d', 'yay-customer-reviews-woocommerce'),
                            $reward['redemption']['count'],
                            $reward['redemption']['limit']
                        );
                    } else {
                        printf(
                            /* translators: %d: times redeemed so far */
                            esc_html__('%d (unlimited)', 'yay-customer-reviews-woocommerce'),
                            $reward['redemption']['count']
                        );
                    }
                    ?>
                </span>
            </div>
        <?php endif; ?>
    </div>
</div>
