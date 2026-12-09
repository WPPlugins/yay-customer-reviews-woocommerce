<?php
/**
 * Store Reply Template: a card hanging off the review's thread line, laid out
 * like a Q&A answer (store mark, then name over date, then the reply text).
 *
 * @var WP_Comment $reply The store reply comment object
 * @var int $reply_id The reply comment ID
 */

defined('ABSPATH') || exit;
?>
<div class="yayrev-store-reply" id="yayrev-reply-<?php echo esc_attr($reply->comment_ID); ?>">
    <div class="yayrev-reply-person">
        <span class="yayrev-reply-mark" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9 4.5 4h15L21 9"></path><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"></path><path d="M5 11.5V20h14v-8.5"></path><path d="M10 20v-5h4v5"></path></svg>
        </span>
        <div class="yayrev-reply-meta">
            <span class="yayrev-reply-author"><?php echo esc_html($reply->comment_author); ?></span>
            <?php // Replies are comment_type 'review', so get_comment_date() runs through the settings filter (format + '' when hidden); default format key matches. ?>
            <span class="yayrev-reply-date"><?php echo yayrev_time_tag($reply->comment_date_gmt, ['text' => get_comment_date('', $reply)]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?></span>
        </div>
    </div>
    <div class="yayrev-reply-text">
        <?php echo wp_kses_post($reply->comment_content); ?>
    </div>
</div>
