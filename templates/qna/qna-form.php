<?php defined('ABSPATH') || exit; ?>
<div
    id="yayrev-qna-modal"
    class="yayrev-qna-modal"
    aria-hidden="true"
    role="dialog"
    aria-modal="true"
    aria-labelledby="yayrev-qna-modal-title"
>
    <div class="yayrev-qna-modal__overlay" id="yayrev-qna-modal-overlay"></div>
    <div class="yayrev-qna-modal__content">
        <button
            type="button"
            class="yayrev-qna-modal__close"
            id="yayrev-qna-modal-close"
            aria-label="<?php esc_attr_e('Close', 'yay-customer-reviews-woocommerce'); ?>"
        >&times;</button>
        <h3 id="yayrev-qna-modal-title"><?php esc_html_e('Ask a Question', 'yay-customer-reviews-woocommerce'); ?></h3>
        <div id="yayrev-qna-form-wrapper"></div>
    </div>
</div>
