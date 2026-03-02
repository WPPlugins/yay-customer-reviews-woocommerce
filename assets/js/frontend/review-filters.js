/**
 * Review Filters - AJAX filtering for product reviews
 *
 * Handles filter state management, AJAX requests, URL sync,
 * and DOM updates for the review filter bar.
 *
 * @package YayReviews
 */
(function($) {
    'use strict';

    var config = window.yayrevFilterManager || {};
    var debounceTimer = null;
    var currentRequest = null;

    /**
     * Filter state object
     */
    var state = {
        ratings: [],
        ratingLevels: 5, // Total levels (5 for stars, 3 for emoji, etc.)
        contentLength: null,
        timePeriod: null,
        verifiedOnly: false,
        hasMedia: false,
        hasReply: false,
        sameCountry: false,
        sortBy: 'recent',
        page: 1,
        filteredTotal: null // Total reviews matching current filters (null = no filter active)
    };

    /**
     * Initialize state from URL parameters
     */
    function initFromUrl() {
        var params = new URLSearchParams(window.location.search);

        // Rating levels (default from rating summary data attribute)
        var $ratingSummary = $('.yayrev-rating-summary');
        state.ratingLevels = parseInt(params.get('rating_levels'), 10) ||
                             parseInt($ratingSummary.find('.yayrev-rating-bar[data-levels]').first().data('levels'), 10) || 5;

        // Ratings (comma-separated)
        var ratings = params.get('ratings');
        if (ratings) {
            state.ratings = ratings.split(',').map(function(r) {
                return parseInt(r, 10);
            }).filter(function(r) {
                return r >= 1 && r <= state.ratingLevels;
            });
        }

        state.contentLength = params.get('content_length') || null;
        state.timePeriod = params.get('time_period') || null;
        state.verifiedOnly = params.get('verified_only') === '1';
        state.hasMedia = params.get('has_media') === '1';
        state.hasReply = params.get('has_reply') === '1';
        state.sameCountry = params.get('same_country') === '1';
        state.sortBy = params.get('sort_by') || 'recent';
        state.page = parseInt(params.get('page'), 10) || 1;
    }

    /**
     * Update URL with current filter state (history.pushState)
     */
    function updateUrl() {
        var params = new URLSearchParams();

        if (state.ratings.length > 0) {
            params.set('ratings', state.ratings.join(','));
            // Include levels if not default 5
            if (state.ratingLevels !== 5) {
                params.set('rating_levels', state.ratingLevels.toString());
            }
        }
        if (state.contentLength) {
            params.set('content_length', state.contentLength);
        }
        if (state.timePeriod) {
            params.set('time_period', state.timePeriod);
        }
        if (state.verifiedOnly) {
            params.set('verified_only', '1');
        }
        if (state.hasMedia) {
            params.set('has_media', '1');
        }
        if (state.hasReply) {
            params.set('has_reply', '1');
        }
        if (state.sameCountry) {
            params.set('same_country', '1');
        }
        if (state.sortBy !== 'recent') {
            params.set('sort_by', state.sortBy);
        }
        if (state.page > 1) {
            params.set('page', state.page.toString());
        }

        var newUrl = window.location.pathname;
        var queryString = params.toString();
        if (queryString) {
            newUrl += '?' + queryString;
        }
        newUrl += '#reviews';

        window.history.pushState({ yayrevFilters: $.extend({}, state) }, '', newUrl);
    }

    /**
     * Fetch filtered reviews via AJAX
     */
    function fetchReviews() {
        // Cancel pending request
        if (currentRequest) {
            currentRequest.abort();
        }

        showLoading();

        // Build request data, omitting null/empty optional fields
        var data = {
            product_id: config.productId,
            ratings: state.ratings,
            rating_levels: state.ratingLevels,
            verified_only: state.verifiedOnly,
            has_media: state.hasMedia,
            has_reply: state.hasReply,
            same_country: state.sameCountry,
            sort_by: state.sortBy,
            page: state.page,
            per_page: config.perPage || 10
        };

        // Only include optional enum fields if they have valid values
        if (state.contentLength) {
            data.content_length = state.contentLength;
        }
        if (state.timePeriod) {
            data.time_period = state.timePeriod;
        }

        currentRequest = $.ajax({
            url: config.restUrl,
            method: 'POST',
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-WP-Nonce', config.nonce);
            },
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: handleSuccess,
            error: handleError,
            complete: function() {
                currentRequest = null;
            }
        });
    }

    /**
     * Debounced fetch (300ms delay)
     */
    function debouncedFetch() {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
        }
        debounceTimer = setTimeout(function() {
            fetchReviews();
            updateUrl();
        }, config.debounceMs || 300);
    }

    /**
     * Handle successful AJAX response
     */
    function handleSuccess(response) {
        if (!response.success) {
            handleError(null, null, response.message);
            return;
        }

        var $container = $(config.selectors.container);
        var $reviewsList = $container.find(config.selectors.reviewsList);
        var $pagination = $container.find(config.selectors.pagination);

        // Replace reviews list
        if ($reviewsList.length) {
            $reviewsList.replaceWith(response.data.html);
        } else {
            // Handle no reviews case - replace empty state or old "no reviews" message
            var $emptyState = $container.find('.yayrev-empty-state, .woocommerce-noreviews');
            if ($emptyState.length) {
                $emptyState.replaceWith(response.data.html);
            } else {
                // Insert after filter bar or at start of container
                var $filterBar = $container.find(config.selectors.filterBar);
                if ($filterBar.length) {
                    $filterBar.after(response.data.html);
                } else {
                    $container.find('#comments').prepend(response.data.html);
                }
            }
        }

        // Update pagination
        if ($pagination.length) {
            if (response.data.pagination_html) {
                $pagination.replaceWith(response.data.pagination_html);
            } else {
                $pagination.remove();
            }
        } else if (response.data.pagination_html) {
            $container.find(config.selectors.reviewsList).after(response.data.pagination_html);
        }

        // Store filtered total for UI updates
        state.filteredTotal = response.data.total;

        // Sync page from response (handles 'last' page resolution)
        if (response.data.current_page) {
            state.page = response.data.current_page;
        }

        // Update ARIA live region
        updateLiveRegion(response.data.total, response.data.filters_applied);

        hideLoading();
        updateFilterUI();

        // Add animation class
        var $newList = $container.find(config.selectors.reviewsList);
        $newList.addClass('yayrev-updated');
        setTimeout(function() {
            $newList.removeClass('yayrev-updated');
        }, 300);

        // Reinitialize slider if present (premium feature)
        if (window.YayRevReviewSlider) {
            window.YayRevReviewSlider.reinit();
        }

        // Notify other widgets (vote buttons, etc.) that DOM was replaced
        document.dispatchEvent(new CustomEvent('yayrev:reviews_updated'));
    }

    /**
     * Handle AJAX error
     */
    function handleError(xhr, status, error) {
        if (status === 'abort') {
            return; // Intentional abort, ignore
        }

        hideLoading();

        var $container = $(config.selectors.container);
        var $existingError = $container.find('.yayrev-filter-error');
        if ($existingError.length) {
            $existingError.remove();
        }

        var $error = $('<div class="yayrev-filter-error">' +
            '<p>' + (config.i18n.error || 'Error loading reviews.') + '</p>' +
            '<button type="button" class="yayrev-retry">' +
            (config.i18n.retry || 'Try Again') + '</button>' +
            '</div>');

        var $filterBar = $container.find(config.selectors.filterBar);
        if ($filterBar.length) {
            $filterBar.after($error);
        } else {
            $container.prepend($error);
        }

        console.error('YayRev Filter Error:', error);
    }

    /**
     * Show loading state
     */
    function showLoading() {
        var $container = $(config.selectors.container);
        $container.addClass('yayrev-loading');

        var $liveRegion = $(config.selectors.liveRegion);
        if ($liveRegion.length) {
            $liveRegion.text(config.i18n.loading || 'Loading...');
        }
    }

    /**
     * Hide loading state
     */
    function hideLoading() {
        var $container = $(config.selectors.container);
        $container.removeClass('yayrev-loading');
    }

    /**
     * Update ARIA live region for screen readers
     */
    function updateLiveRegion(total, filters) {
        var $liveRegion = $(config.selectors.liveRegion);
        if (!$liveRegion.length) {
            return;
        }

        var message;
        if (total === 0) {
            message = config.i18n.noResults || 'No reviews found.';
        } else {
            message = (config.i18n.showingResults || 'Showing %d reviews').replace('%d', total);
            if (filters && filters.length > 0) {
                message += ' (' + filters.join(', ') + ')';
            }
        }

        $liveRegion.text(message);
    }

    /**
     * Update filter UI to reflect current state
     */
    function updateFilterUI() {
        var $filterBar = $(config.selectors.filterBar);

        if ($filterBar.length) {
            // Dropdowns
            $filterBar.find('[data-filter="content_length"]').val(state.contentLength || '');
            $filterBar.find('[data-filter="time_period"]').val(state.timePeriod || '');
            $filterBar.find('[data-filter="sort_by"]').val(state.sortBy);

            // Boolean checkboxes
            $filterBar.find('[data-filter="verified_only"]').prop('checked', state.verifiedOnly);
            $filterBar.find('[data-filter="has_media"]').prop('checked', state.hasMedia);
            $filterBar.find('[data-filter="has_reply"]').prop('checked', state.hasReply);
            $filterBar.find('[data-filter="same_country"]').prop('checked', state.sameCountry);

            // Clear all button visibility
            var hasActiveFilters = state.ratings.length > 0 ||
                state.contentLength ||
                state.timePeriod != null ||
                state.verifiedOnly ||
                state.hasMedia ||
                state.hasReply ||
                state.sameCountry ||
                state.sortBy !== 'recent';

            $filterBar.find('.yayrev-clear-all').toggle(hasActiveFilters);
        }

        // Update rating bar active states and filter indicator
        updateRatingBarUI();
    }

    /**
     * Update rating bar UI (active states and filter indicator)
     */
    function updateRatingBarUI() {
        var $ratingSummary = $('.yayrev-rating-summary');
        if (!$ratingSummary.length) {
            return;
        }

        var activeLevel = state.ratings.length === 1 ? state.ratings[0] : null;
        var activeIcon = null;

        // Update bar active states and find active icon
        $ratingSummary.find('.yayrev-rating-bar').each(function() {
            var $bar = $(this);
            var level = parseInt($bar.data('level'), 10);
            var isActive = activeLevel === level;

            $bar.toggleClass('yayrev-rating-bar--active', isActive);
            $bar.attr('aria-pressed', isActive ? 'true' : 'false');

            // Capture the icon from the active bar
            if (isActive) {
                activeIcon = $bar.find('.yayrev-rating-bar__icon').text().trim();
            }
        });

    }

    /**
     * Check if element is in viewport
     */
    function isInViewport(el) {
        var rect = el.getBoundingClientRect();
        return (
            rect.top >= 0 &&
            rect.top <= (window.innerHeight || document.documentElement.clientHeight)
        );
    }

    /**
     * Scroll to reviews section
     */
    function scrollToReviews() {
        var $reviews = $('#reviews .commentlist');
        if ($reviews.length && !isInViewport($reviews[0])) {
            $('html, body').animate({
                scrollTop: $reviews.offset().top - 100
            }, 300);
        }
    }

    /**
     * Clear all filters and reset state
     */
    function clearAllFilters() {
        // Preserve ratingLevels from page
        var levels = state.ratingLevels;
        state = {
            ratings: [],
            ratingLevels: levels,
            contentLength: null,
            timePeriod: null,
            verifiedOnly: false,
            hasMedia: false,
            hasReply: false,
            sameCountry: false,
            sortBy: 'recent',
            page: "last",
            filteredTotal: null
        };
        fetchReviews();
        updateUrl();
        updateFilterUI();
    }

    /**
     * Bind event handlers
     */
    function bindEvents() {
        // Dropdowns
        $(document).on('change', '[data-filter="content_length"]', function() {
            state.contentLength = $(this).val() || null;
            state.page = 'last';
            debouncedFetch();
        });

        $(document).on('change', '[data-filter="time_period"]', function() {
            state.timePeriod = $(this).val() || null;
            state.page = 'last';
            debouncedFetch();
        });

        $(document).on('change', '[data-filter="sort_by"]', function() {
            state.sortBy = $(this).val() || 'recent';
            state.page = 'last';
            debouncedFetch();
        });

        // Boolean checkboxes
        $(document).on('change', '[data-filter="verified_only"]', function() {
            state.verifiedOnly = $(this).is(':checked');
            state.page = 'last';
            debouncedFetch();
        });

        $(document).on('change', '[data-filter="has_media"]', function() {
            state.hasMedia = $(this).is(':checked');
            state.page = 'last';
            debouncedFetch();
        });

        $(document).on('change', '[data-filter="has_reply"]', function() {
            state.hasReply = $(this).is(':checked');
            state.page = 'last';
            debouncedFetch();
        });

        $(document).on('change', '[data-filter="same_country"]', function() {
            state.sameCountry = $(this).is(':checked');
            state.page = 'last';
            debouncedFetch();
        });

        // Pagination links
        $(document).on('click', '.yayrev-ajax-pagination a', function(e) {
            e.preventDefault();
            let page = parseInt($(this).data('page'), 10);

            if ( !page ) {
                page = $(this).text();
                page = parseInt(page, 10);
            }

            if (page && page !== state.page || page === 1) {
                state.page = page;
                fetchReviews();
                updateUrl();
                scrollToReviews();
            }
        });

        // Clear all filters
        $(document).on('click', '.yayrev-clear-all', function(e) {
            e.preventDefault();
            clearAllFilters();
        });

        // Retry on error
        $(document).on('click', '.yayrev-retry', function() {
            $(this).closest('.yayrev-filter-error').remove();
            fetchReviews();
        });

        // Browser back/forward navigation
        $(window).on('popstate', function(e) {
            var historyState = e.originalEvent.state;

            if (historyState && historyState.yayrevFilters) {
                state = $.extend({}, historyState.yayrevFilters);
                fetchReviews();
                updateFilterUI();
            } else {
                // No state = clear all (back to initial page)
                clearAllFilters();
            }
        });

        // Rating summary bar clicks
        $(document).on('click', '.yayrev-rating-bar[data-level]', function(e) {
            e.preventDefault();

            var $bar = $(this);
            var level = parseInt($bar.data('level'), 10);
            var levels = parseInt($bar.data('levels'), 10) || 5;
            var isActive = $bar.hasClass('yayrev-rating-bar--active');

            // Single select: toggle rating
            if (isActive) {
                state.ratings = [];
            } else {
                state.ratings = [level];
                state.ratingLevels = levels;
            }

            state.page = 'last';
            fetchReviews();
            updateUrl();
            updateRatingBarUI();
        });

        // Clear rating filter button in rating summary
        $(document).on('click', '.yayrev-rating-summary__clear-filter', function(e) {
            e.preventDefault();
            state.ratings = [];
            state.page = 'last';
            fetchReviews();
            updateUrl();
            updateRatingBarUI();
        });

        // Mobile filter toggle
        $(document).on('click', '.yayrev-filter-toggle', function() {
            var $toggle = $(this);
            var $panel = $('#yayrev-filter-panel');
            var isOpen = $toggle.attr('aria-expanded') === 'true';

            $toggle.attr('aria-expanded', !isOpen);
            $panel.toggleClass('is-open', !isOpen);
        });
    }

    /**
     * Initialize filter manager
     */
    function init() {
        if (!config.productId) {
            return;
        }

        // Initialize state from URL
        initFromUrl();

        // Bind event handlers
        bindEvents();

        // Update filter UI
        updateFilterUI();

        // Store initial state for browser history
        if (window.history && window.history.replaceState) {
            window.history.replaceState({ yayrevFilters: $.extend({}, state) }, '');
        }

        // If URL has active filters and server didn't already apply them, fetch via AJAX
        // When initialFiltersApplied is true, server already rendered filtered reviews
        var hasActiveFilters = state.ratings.length > 0 ||
            state.contentLength ||
            state.timePeriod ||
            state.verifiedOnly ||
            state.hasMedia ||
            state.hasReply ||
            state.sameCountry;

        if (hasActiveFilters && !config.initialFiltersApplied) {
            fetchReviews();
        }
    }

    // Initialize on DOM ready
    $(document).ready(init);

})(jQuery);
