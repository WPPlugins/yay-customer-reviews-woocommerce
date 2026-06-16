<?php defined('ABSPATH') || exit; ?>

<div class="yayrev-qna-wrapper">

    <div class="yayrev-qna-controls">
        <input
            type="search"
            class="yayrev-qna-search"
            placeholder="<?php esc_attr_e('Search questions…', 'yay-customer-reviews-woocommerce'); ?>"
            aria-label="<?php esc_attr_e('Search Q&A', 'yay-customer-reviews-woocommerce'); ?>"
        />
        
        <div class="yayrev-qna-filters">
            <button class="yayrev-qna-filter-btn is-active" data-filter="all">
                <?php esc_html_e('All', 'yay-customer-reviews-woocommerce'); ?>
                <span class="yayrev-qna-filter-count">0</span>
            </button>
            <button class="yayrev-qna-filter-btn" data-filter="answered">
                <?php esc_html_e('Answered', 'yay-customer-reviews-woocommerce'); ?>
                <span class="yayrev-qna-filter-count">0</span>
            </button>
            <?php if (!empty($show_unanswered)) : ?>
            <button class="yayrev-qna-filter-btn" data-filter="unanswered">
                <?php esc_html_e('Unanswered', 'yay-customer-reviews-woocommerce'); ?>
                <span class="yayrev-qna-filter-count">0</span>
            </button>
            <?php endif; ?>
        </div>

        <select class="yayrev-qna-sort" aria-label="<?php esc_attr_e('Sort by', 'yay-customer-reviews-woocommerce'); ?>">
            <option value="created_at:desc"><?php esc_html_e('Newest', 'yay-customer-reviews-woocommerce'); ?></option>
            <option value="created_at:asc"><?php esc_html_e('Oldest', 'yay-customer-reviews-woocommerce'); ?></option>
        </select>
    </div>

    <div class="yayrev-qna-display" aria-live="polite">
        <!-- JS-rendered question cards go here -->
    </div>

</div>
