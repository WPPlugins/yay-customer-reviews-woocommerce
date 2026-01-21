<?php
/**
 * My Account - Reviews
 *
 * Shows customer's reviews on the account page.
 *
 * @var array $reviews Array of review data
 * @var int   $total   Total number of reviews
 * @var bool  $has_more Whether there are more reviews to load
 * @var int   $current_page Current page number
 */

defined('ABSPATH') || exit;
?>

<div class="yayrev-my-reviews" data-page="<?php echo esc_attr($current_page); ?>">
    <h2><?php esc_html_e('My Reviews', 'yay-customer-reviews-woocommerce'); ?></h2>

    <?php if (empty($reviews)) : ?>
        <div class="yayrev-my-reviews__empty">
            <p><?php esc_html_e("You haven't written any reviews yet.", 'yay-customer-reviews-woocommerce'); ?></p>
            <a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>" class="button">
                <?php esc_html_e('Start Shopping', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </div>
    <?php else : ?>
        <p class="yayrev-my-reviews__count">
            <?php
            printf(
                esc_html(_n('You have written %d review', 'You have written %d reviews', $total, 'yay-customer-reviews-woocommerce')),
                $total
            );
            ?>
        </p>

        <div class="yayrev-my-reviews__list" id="yayrev-reviews-list">
            <?php foreach ($reviews as $review) : ?>
                <?php yayrev_render_my_account_review($review); ?>
            <?php endforeach; ?>
        </div>

        <?php if ($has_more) : ?>
            <div class="yayrev-my-reviews__load-more">
                <button type="button" class="button wp-block-button__link" id="yayrev-load-more" data-page="<?php echo esc_attr($current_page); ?>">
                    <?php esc_html_e('Load More', 'yay-customer-reviews-woocommerce'); ?>
                </button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
/**
 * Render a single review item
 */
function yayrev_render_my_account_review(array $review): void {
    $status_classes = [
        'approved' => 'yayrev-status--approved',
        'pending' => 'yayrev-status--pending',
        'spam' => 'yayrev-status--spam',
    ];
    $status_class = $status_classes[$review['status']] ?? '';
    ?>
    <div class="yayrev-my-review" data-review-id="<?php echo esc_attr($review['id']); ?>">
        <div class="yayrev-my-review__product">
            <?php if (!empty($review['product']['image'])) : ?>
                <a href="<?php echo esc_url($review['product']['permalink']); ?>" class="yayrev-my-review__image">
                    <img src="<?php echo esc_url($review['product']['image']); ?>" alt="<?php echo esc_attr($review['product']['name']); ?>">
                </a>
            <?php endif; ?>

            <div class="yayrev-my-review__product-info">
                <a href="<?php echo esc_url($review['product']['permalink']); ?>" class="yayrev-my-review__product-name">
                    <?php echo esc_html($review['product']['name']); ?>
                </a>

                <div class="yayrev-my-review__rating">
                    <?php if (!empty($review['rating_html'])) : ?>
                        <?php echo $review['rating_html']; ?>
                    <?php else : ?>
                        <?php for ($i = 1; $i <= 5; $i++) : ?>
                            <span class="star <?php echo $i <= $review['rating'] ? 'star--filled' : ''; ?>">★</span>
                        <?php endfor; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Display Mode -->
        <div class="yayrev-my-review__content yayrev-my-review__display">
            <?php if (!empty($review['title'])) : ?>
                <h4 class="yayrev-my-review__title"><?php echo esc_html($review['title']); ?></h4>
            <?php endif; ?>

            <p class="yayrev-my-review__text"><?php echo wp_kses_post($review['content']); ?></p>
        </div>

        <!-- Edit Mode (hidden by default) -->
        <?php if ($review['can_edit']) :
            $rt = $review['rating_type'];
            $levels = $rt['levels'] ?? 5;
            $current_level = $rt['current_level'] ?? $review['rating'];
            $icons = $rt['icons'] ?? [];
            $labels = $rt['labels'] ?? [];
        ?>
            <div class="yayrev-my-review__edit-form" style="display: none;" data-rating-type="<?php echo esc_attr(wp_json_encode($rt)); ?>">
                <div class="yayrev-edit-rating">
                    <label><?php esc_html_e('Rating', 'yay-customer-reviews-woocommerce'); ?></label>
                    <div class="yayrev-edit-stars yayrev-edit-stars--<?php echo esc_attr($rt['display_mode'] ?? 'progressive'); ?>" data-rating="<?php echo esc_attr($current_level); ?>" data-levels="<?php echo esc_attr($levels); ?>">
                        <?php for ($i = 1; $i <= $levels; $i++) :
                            $icon = $icons[$i] ?? '★';
                            $label = $labels[$i] ?? '';
                            $is_active = false;
                            $display_mode = $rt['display_mode'] ?? 'progressive';
                            if ( $display_mode === 'single' && $i === $current_level ) {
                                $is_active = true;
                            }
                            if ( $display_mode === 'progressive' && $i <= $current_level ) {
                                $is_active = true;
                            }
                        ?>
                            <span class="yayrev-edit-star <?php echo $is_active ? 'active' : ''; ?>" data-value="<?php echo $i; ?>" title="<?php echo esc_attr($label); ?>"><?php echo esc_html($icon); ?></span>
                        <?php endfor; ?>
                    </div>
                    <input type="hidden" name="rating" value="<?php echo esc_attr($review['rating']); ?>">
                    <input type="hidden" name="rating_level" value="<?php echo esc_attr($current_level); ?>">
                </div>
                <div class="yayrev-edit-content">
                    <label for="yayrev-edit-content-<?php echo esc_attr($review['id']); ?>"><?php esc_html_e('Review', 'yay-customer-reviews-woocommerce'); ?></label>
                    <textarea
                        id="yayrev-edit-content-<?php echo esc_attr($review['id']); ?>"
                        name="content"
                        rows="4"
                    ><?php echo esc_textarea($review['content']); ?></textarea>
                </div>
                <div class="yayrev-edit-actions">
                    <button type="button" class="button yayrev-edit-cancel"><?php esc_html_e('Cancel', 'yay-customer-reviews-woocommerce'); ?></button>
                    <button type="button" class="button button-primary yayrev-edit-save"><?php esc_html_e('Save Changes', 'yay-customer-reviews-woocommerce'); ?></button>
                </div>
            </div>
        <?php endif; ?>

        <div class="yayrev-my-review__meta">
            <span class="yayrev-my-review__date">
                <?php echo esc_html($review['date_formatted']); ?>
            </span>

            <span class="yayrev-my-review__status <?php echo esc_attr($status_class); ?>">
                <?php
                $status_labels = [
                    'approved' => __('Published', 'yay-customer-reviews-woocommerce'),
                    'pending' => __('Pending Approval', 'yay-customer-reviews-woocommerce'),
                    'spam' => __('Spam', 'yay-customer-reviews-woocommerce'),
                ];
                echo esc_html($status_labels[$review['status']] ?? $review['status']);
                ?>
            </span>

            <?php if ($review['can_edit']) : ?>
                <button type="button" class="yayrev-my-review__edit-btn">
                    <?php esc_html_e('Edit', 'yay-customer-reviews-woocommerce'); ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if (!empty($review['store_reply'])) : ?>
            <div class="yayrev-my-review__reply">
                <strong><?php echo esc_html($review['store_reply']['author']); ?>:</strong>
                <p><?php echo wp_kses_post($review['store_reply']['content']); ?></p>
                <span class="yayrev-my-review__reply-date"><?php echo esc_html($review['store_reply']['date_formatted']); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($review['reward'])) :
            $reward_status = $review['reward']['status'];
            $reward_icons = [
                'pending' => '⏳',
                'sent' => '🎁',
                'used' => '✓',
                'expired' => '⏰',
                'cancelled' => '✗',
            ];
            $reward_icon = $reward_icons[$reward_status] ?? '🎁';
        ?>
            <div class="yayrev-my-review__reward yayrev-reward--<?php echo esc_attr($reward_status); ?>">
                <span class="yayrev-my-review__reward-icon"><?php echo $reward_icon; ?></span>
                <div class="yayrev-my-review__reward-info">
                    <span class="yayrev-my-review__reward-code"><?php echo esc_html($review['reward']['coupon_code']); ?></span>
                    <span class="yayrev-my-review__reward-amount">
                        <?php
                        if ($review['reward']['type'] === 'percent') {
                            printf('%s%% off', esc_html($review['reward']['amount']));
                        } else {
                            echo wp_kses_post(wc_price($review['reward']['amount'])) . ' ' . esc_html__('off', 'yay-customer-reviews-woocommerce');
                        }
                        ?>
                    </span>
                    <span class="yayrev-my-review__reward-status yayrev-reward-status--<?php echo esc_attr($reward_status); ?>">
                        <?php echo esc_html($review['reward']['status_label']); ?>
                    </span>
                    <?php if ($reward_status === 'sent' && $review['reward']['expires_at']) : ?>
                        <span class="yayrev-my-review__reward-expires">
                            <?php
                            printf(
                                esc_html__('Expires: %s', 'yay-customer-reviews-woocommerce'),
                                date_i18n(get_option('date_format'), strtotime($review['reward']['expires_at']))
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
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
