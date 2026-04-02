/**
 * Review Gallery Slider - Responsive carousel with autoplay, touch, keyboard nav
 *
 * 4 cards desktop (>1024px), 2 tablet (768-1024px), 1 mobile (<768px)
 *
 * Layout strategy: Each card gets width + margin-right set by JS from viewport.
 * No CSS gap — avoids flex gap + overflow: hidden mismatch.
 * Slide offset = page * viewportWidth (exact, no drift).
 */
(function($) {
    'use strict';

    var GAP = 16; // px between cards

    function ReviewGallerySlider(el) {
        this.$el = $(el);
        this.$viewport = this.$el.find('.yayrev-review-gallery__viewport');
        this.$track = this.$el.find('.yayrev-review-gallery__track');
        this.$cards = this.$track.children('.yayrev-review-gallery__card');
        this.$dots = this.$el.find('.yayrev-review-gallery__dots');
        this.$prevBtn = this.$el.find('.yayrev-review-gallery__prev');
        this.$nextBtn = this.$el.find('.yayrev-review-gallery__next');

        this.totalCards = this.$cards.length;
        this.currentPage = 0;
        this.slidesPerView = 4;
        this.totalPages = 1;
        this.viewportWidth = 0;
        this.maxPerView = parseInt(this.$el.data('slides-per-view'), 10) || 4;
        this.autoplay = this.$el.data('autoplay') === true || this.$el.data('autoplay') === 'true';
        this.speed = parseInt(this.$el.data('speed'), 10) || 4000;
        this.autoplayTimer = null;
        this.touchStartX = 0;
        this.isTransitioning = false;

        this.init();
    }

    ReviewGallerySlider.prototype = {
        init: function() {
            if (this.totalCards <= 0) return;

            this.measure();
            this.buildDots();
            this.bindEvents();
            this.goTo(0, false);

            // Reveal slider after layout is computed (prevents FOUC)
            this.$el.addClass('is-ready');

            if (this.autoplay && this.totalPages > 1) {
                this.startAutoplay();
            }
        },

        /** Get slides per view based on window width and configured max */
        getSlidesPerView: function() {
            var w = window.innerWidth;
            var max = this.maxPerView;
            if (w > 1024) return max;
            if (w > 768) return Math.min(max, 2);
            return 1;
        },

        /** Measure viewport and size all cards */
        measure: function() {
            this.viewportWidth = this.$viewport.outerWidth();
            this.slidesPerView = Math.min(this.getSlidesPerView(), this.totalCards);
            this.totalPages = Math.max(1, Math.ceil(this.totalCards / this.slidesPerView));

            // Calculate card width: viewport holds N cards with (N-1) gaps
            var totalGap = GAP * (this.slidesPerView - 1);
            var cardWidth = Math.floor((this.viewportWidth - totalGap) / this.slidesPerView);

            // Apply width + margin to each card
            var self = this;
            this.$cards.each(function(i) {
                $(this).css({
                    'width': cardWidth + 'px',
                    'margin-right': (i < self.totalCards - 1) ? GAP + 'px' : '0'
                });
            });

            // Show/hide nav
            var showNav = this.totalPages > 1;
            this.$prevBtn.toggle(showNav);
            this.$nextBtn.toggle(showNav);
        },

        /** Navigate to page */
        goTo: function(page, animate) {
            if (this.isTransitioning) return;

            // Wrap around
            if (page < 0) page = this.totalPages - 1;
            if (page >= this.totalPages) page = 0;

            this.currentPage = page;

            // Calculate first visible card index for this page
            var firstCardIndex = page * this.slidesPerView;

            // On the last page, snap back so the last slidesPerView cards are fully visible
            var maxFirstIndex = Math.max(0, this.totalCards - this.slidesPerView);
            if (firstCardIndex > maxFirstIndex) {
                firstCardIndex = maxFirstIndex;
            }

            var offsetPx = 0;
            if (firstCardIndex > 0) {
                offsetPx = this.$cards[firstCardIndex].offsetLeft - this.$cards[0].offsetLeft;
            }

            if (animate === false) {
                this.$track.css('transition', 'none');
            } else {
                this.$track.css('transition', 'transform 0.4s ease');
                this.isTransitioning = true;
            }

            this.$track.css('transform', 'translateX(' + (-offsetPx) + 'px)');

            if (animate === false) {
                this.$track[0].offsetHeight; // Force reflow
                this.$track.css('transition', 'transform 0.4s ease');
            }

            this.updateDots();

            if (animate !== false) {
                var self = this;
                setTimeout(function() { self.isTransitioning = false; }, 420);
            }
        },

        prev: function() {
            this.goTo(this.currentPage - 1);
            this.resetAutoplay();
        },

        next: function() {
            this.goTo(this.currentPage + 1);
            this.resetAutoplay();
        },

        /** Build pagination dots */
        buildDots: function() {
            this.$dots.empty();
            if (this.totalPages <= 1) return;

            for (var i = 0; i < this.totalPages; i++) {
                this.$dots.append(
                    '<button type="button" class="yayrev-review-gallery__dot' +
                    (i === 0 ? ' is-active' : '') +
                    '" data-page="' + i +
                    '" role="tab" aria-label="Page ' + (i + 1) +
                    '" aria-selected="' + (i === 0 ? 'true' : 'false') + '"></button>'
                );
            }
        },

        /** Update active dot */
        updateDots: function() {
            this.$dots.find('.yayrev-review-gallery__dot')
                .removeClass('is-active').attr('aria-selected', 'false')
                .eq(this.currentPage)
                .addClass('is-active').attr('aria-selected', 'true');
        },

        /** Autoplay controls */
        startAutoplay: function() {
            this.stopAutoplay();
            var self = this;
            this.autoplayTimer = setInterval(function() {
                self.goTo(self.currentPage + 1);
            }, this.speed);
        },

        stopAutoplay: function() {
            if (this.autoplayTimer) {
                clearInterval(this.autoplayTimer);
                this.autoplayTimer = null;
            }
        },

        resetAutoplay: function() {
            if (this.autoplay && this.totalPages > 1) {
                this.startAutoplay();
            }
        },

        /** Bind all event handlers */
        bindEvents: function() {
            var self = this;

            this.$prevBtn.on('click', function() { self.prev(); });
            this.$nextBtn.on('click', function() { self.next(); });

            this.$dots.on('click', '.yayrev-review-gallery__dot', function() {
                self.goTo(parseInt($(this).data('page'), 10));
                self.resetAutoplay();
            });

            // Pause on hover/focus
            this.$el.on('mouseenter focusin', function() { self.stopAutoplay(); });
            this.$el.on('mouseleave focusout', function() { self.resetAutoplay(); });

            // Touch/swipe
            this.$viewport.on('touchstart', function(e) {
                self.touchStartX = e.originalEvent.touches[0].clientX;
            });
            this.$viewport.on('touchend', function(e) {
                var diff = self.touchStartX - e.originalEvent.changedTouches[0].clientX;
                if (Math.abs(diff) > 50) {
                    diff > 0 ? self.next() : self.prev();
                }
            });

            // Keyboard
            this.$el.on('keydown', function(e) {
                if (e.key === 'ArrowLeft') { e.preventDefault(); self.prev(); }
                if (e.key === 'ArrowRight') { e.preventDefault(); self.next(); }
            });

            // Inner media arrows (cycle media within a card)
            this.$track.on('click', '.yayrev-review-gallery__media-prev, .yayrev-review-gallery__media-next', function(e) {
                e.preventDefault();
                e.stopPropagation(); // prevent card <a> navigation

                var $card = $(this).closest('.yayrev-review-gallery__card');
                var mediaData = $card.data('media');
                if (!mediaData || mediaData.length <= 1) return;

                var currentIdx = $card.data('media-index') || 0;
                var isNext = $(this).hasClass('yayrev-review-gallery__media-next');
                var newIdx = isNext ? currentIdx + 1 : currentIdx - 1;

                // Wrap around
                if (newIdx < 0) newIdx = mediaData.length - 1;
                if (newIdx >= mediaData.length) newIdx = 0;

                // Swap image src
                $card.find('.yayrev-review-gallery__media').attr('src', mediaData[newIdx].url);

                // Update badge text
                $card.find('.yayrev-review-gallery__badge').text((newIdx + 1) + '/' + mediaData.length);

                // Toggle play icon visibility
                var $play = $card.find('.yayrev-review-gallery__play');
                if (mediaData[newIdx].is_video) {
                    $play.show();
                } else {
                    $play.hide();
                }

                // Store current index
                $card.data('media-index', newIdx);

                // Preload adjacent image
                var preloadIdx = isNext ? newIdx + 1 : newIdx - 1;
                if (preloadIdx < 0) preloadIdx = mediaData.length - 1;
                if (preloadIdx >= mediaData.length) preloadIdx = 0;
                if (preloadIdx !== newIdx) {
                    var preImg = new Image();
                    preImg.src = mediaData[preloadIdx].url;
                }
            });

            // Responsive resize (debounced)
            var resizeTimer;
            $(window).on('resize.yayrevGallery', function() {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(function() {
                    self.measure();
                    self.buildDots();
                    if (self.currentPage >= self.totalPages) {
                        self.currentPage = self.totalPages - 1;
                    }
                    self.goTo(self.currentPage, false);
                }, 200);
            });
        }
    };

    $(function() {
        $('.yayrev-review-gallery').each(function() {
            new ReviewGallerySlider(this);
        });
    });

})(jQuery);
