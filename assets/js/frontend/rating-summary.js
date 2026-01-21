/**
 * Rating Summary JavaScript
 * Handles click-to-filter functionality
 */
(function() {
    'use strict';

    const config = window.yayrevRatingSummary || {};

    /**
     * Initialize rating summary
     */
    function init() {
        const summaryContainer = document.querySelector('.yayrev-rating-summary');
        if (!summaryContainer) return;

        // Bind click handlers to rating bars
        const bars = summaryContainer.querySelectorAll('.yayrev-rating-bar[data-level]');
        bars.forEach(bar => {
            bar.addEventListener('click', handleBarClick);
        });
    }

    /**
     * Handle rating bar click
     */
    function handleBarClick(event) {
        // Check if AJAX filter manager is active - let it handle the click
        if (window.yayrevFilterManager && window.yayrevFilterManager.productId) {
            return;
        }

        const bar = event.currentTarget;
        const level = bar.dataset.level;
        const levels = bar.dataset.levels;
        const isActive = bar.classList.contains('yayrev-rating-bar--active');

        if (!level) return;

        // Legacy page-reload behavior (fallback when AJAX disabled)
        if (isActive) {
            navigateToFilter(0, 0);
        } else {
            navigateToFilter(parseInt(level, 10), parseInt(levels, 10));
        }
    }

    /**
     * Navigate to filtered URL
     */
    function navigateToFilter(level, levels) {
        const url = new URL(window.location.href);

        if (level > 0) {
            url.searchParams.set('rating_filter', level);
            url.searchParams.set('rating_levels', levels);
        } else {
            url.searchParams.delete('rating_filter');
            url.searchParams.delete('rating_levels');
        }

        // Scroll to reviews section after navigation
        url.hash = 'reviews';

        window.location.href = url.toString();
    }

    /**
     * Scroll to reviews section if filter is active
     */
    function scrollToReviewsIfFiltered() {
        if (config.currentFilter > 0) {
            const reviewsSection = document.getElementById('reviews') ||
                                   document.querySelector('.woocommerce-Reviews') ||
                                   document.querySelector('#tab-reviews');

            if (reviewsSection) {
                // Small delay to ensure page is fully loaded
                setTimeout(() => {
                    reviewsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            }
        }
    }

    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            init();
            scrollToReviewsIfFiltered();
        });
    } else {
        init();
        scrollToReviewsIfFiltered();
    }
})();
