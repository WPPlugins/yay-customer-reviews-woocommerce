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

            // Lightbox for media
            this.initLightbox();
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
        },

        /**
         * Initialize simple lightbox for media
         */
        initLightbox: function() {
            $(document).on('click', '.yayrev-store-review__media-item', function(e) {
                var href = $(this).attr('href');

                // Check if it's an image
                if (href && /\.(jpg|jpeg|png|gif|webp)$/i.test(href)) {
                    e.preventDefault();
                    StoreReviews.openLightbox(href);
                }
                // For videos, let them open in new tab
            });

            // Close lightbox
            $(document).on('click', '.yayrev-lightbox', function(e) {
                if ($(e.target).hasClass('yayrev-lightbox') || $(e.target).hasClass('yayrev-lightbox__close')) {
                    StoreReviews.closeLightbox();
                }
            });

            // Close on escape
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape') {
                    StoreReviews.closeLightbox();
                }
            });
        },

        /**
         * Open lightbox with image
         */
        openLightbox: function(src) {
            var $lightbox = $('<div class="yayrev-lightbox">' +
                '<button type="button" class="yayrev-lightbox__close">&times;</button>' +
                '<img src="' + src + '" alt="">' +
                '</div>');

            $('body').append($lightbox).addClass('yayrev-lightbox-open');

            // Fade in
            setTimeout(function() {
                $lightbox.addClass('yayrev-lightbox--visible');
            }, 10);
        },

        /**
         * Close lightbox
         */
        closeLightbox: function() {
            var $lightbox = $('.yayrev-lightbox');

            $lightbox.removeClass('yayrev-lightbox--visible');

            setTimeout(function() {
                $lightbox.remove();
                $('body').removeClass('yayrev-lightbox-open');
            }, 300);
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

/* Lightbox Styles (injected via JS) */
(function() {
    var style = document.createElement('style');
    style.textContent = `
        .yayrev-lightbox-open {
            overflow: hidden;
        }

        .yayrev-lightbox {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.9);
            z-index: 100000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .yayrev-lightbox--visible {
            opacity: 1;
        }

        .yayrev-lightbox img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .yayrev-lightbox__close {
            position: absolute;
            top: 20px;
            right: 20px;
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            border-radius: 50%;
            color: #fff;
            font-size: 24px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }

        .yayrev-lightbox__close:hover {
            background: rgba(255, 255, 255, 0.2);
        }
    `;
    document.head.appendChild(style);
})();
