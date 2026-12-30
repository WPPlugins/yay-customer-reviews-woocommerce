<?php
/**
 * My Account - Rewards
 *
 * Shows the current customer's reward claims on the account page.
 *
 * @var array $rewards Array of formatted reward-claim data (see MyAccountService::get_customer_rewards())
 * @var int   $total   Total number of reward claims
 * @var bool  $has_more Whether there are more rewards to load
 * @var int   $current_page Current page number
 */

defined('ABSPATH') || exit;

// Guarded: this template can be included more than once per request
// (e.g. another plugin also fires this My Account endpoint action).
if (!function_exists('yayrev_render_my_account_reward')) {
    /**
     * Render a single reward list row
     */
    function yayrev_render_my_account_reward(array $reward_row): void {
        ?>
        <div class="yayrev-my-reward" data-reward-id="<?php echo esc_attr($reward_row['id']); ?>">
            <div class="yayrev-my-reward__product">
                <?php if (!empty($reward_row['product']['image'])) : ?>
                    <span class="yayrev-my-reward__image">
                        <img src="<?php echo esc_url($reward_row['product']['image']); ?>" alt="<?php echo esc_attr($reward_row['product']['name']); ?>">
                    </span>
                <?php endif; ?>

                <div class="yayrev-my-reward__product-info">
                    <span class="yayrev-my-reward__name"><?php echo esc_html($reward_row['reward_name']); ?></span>
                    <span class="yayrev-my-reward__earned-for">
                        <?php
                        printf(
                            /* translators: %s: product name */
                            esc_html__('Earned for reviewing %s', 'yay-customer-reviews-woocommerce'),
                            esc_html($reward_row['product']['name'])
                        );
                        ?>
                    </span>
                </div>
            </div>

            <?php yayrev_get_template('components/reward-badge.php', ['reward' => $reward_row['reward']]); ?>

            <a href="<?php echo esc_url($reward_row['detail_url']); ?>" class="yayrev-my-reward__view">
                <?php esc_html_e('View details', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </div>
        <?php
    }
}
?>

<div class="yayrev-my-rewards" data-page="<?php echo esc_attr($current_page); ?>">
    <h2><?php echo esc_html(\YayRev\Support\MyAccountEndpoints::label(\YayRev\Support\MyAccountEndpoints::REWARDS)); ?></h2>

    <?php if (empty($rewards)) : ?>
        <?php
        yayrev_empty_state([
            'icon'         => 'gift',
            'title'        => __('No rewards yet', 'yay-customer-reviews-woocommerce'),
            'text'         => __('Rewards you earn for reviewing your purchases will show up here.', 'yay-customer-reviews-woocommerce'),
            'action_label' => __('Start Shopping', 'yay-customer-reviews-woocommerce'),
            'action_url'   => wc_get_page_permalink('shop'),
            'extra_class'  => 'yayrev-my-rewards__empty',
        ]);
        ?>
    <?php else : ?>
        <p class="yayrev-my-rewards__count">
            <?php
            printf(
                esc_html(_n('You have earned %d reward', 'You have earned %d rewards', $total, 'yay-customer-reviews-woocommerce')),
                $total
            );
            ?>
        </p>

        <div class="yayrev-my-rewards__list" id="yayrev-rewards-list">
            <?php foreach ($rewards as $reward_row) : ?>
                <?php yayrev_render_my_account_reward($reward_row); ?>
            <?php endforeach; ?>
        </div>

        <?php if ($has_more) : ?>
            <div class="yayrev-my-rewards__load-more">
                <button type="button" class="button wp-block-button__link" id="yayrev-rewards-load-more" data-page="<?php echo esc_attr($current_page); ?>">
                    <?php esc_html_e('Load More', 'yay-customer-reviews-woocommerce'); ?>
                </button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
