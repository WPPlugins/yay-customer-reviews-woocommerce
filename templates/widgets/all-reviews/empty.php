<?php
/**
 * All Reviews Widget - Empty State
 *
 * Also used by the Happy Customers widget.
 *
 * @var bool $filtered True when a shopper's filter or search emptied the list (optional, default false).
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

if (!empty($filtered)) {
    yayrev_empty_state([
        'title'        => __('No matching reviews', 'yay-customer-reviews-woocommerce'),
        'text'         => __('Try another filter or search term, or clear them to see every review.', 'yay-customer-reviews-woocommerce'),
        'action_label' => __('Clear all filters', 'yay-customer-reviews-woocommerce'),
        'action_class' => 'yayrev-widget__clear-filters',
    ]);
} else {
    yayrev_empty_state([
        'title' => __('No reviews yet', 'yay-customer-reviews-woocommerce'),
        'text'  => __('Reviews will show up here once customers start sharing them.', 'yay-customer-reviews-woocommerce'),
    ]);
}
