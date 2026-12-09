<?php
/**
 * Q&A list: search, sort, filter tabs and the JS-rendered questions.
 *
 * @var bool $show_unanswered Whether the Unanswered filter is offered.
 */
defined('ABSPATH') || exit; ?>

<div class="yayrev-qna-wrapper">

    <div class="yayrev-qna-controls">
        <div class="yayrev-qna-search-field">
            <svg class="yayrev-qna-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
            <input
                type="search"
                class="yayrev-qna-search"
                placeholder="<?php esc_attr_e('Search questions', 'yay-customer-reviews-woocommerce'); ?>"
                aria-label="<?php esc_attr_e('Search Q&A', 'yay-customer-reviews-woocommerce'); ?>"
            />
        </div>

        <label class="yayrev-qna-sort-field">
            <span class="yayrev-qna-sort-label"><?php esc_html_e('Sort by', 'yay-customer-reviews-woocommerce'); ?></span>
            <select class="yayrev-qna-sort">
                <option value="created_at:desc"><?php esc_html_e('Newest', 'yay-customer-reviews-woocommerce'); ?></option>
                <option value="created_at:asc"><?php esc_html_e('Oldest', 'yay-customer-reviews-woocommerce'); ?></option>
            </select>
        </label>
    </div>

    <div class="yayrev-qna-filters" role="tablist">
        <button type="button" class="yayrev-qna-filter-btn is-active" data-filter="all" role="tab" aria-selected="true">
            <?php esc_html_e('All', 'yay-customer-reviews-woocommerce'); ?><span class="yayrev-qna-filter-count"></span>
        </button>
        <button type="button" class="yayrev-qna-filter-btn" data-filter="answered" role="tab" aria-selected="false">
            <?php esc_html_e('Answered', 'yay-customer-reviews-woocommerce'); ?><span class="yayrev-qna-filter-count"></span>
        </button>
        <?php if (!empty($show_unanswered)) : ?>
        <button type="button" class="yayrev-qna-filter-btn" data-filter="unanswered" role="tab" aria-selected="false">
            <?php esc_html_e('Unanswered', 'yay-customer-reviews-woocommerce'); ?><span class="yayrev-qna-filter-count"></span>
        </button>
        <?php endif; ?>
    </div>

    <div class="yayrev-qna-display" aria-live="polite">
        <!-- JS-rendered question cards go here -->
    </div>

</div>
