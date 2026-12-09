<?php
/**
 * "Ask a question" card. qna-form.js renders the form, the login prompt or
 * the thank-you state into #yayrev-qna-form-wrapper.
 */
defined('ABSPATH') || exit; ?>
<div class="yayrev-qna-ask" id="yayrev-qna-ask">
    <div class="yayrev-qna-ask__head">
        <h3 class="yayrev-qna-ask__title"><?php esc_html_e('Ask a question', 'yay-customer-reviews-woocommerce'); ?></h3>
        <p class="yayrev-qna-ask__subtitle"><?php esc_html_e('Need more details? Ask us.', 'yay-customer-reviews-woocommerce'); ?></p>
    </div>
    <div id="yayrev-qna-form-wrapper"></div>
</div>
