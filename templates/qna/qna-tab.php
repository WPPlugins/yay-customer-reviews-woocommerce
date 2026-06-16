<?php defined('ABSPATH') || exit; ?>
<div id="yayrev-qna-tab" class="yayrev-qna-tab">
    <div class="yayrev-qna-header">
        <h2 class="yayrev-qna-title"><?php esc_html_e('Questions & Answers', 'yay-customer-reviews-woocommerce'); ?></h2>
        <button
            type="button"
            id="yayrev-ask-question-btn"
            class="yayrev-btn yayrev-btn-primary"
        >
            <?php esc_html_e('Ask a Question', 'yay-customer-reviews-woocommerce'); ?>
        </button>
    </div>

    <?php include __DIR__ . '/qna-display.php'; ?>
    <?php include __DIR__ . '/qna-form.php'; ?>
</div>
