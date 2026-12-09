<?php
/**
 * Product Q&A tab: header, question list and the "Ask a question" card.
 *
 * @var bool $show_unanswered Whether the Unanswered filter is offered.
 */
defined('ABSPATH') || exit; ?>
<div id="yayrev-qna-tab" class="yayrev-qna-tab">
    <div class="yayrev-qna-header">
        <h2 class="yayrev-qna-title"><?php esc_html_e('Questions & Answers', 'yay-customer-reviews-woocommerce'); ?></h2>
        <p class="yayrev-qna-subtitle"><?php esc_html_e('Find answers from our store and fellow shoppers.', 'yay-customer-reviews-woocommerce'); ?></p>
    </div>

    <div class="yayrev-qna-layout">
        <div class="yayrev-qna-main">
            <?php include __DIR__ . '/qna-display.php'; ?>
        </div>
        <aside class="yayrev-qna-aside">
            <?php include __DIR__ . '/qna-form.php'; ?>
        </aside>
    </div>
</div>
