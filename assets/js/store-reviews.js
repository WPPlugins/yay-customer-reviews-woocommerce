/**
 * Store Reviews Display JavaScript
 *
 * @package YayReviews
 */
(function($) {
    'use strict';

    var StoreReviews = {
        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            // Sort change
            $(document).on('change', '.yayrev-store-reviews__sort', this.handleSort);

            // Rating filter buttons
            $(document).on('click', '.yayrev-filter-btn', this.handleFilter);

            // Summary bar clicks (filter by rating)
            $(document).on('click', '.yayrev-store-summary__bar', this.handleSummaryFilter);
        },

        /**
         * Handle sort dropdown change
         */
        handleSort: function() {
            var sort = $(this).val();
            var url = new URL(window.location.href);

            url.searchParams.set('sort', sort);
            url.searchParams.delete('review-page'); // Reset to page 1

            window.location.href = url.toString();
        },

        /**
         * Handle rating filter button click
         */
        handleFilter: function(e) {
            e.preventDefault();

            var $btn = $(this);
            var rating = $btn.data('rating');
            var url = new URL(window.location.href);

            // Update active state
            $btn.closest('.yayrev-store-reviews__rating-filter')
                .find('.yayrev-filter-btn')
                .removeClass('yayrev-filter-btn--active');
            $btn.addClass('yayrev-filter-btn--active');

            // Update URL
            if (rating) {
                url.searchParams.set('rating', rating);
            } else {
                url.searchParams.delete('rating');
            }
            url.searchParams.delete('review-page'); // Reset to page 1

            window.location.href = url.toString();
        },

        /**
         * Handle summary bar click (same as filter)
         */
        handleSummaryFilter: function(e) {
            e.preventDefault();

            var rating = $(this).data('rating');
            var url = new URL(window.location.href);

            if (rating) {
                url.searchParams.set('rating', rating);
            }
            url.searchParams.delete('review-page');

            window.location.href = url.toString();
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        StoreReviews.init();
    });

    // Global function for inline sort handler
    window.yayrevStoreReviewSort = function(select) {
        StoreReviews.handleSort.call(select);
    };

})(jQuery);
