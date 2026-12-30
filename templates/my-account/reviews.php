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

// Guarded: this template can be included more than once per request
// (e.g. another plugin also fires this My Account endpoint action).
if (!function_exists('yayrev_render_my_account_review')) {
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
        $is_reply = !empty($review['is_reply']);
        ?>
        <div class="yayrev-my-review<?php echo $is_reply ? ' yayrev-my-review--reply' : ''; ?>" data-review-id="<?php echo esc_attr($review['id']); ?>">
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

                    <?php if (!$is_reply) : ?>
                    <div class="yayrev-my-review__rating">
                        <?php if (!empty($review['rating_html'])) : ?>
                            <?php echo $review['rating_html']; ?>
                        <?php else : ?>
                            <?php
                            // Fallback when the server omitted rating_html.
                            echo yayrev_rating_html((float) $review['rating'], yayrev_rating_type((int) ($review['product']['id'] ?? 0)), 'yayrev-my-review__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="yayrev-my-review__type">
                <?php if ($is_reply) : ?>
                    <span class="yayrev-my-review__type-badge yayrev-my-review__type-badge--reply">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17 4 12l5-5"></path><path d="M20 18v-2a4 4 0 0 0-4-4H4"></path></svg>
                        <?php esc_html_e('Your reply', 'yay-customer-reviews-woocommerce'); ?>
                    </span>
                    <span class="yayrev-my-review__type-target">
                        <?php
                        if (!empty($review['parent']['is_own'])) {
                            esc_html_e('to your review', 'yay-customer-reviews-woocommerce');
                        } else {
                            /* translators: %s: name of the reviewer being replied to */
                            echo esc_html(sprintf(__('to %s\'s review', 'yay-customer-reviews-woocommerce'), $review['parent']['author']));
                        }
                        ?>
                    </span>
                <?php else : ?>
                    <span class="yayrev-my-review__type-badge">
                        <?php esc_html_e('Your review', 'yay-customer-reviews-woocommerce'); ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ($is_reply) : ?>
                <a href="<?php echo esc_url($review['parent']['url']); ?>" class="yayrev-my-review__parent">
                    <span class="yayrev-my-review__parent-excerpt"><?php echo esc_html($review['parent']['excerpt']); ?></span>
                </a>
            <?php endif; ?>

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
                $current_level = $rt['current_level'] ?? $review['rating'];
                $rating_type_config = [
                    'levels'      => $rt['levels'] ?? 5,
                    'displayMode' => $rt['display_mode'] ?? 'progressive',
                    'icons'       => $rt['icons'] ?? [],
                    'labels'      => $rt['labels'] ?? [],
                    'showLabel'   => $rt['show_label'] ?? false,
                ];
            ?>
                <div class="yayrev-my-review__edit-form" style="display: none;"
                     data-rating-type="<?php echo esc_attr(wp_json_encode($rt)); ?>"
                     data-current-level="<?php echo esc_attr($current_level); ?>"
                     data-wc-rating="<?php echo esc_attr($review['rating']); ?>">
                    <div class="yayrev-edit-rating">
                        <label><?php esc_html_e('Rating', 'yay-customer-reviews-woocommerce'); ?></label>
                        <?php if (!empty($review['criteria_locked'])) : ?>
                            <?php // Computed from the review's criteria scores: shown, not editable. ?>
                            <?php echo $review['rating_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by MyAccountService via RatingTypeService::render_rating_html(). ?>
                        <?php else : ?>
                            <?php
                            yayrev_get_template('components/rating-input.php', [
                                'rating_type' => $rating_type_config,
                                'name'        => 'rating_level',
                                'required'    => true,
                                'instance_id' => 'edit-rating-' . $review['id'],
                            ]);
                            ?>
                        <?php endif; ?>
                        <input type="hidden" name="rating" value="<?php echo esc_attr($review['rating']); ?>">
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
                    <?php echo yayrev_time_tag($review['date'], ['text' => $review['date_formatted']]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?>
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

                <?php if (!empty($review['reply_count'])) : ?>
                    <span class="yayrev-my-review__reply-count">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                        <?php echo esc_html($review['reply_count_label']); ?>
                    </span>
                <?php endif; ?>

                <?php if (!empty($review['reward'])) : ?>
                    <a href="<?php echo esc_url($review['reward']['detail_url']); ?>" class="yayrev-my-review__reward-badge">
                        <span class="yayrev-my-review__reward-badge-icon">🎁</span>
                        <span class="yayrev-my-review__reward-badge-text">
                            <?php esc_html_e('Rewarded', 'yay-customer-reviews-woocommerce'); ?>
                        </span>
                    </a>
                <?php endif; ?>

                <?php if ($review['can_edit']) : ?>
                    <button type="button" class="yayrev-my-review__edit-btn">
                        <?php esc_html_e('Edit', 'yay-customer-reviews-woocommerce'); ?>
                    </button>
                <?php endif; ?>
            </div>

            <?php if (!empty($review['store_reply'])) :
                $reply_count = (int) ($review['reply_count'] ?? 1);
            ?>
                <div class="yayrev-my-review__reply" role="group" aria-label="<?php esc_attr_e('Reply from the store', 'yay-customer-reviews-woocommerce'); ?>">
                    <div class="yayrev-my-review__reply-header">
                        <span class="yayrev-my-review__reply-badge">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9 4.5 4h15L21 9"></path><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"></path><path d="M5 11.5V20h14v-8.5"></path><path d="M10 20v-5h4v5"></path></svg>
                            <?php echo $reply_count > 1 ? esc_html__('Latest store reply', 'yay-customer-reviews-woocommerce') : esc_html__('Store reply', 'yay-customer-reviews-woocommerce'); ?>
                        </span>
                        <span class="yayrev-my-review__reply-author"><?php echo esc_html($review['store_reply']['author']); ?></span>
                        <span class="yayrev-my-review__reply-date"><?php echo yayrev_time_tag($review['store_reply']['date'], ['text' => $review['store_reply']['date_formatted']]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?></span>
                    </div>
                    <div class="yayrev-my-review__reply-text"><?php echo wp_kses_post($review['store_reply']['content']); ?></div>
                    <?php if ($reply_count > 1 && !empty($review['view_url'])) : ?>
                        <a href="<?php echo esc_url($review['view_url']); ?>" class="yayrev-my-review__reply-more">
                            <?php
                            /* translators: %d: number of store replies */
                            echo esc_html(sprintf(__('View all %d replies', 'yay-customer-reviews-woocommerce'), $reply_count));
                            ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($review['view_url'])) : ?>
                <a href="<?php echo esc_url($review['view_url']); ?>" class="yayrev-my-review__view">
                    <?php esc_html_e('View details', 'yay-customer-reviews-woocommerce'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
}
?>

<div class="yayrev-my-reviews" data-page="<?php echo esc_attr($current_page); ?>">
    <h2><?php echo esc_html(\YayRev\Support\MyAccountEndpoints::label(\YayRev\Support\MyAccountEndpoints::REVIEWS)); ?></h2>

    <?php if (empty($reviews)) : ?>
        <?php
        yayrev_empty_state([
            'title'        => __('No reviews yet', 'yay-customer-reviews-woocommerce'),
            'text'         => __('Reviews you write for products you buy will show up here.', 'yay-customer-reviews-woocommerce'),
            'action_label' => __('Start Shopping', 'yay-customer-reviews-woocommerce'),
            'action_url'   => wc_get_page_permalink('shop'),
            'extra_class'  => 'yayrev-my-reviews__empty',
        ]);
        ?>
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
