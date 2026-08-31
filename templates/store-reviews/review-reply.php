<?php
/**
 * Store Review - Single Reply
 *
 * Extracted from single-review.php so other surfaces (e.g. the Happy Customers
 * widget) render store review replies with the same markup/styling.
 *
 * @var \YayRev\Premium\StoreReviews\Models\StoreReviewReply $reply
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;
?>
<div class="yayrev-store-review__reply <?php echo !empty($reply->is_owner_reply()) ? 'yayrev-store-review__reply--owner' : ''; ?>">
    <div class="yayrev-store-review__reply-header">
        <strong class="yayrev-store-review__reply-author">
            <?php if (!empty($reply->is_owner_reply())) : ?>
                <?php esc_html_e('Store Response', 'yay-customer-reviews-woocommerce'); ?>
            <?php else : ?>
                <?php
                $user = get_userdata($reply->get_user_id() ?? 0);
                echo esc_html($user ? $user->display_name : __('User', 'yay-customer-reviews-woocommerce'));
                ?>
            <?php endif; ?>
        </strong>
        <?php
        echo yayrev_time_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup.
            $reply->get_created_at_gmt(),
            [
                'format' => 'relative',
                'class'  => 'yayrev-store-review__reply-date',
                'text'   => human_time_diff(strtotime($reply->get_created_at_gmt()), time()) . ' ' . __('ago', 'yay-customer-reviews-woocommerce'),
            ]
        );
        ?>
    </div>
    <div class="yayrev-store-review__reply-content">
        <?php echo wp_kses_post(nl2br(esc_html($reply->get_content()))); ?>
    </div>
</div>
