<?php
/**
 * Vendor Dashboard - Store Reviews Management
 *
 * @var int $vendor_id
 * @var string $vendor_name
 * @var array $aggregate
 * @var array $reviews
 * @var array $counts
 * @var string $current_tab
 * @var bool $is_multi_vendor
 */

defined('ABSPATH') || exit;

use YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService;
?>

<div class="yayrev-vendor-dashboard">

    <div class="yayrev-vendor-dashboard__header">
        <h2><?php esc_html_e('Store Reviews', 'yay-customer-reviews-woocommerce'); ?></h2>
        <?php if ($is_multi_vendor): ?>
            <p class="yayrev-vendor-dashboard__store-name">
                <?php printf(esc_html__('Managing reviews for: %s', 'yay-customer-reviews-woocommerce'), '<strong>' . esc_html($vendor_name) . '</strong>'); ?>
            </p>
        <?php endif; ?>
    </div>

    <!-- Stats Summary -->
    <div class="yayrev-vendor-dashboard__stats">
        <div class="yayrev-vendor-dashboard__stat">
            <span class="yayrev-vendor-dashboard__stat-value"><?php echo esc_html(number_format($aggregate['average_rating'], 1)); ?></span>
            <span class="yayrev-vendor-dashboard__stat-label"><?php esc_html_e('Average Rating', 'yay-customer-reviews-woocommerce'); ?></span>
            <div class="yayrev-vendor-dashboard__stat-stars">
                <?php echo StoreReviewDisplayService::render_stars($aggregate['average_rating']); ?>
            </div>
        </div>
        <div class="yayrev-vendor-dashboard__stat">
            <span class="yayrev-vendor-dashboard__stat-value"><?php echo esc_html($aggregate['total_reviews']); ?></span>
            <span class="yayrev-vendor-dashboard__stat-label"><?php esc_html_e('Total Reviews', 'yay-customer-reviews-woocommerce'); ?></span>
        </div>
        <div class="yayrev-vendor-dashboard__stat">
            <span class="yayrev-vendor-dashboard__stat-value"><?php echo esc_html($counts['pending']); ?></span>
            <span class="yayrev-vendor-dashboard__stat-label"><?php esc_html_e('Pending', 'yay-customer-reviews-woocommerce'); ?></span>
        </div>
        <?php if ($aggregate['recommend_percentage'] > 0): ?>
            <div class="yayrev-vendor-dashboard__stat">
                <span class="yayrev-vendor-dashboard__stat-value"><?php echo esc_html($aggregate['recommend_percentage']); ?>%</span>
                <span class="yayrev-vendor-dashboard__stat-label"><?php esc_html_e('Would Recommend', 'yay-customer-reviews-woocommerce'); ?></span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Status Tabs -->
    <div class="yayrev-vendor-dashboard__tabs">
        <?php
        $base_url = remove_query_arg(['status', 'paged']);
        $tabs = [
            'all' => __('All', 'yay-customer-reviews-woocommerce'),
            'approved' => __('Approved', 'yay-customer-reviews-woocommerce'),
            'pending' => __('Pending', 'yay-customer-reviews-woocommerce'),
            'spam' => __('Spam', 'yay-customer-reviews-woocommerce'),
        ];
        foreach ($tabs as $tab => $label):
            $url = $tab === 'all' ? $base_url : add_query_arg('status', $tab, $base_url);
            $is_active = $current_tab === $tab;
            $count = $counts[$tab] ?? 0;
        ?>
            <a href="<?php echo esc_url($url); ?>"
               class="yayrev-vendor-dashboard__tab <?php echo $is_active ? 'yayrev-vendor-dashboard__tab--active' : ''; ?>">
                <?php echo esc_html($label); ?>
                <span class="yayrev-vendor-dashboard__tab-count">(<?php echo esc_html($count); ?>)</span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Reviews List -->
    <?php if (!empty($reviews)): ?>
        <div class="yayrev-vendor-dashboard__reviews">
            <?php foreach ($reviews as $review): ?>
                <div class="yayrev-vendor-dashboard__review" id="vendor-review-<?php echo esc_attr($review->get_id()); ?>">
                    <div class="yayrev-vendor-dashboard__review-header">
                        <div class="yayrev-vendor-dashboard__review-author">
                            <?php echo yayrev_avatar_html([
                                'email' => $review->get_author_email(),
                                'name'  => $review->get_author_name(),
                                'size'  => 40,
                                'style' => 'gravatar',
                            ]); ?>
                            <div class="yayrev-vendor-dashboard__review-author-info">
                                <strong><?php echo esc_html($review->get_author_name()); ?></strong>
                                <span class="yayrev-vendor-dashboard__review-email"><?php echo esc_html($review->get_author_email()); ?></span>
                            </div>
                        </div>
                        <div class="yayrev-vendor-dashboard__review-meta">
                            <?php echo StoreReviewDisplayService::render_stars($review->get_overall_rating()); ?>
                            <span class="yayrev-vendor-dashboard__review-status yayrev-vendor-dashboard__review-status--<?php echo esc_attr($review->get_status()); ?>">
                                <?php echo esc_html(ucfirst($review->get_status())); ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($review->get_title()): ?>
                        <h4 class="yayrev-vendor-dashboard__review-title"><?php echo esc_html($review->get_title()); ?></h4>
                    <?php endif; ?>

                    <div class="yayrev-vendor-dashboard__review-content">
                        <?php echo wp_kses_post(nl2br(esc_html($review->get_content()))); ?>
                    </div>

                    <div class="yayrev-vendor-dashboard__review-footer">
                        <span class="yayrev-vendor-dashboard__review-date">
                            <?php echo yayrev_time_tag($review->get_created_at_gmt(), ['format' => 'datetime', 'text' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($review->get_created_at()))]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?>
                        </span>

                        <?php if ($review->is_verified_buyer()): ?>
                            <?php yayrev_verified_badge(); ?>
                        <?php endif; ?>

                        <?php if ($review->get_order_id()): ?>
                            <a href="<?php echo esc_url(admin_url('post.php?post=' . $review->get_order_id() . '&action=edit')); ?>" class="yayrev-vendor-dashboard__review-order">
                                <?php printf(esc_html__('Order #%d', 'yay-customer-reviews-woocommerce'), $review->get_order_id()); ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- Actions -->
                    <div class="yayrev-vendor-dashboard__review-actions">
                        <form method="post" class="yayrev-vendor-dashboard__action-form">
                            <?php wp_nonce_field('yayrev_vendor_review_action'); ?>
                            <input type="hidden" name="review_id" value="<?php echo esc_attr($review->get_id()); ?>">

                            <?php if ($review->get_status() !== 'approved'): ?>
                                <button type="submit" name="yayrev_vendor_action" value="approve" class="button button-primary">
                                    <?php esc_html_e('Approve', 'yay-customer-reviews-woocommerce'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($review->get_status() !== 'pending'): ?>
                                <button type="submit" name="yayrev_vendor_action" value="pending" class="button">
                                    <?php esc_html_e('Set Pending', 'yay-customer-reviews-woocommerce'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($review->get_status() !== 'spam'): ?>
                                <button type="submit" name="yayrev_vendor_action" value="spam" class="button">
                                    <?php esc_html_e('Mark Spam', 'yay-customer-reviews-woocommerce'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (\YayRev\Support\Capabilities::can(\YayRev\Support\Capabilities::MANAGE_STORE_REVIEWS)): ?>
                                <button type="submit" name="yayrev_vendor_action" value="delete" class="button button-link-delete"
                                        onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this review?', 'yay-customer-reviews-woocommerce'); ?>');">
                                    <?php esc_html_e('Delete', 'yay-customer-reviews-woocommerce'); ?>
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <?php
        if ($current_tab === 'all') {
            yayrev_empty_state([
                'title' => __('No reviews yet', 'yay-customer-reviews-woocommerce'),
                'text'  => __('Reviews customers leave for your store will show up here.', 'yay-customer-reviews-woocommerce'),
            ]);
        } else {
            yayrev_empty_state([
                'title' => __('No reviews in this tab', 'yay-customer-reviews-woocommerce'),
                'text'  => __('Switch tabs to see your other reviews.', 'yay-customer-reviews-woocommerce'),
            ]);
        }
        ?>
    <?php endif; ?>

</div>

<style>
.yayrev-vendor-dashboard {
    max-width: 900px;
}

.yayrev-vendor-dashboard__header {
    margin-bottom: 24px;
}

.yayrev-vendor-dashboard__header h2 {
    margin: 0 0 8px;
}

.yayrev-vendor-dashboard__store-name {
    color: #666;
    margin: 0;
}

.yayrev-vendor-dashboard__stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.yayrev-vendor-dashboard__stat {
    background: #f8f9fa;
    padding: 16px;
    border-radius: 8px;
    text-align: center;
}

.yayrev-vendor-dashboard__stat-value {
    display: block;
    font-size: 28px;
    font-weight: 600;
    color: #1a1a1a;
}

.yayrev-vendor-dashboard__stat-label {
    display: block;
    font-size: 12px;
    color: #666;
    margin-top: 4px;
}

.yayrev-vendor-dashboard__stat-stars {
    margin-top: 8px;
}

.yayrev-vendor-dashboard__tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 24px;
    border-bottom: 1px solid #ddd;
    padding-bottom: 12px;
}

.yayrev-vendor-dashboard__tab {
    padding: 8px 16px;
    text-decoration: none;
    color: #666;
    border-radius: 4px;
    transition: all 0.2s;
}

.yayrev-vendor-dashboard__tab:hover {
    background: #f0f0f0;
}

.yayrev-vendor-dashboard__tab--active {
    background: #3858e9;
    color: #fff;
}

.yayrev-vendor-dashboard__tab--active:hover {
    background: #005a87;
}

.yayrev-vendor-dashboard__tab-count {
    opacity: 0.8;
}

.yayrev-vendor-dashboard__review {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
}

.yayrev-vendor-dashboard__review-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 12px;
}

.yayrev-vendor-dashboard__review-author {
    display: flex;
    gap: 12px;
    align-items: center;
}

.yayrev-vendor-dashboard__review-author img {
    border-radius: 50%;
}

.yayrev-vendor-dashboard__review-author-info {
    display: flex;
    flex-direction: column;
}

.yayrev-vendor-dashboard__review-email {
    font-size: 12px;
    color: #666;
}

.yayrev-vendor-dashboard__review-meta {
    display: flex;
    align-items: center;
    gap: 12px;
}

.yayrev-vendor-dashboard__review-status {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.yayrev-vendor-dashboard__review-status--approved {
    background: #d4edda;
    color: #155724;
}

.yayrev-vendor-dashboard__review-status--pending {
    background: #fff3cd;
    color: #856404;
}

.yayrev-vendor-dashboard__review-status--spam {
    background: #f8d7da;
    color: #721c24;
}

.yayrev-vendor-dashboard__review-title {
    margin: 0 0 8px;
    font-size: 16px;
}

.yayrev-vendor-dashboard__review-content {
    color: #333;
    line-height: 1.6;
    margin-bottom: 12px;
}

.yayrev-vendor-dashboard__review-footer {
    display: flex;
    gap: 16px;
    align-items: center;
    font-size: 13px;
    color: #666;
    margin-bottom: 12px;
}

.yayrev-vendor-dashboard__review-order {
    color: #3858e9;
    text-decoration: none;
}

.yayrev-vendor-dashboard__review-actions {
    padding-top: 12px;
    border-top: 1px solid #eee;
}

.yayrev-vendor-dashboard__action-form {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.yayrev-vendor-dashboard__action-form .button {
    padding: 6px 12px;
    font-size: 13px;
}

@media (max-width: 600px) {
    .yayrev-vendor-dashboard__review-header {
        flex-direction: column;
        gap: 12px;
    }

    .yayrev-vendor-dashboard__review-footer {
        flex-wrap: wrap;
    }

    .yayrev-vendor-dashboard__tabs {
        flex-wrap: wrap;
    }
}
</style>
