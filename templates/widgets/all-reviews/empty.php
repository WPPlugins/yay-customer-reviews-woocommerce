<?php
/**
 * All Reviews Widget - Empty State
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;
?>

<div class="yayrev-widget__empty">
    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
    </svg>
    <h3 class="yayrev-widget__empty-title">
        <?php esc_html_e('No reviews found', 'yay-customer-reviews-woocommerce'); ?>
    </h3>
    <p class="yayrev-widget__empty-message">
        <?php esc_html_e('Try adjusting your filters or search term.', 'yay-customer-reviews-woocommerce'); ?>
    </p>
    <button type="button" class="yayrev-widget__clear-filters">
        <?php esc_html_e('Clear all filters', 'yay-customer-reviews-woocommerce'); ?>
    </button>
</div>
