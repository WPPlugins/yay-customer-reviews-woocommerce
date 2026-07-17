<?php
/**
 * Store Reply Template
 *
 * @var WP_Comment $reply The store reply comment object
 * @var int $reply_id The reply comment ID
 */

defined('ABSPATH') || exit;
?>
<div class="yayrev-store-reply" id="yayrev-reply-<?php echo esc_attr($reply->comment_ID); ?>">
    <div class="yayrev-reply-badge">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
            <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>
        <?php esc_html_e('Store Response', 'yay-customer-reviews-woocommerce'); ?>
    </div>
    <div class="yayrev-reply-content">
        <div class="yayrev-reply-meta">
            <span class="yayrev-reply-author"><?php echo esc_html($reply->comment_author); ?></span>
            <?php // Replies are comment_type 'review', so get_comment_date() runs through the settings filter (format + '' when hidden); default format key matches. ?>
            <span class="yayrev-reply-date"><?php echo yayrev_time_tag($reply->comment_date_gmt, ['text' => get_comment_date('', $reply)]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?></span>
        </div>
        <div class="yayrev-reply-text">
            <?php echo wp_kses_post($reply->comment_content); ?>
        </div>
    </div>
</div>
