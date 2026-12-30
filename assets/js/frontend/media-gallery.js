/**
 * YayReviews - Media Gallery (Amazon-style Split Lightbox)
 *
 * Left panel: Media (image/video)
 * Right panel: Review information
 */
(function($) {
    'use strict';

    // Store mark on reply cards (same icon as review-display/store-reply.php)
    const STORE_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9 4.5 4h15L21 9"></path><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"></path><path d="M5 11.5V20h14v-8.5"></path><path d="M10 20v-5h4v5"></path></svg>';

    const YayRevGallery = {
        $modal: null,
        $gridModal: null,
        $mediaPanel: null,
        $reviewPanel: null,
        $counter: null,
        $thumbnails: null,
        mediaItems: [],
        currentIndex: 0,
        isOpen: false,
        isGridOpen: false,
        touchStartX: 0,
        touchEndX: 0,
        touchStartY: 0,
        touchEndY: 0,
        contentExpanded: false,

        /**
         * Initialize gallery
         */
        init: function() {
            this.createModal();
            this.createGridModal();
            this.bindEvents();
        },

        /**
         * Create modal HTML with split layout
         */
        createModal: function() {
            const modalHtml = `
                <div id="yayrev-gallery-modal" class="yayrev-gallery" role="dialog" aria-modal="true" aria-label="Media Gallery">
                    <div class="yayrev-gallery-overlay"></div>

                    <div class="yayrev-gallery-container">
                        <!-- Left: Media Panel -->
                        <div class="yayrev-gallery-media-panel">
                            <button type="button" class="yayrev-gallery-close" aria-label="Close gallery">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>

                            <button type="button" class="yayrev-gallery-nav yayrev-gallery-prev" aria-label="Previous">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="15 18 9 12 15 6"></polyline>
                                </svg>
                            </button>

                            <button type="button" class="yayrev-gallery-nav yayrev-gallery-next" aria-label="Next">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </button>

                            <div class="yayrev-gallery-media-content"></div>

                            <div class="yayrev-gallery-media-footer">
                                <div class="yayrev-gallery-counter">
                                    <span class="yayrev-gallery-current">1</span>
                                    <span class="yayrev-gallery-separator">/</span>
                                    <span class="yayrev-gallery-total">1</span>
                                </div>
                                <div class="yayrev-gallery-thumbnails"></div>
                            </div>
                        </div>

                        <!-- Right: Review Panel -->
                        <div class="yayrev-gallery-review-panel">
                            <div class="yayrev-gallery-panel-handle" aria-hidden="true">
                                <div class="yayrev-gallery-panel-handle-bar"></div>
                            </div>
                            <button type="button" class="yayrev-gallery-close yayrev-gallery-close-mobile" aria-label="Close gallery">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>

                            <div class="yayrev-gallery-review-content">
                                <div class="yayrev-gallery-review-header">
                                    <div class="yayrev-gallery-review-avatar-wrap"></div>
                                    <div class="yayrev-gallery-review-meta">
                                        <span class="yayrev-gallery-review-author"></span>
                                        <span class="yayrev-gallery-review-count"></span>
                                        <span class="yayrev-gallery-review-date"></span>
                                    </div>
                                </div>

                                <div class="yayrev-gallery-review-rating"></div>

                                <div class="yayrev-gallery-review-badges"></div>

                                <div class="yayrev-gallery-review-variation-attributes"></div>

                                <h4 class="yayrev-gallery-review-title"></h4>
                                <div class="yayrev-gallery-review-text"></div>

                                <div class="yayrev-gallery-review-replies" style="display: none;"></div>
                            </div>

                            <div class="yayrev-gallery-review-product" style="display: none;">
                                <img class="yayrev-gallery-review-product__img" src="" alt="" />
                                <span class="yayrev-gallery-review-product__name"></span>
                                <a class="yayrev-gallery-review-product__link" href="#">View product &rarr;</a>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            $('body').append(modalHtml);

            this.$modal = $('#yayrev-gallery-modal');
            this.$mediaPanel = this.$modal.find('.yayrev-gallery-media-content');
            this.$reviewPanel = this.$modal.find('.yayrev-gallery-review-content');
            this.$counter = this.$modal.find('.yayrev-gallery-counter');
            this.$thumbnails = this.$modal.find('.yayrev-gallery-thumbnails');
        },

        /**
         * Create grid modal for "See All" view
         */
        createGridModal: function() {
            const gridModalHtml = `
                <div id="yayrev-grid-modal" class="yayrev-grid-modal" role="dialog" aria-modal="true" aria-label="All Customer Photos & Videos">
                    <div class="yayrev-grid-modal-overlay"></div>
                    <div class="yayrev-grid-modal-container">
                        <div class="yayrev-grid-modal-header">
                            <h3 class="yayrev-grid-modal-title">${yayrevGalleryI18n?.allMedia || 'Customer Photos & Videos'}</h3>
                            <button type="button" class="yayrev-grid-modal-close" aria-label="Close">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>
                        </div>
                        <div class="yayrev-grid-modal-body">
                            <div class="yayrev-grid-modal-grid"></div>
                        </div>
                    </div>
                </div>
            `;

            $('body').append(gridModalHtml);
            this.$gridModal = $('#yayrev-grid-modal');
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            const self = this;

            // Click on review thumbnail to open gallery
            $(document).on('click', '.yayrev-media-thumb', function(e) {
                e.preventDefault();
                const $thumb = $(this);
                const $container = $thumb.closest('.yayrev-review-media');
                const index = parseInt($thumb.data('index'), 10);

                self.loadMediaFromContainer($container, '.yayrev-media-data');
                self.open(index);
            });

            // Click on a media-grid item to open the gallery (neutral + legacy selectors)
            $(document).on('click', '.yayrev-media-grid__item, .yayrev-product-media-item', function(e) {
                e.preventDefault();
                const $item = $(this);
                const $container = $item.closest('.yayrev-media-grid, .yayrev-product-media');
                const index = parseInt($item.data('index'), 10);

                self.loadMediaFromContainer($container, '.yayrev-media-grid__data, .yayrev-product-media-data');
                self.open(index);
            });

            // View all media - opens grid modal first (neutral + legacy selectors)
            $(document).on('click', '.yayrev-media-grid__view-all, .yayrev-media-grid__more, .yayrev-product-media-view-all, .yayrev-product-media-more', function(e) {
                e.preventDefault();
                e.stopPropagation();
                let $container = $(this).closest('.yayrev-media-grid, .yayrev-product-media');

                // "See All" button may live outside the grid container,
                // so fall back to finding the grid within the shared parent wrapper
                if (!$container.length) {
                    $container = $(this).closest('.yayrev-store-media, .yayrev-product-media-section')
                        .find('.yayrev-media-grid, .yayrev-product-media');
                }

                self.loadMediaFromContainer($container, '.yayrev-media-grid__data, .yayrev-product-media-data');
                self.openGrid();
            });

            // Grid modal: Click on item to open full lightbox
            this.$gridModal.on('click', '.yayrev-grid-modal-item', function(e) {
                e.preventDefault();
                const index = parseInt($(this).data('index'), 10);
                self.closeGrid();
                self.open(index);
            });

            // Grid modal: Close button
            this.$gridModal.on('click', '.yayrev-grid-modal-close', function() {
                self.closeGrid();
            });

            // Grid modal: Overlay click to close
            this.$gridModal.on('click', '.yayrev-grid-modal-overlay', function() {
                self.closeGrid();
            });

            // Close buttons
            this.$modal.on('click', '.yayrev-gallery-close', function() {
                self.close();
            });

            // Overlay click to close
            this.$modal.on('click', '.yayrev-gallery-overlay', function() {
                self.close();
            });

            // Navigation
            this.$modal.on('click', '.yayrev-gallery-prev', function() {
                self.prev();
            });

            this.$modal.on('click', '.yayrev-gallery-next', function() {
                self.next();
            });

            // Thumbnail navigation
            this.$modal.on('click', '.yayrev-gallery-thumb', function() {
                const index = parseInt($(this).data('index'), 10);
                self.goTo(index);
            });

            // Keyboard navigation
            $(document).on('keydown', function(e) {
                // Handle grid modal escape
                if (self.isGridOpen && e.key === 'Escape') {
                    self.closeGrid();
                    return;
                }

                if (!self.isOpen) return;

                switch (e.key) {
                    case 'Escape':
                        self.close();
                        break;
                    case 'ArrowLeft':
                        self.prev();
                        break;
                    case 'ArrowRight':
                        self.next();
                        break;
                    case ' ':
                        e.preventDefault();
                        self.toggleVideo();
                        break;
                }
            });

            // Touch/swipe support
            this.$modal.on('touchstart', '.yayrev-gallery-media-panel', function(e) {
                self.touchStartX = e.originalEvent.touches[0].clientX;
            });

            this.$modal.on('touchend', '.yayrev-gallery-media-panel', function(e) {
                self.touchEndX = e.originalEvent.changedTouches[0].clientX;
                self.handleSwipe();
            });

            // Mobile layout: vertical swipe support 
            this.$modal.on('touchstart', '.yayrev-gallery-review-panel', function(e) {
                self.touchStartY = e.originalEvent.touches[0].clientY;
            });

            this.$modal.on('touchend', '.yayrev-gallery-review-panel', function(e) {
                self.touchEndY = e.originalEvent.changedTouches[0].clientY;
                self.handleVerticalSwipe();
            });

            // Mobile layout: tap to expand content-view panel
            this.$modal.on('click', '.yayrev-gallery-review-panel', function(e) {
                if (!self.isMobile() || self.contentExpanded) return;
                if ($(e.target).closest('.yayrev-gallery-close-mobile').length) return;
                self.expandContent();
            });

            // Mobile layout: tap to collapse content-view panel
            this.$modal.on('click', '.yayrev-gallery-media-panel', function(e) {
                if (!self.isMobile() || !self.contentExpanded) return;
                if ($(e.target).closest('.yayrev-gallery-nav, .yayrev-gallery-close').length) return;
                self.collapseContent();
            });

            // Mobile layout: tap handle bar to toggle content-view panel
            this.$modal.on('click', '.yayrev-gallery-panel-handle', function(e) {
                if (!self.isMobile()) return;
                e.stopPropagation();
                self.contentExpanded ? self.collapseContent() : self.expandContent();
            });

            // Prevent body scroll when modal open
            this.$modal.on('wheel', function(e) {
                // Allow scrolling in review panel
                if (!$(e.target).closest('.yayrev-gallery-review-panel').length) {
                    e.preventDefault();
                }
            });
        },

        /**
         * Load media data from container
         */
        loadMediaFromContainer: function($container, dataSelector) {
            // First try siblings (for hero containers)
            let $dataScript = $container.siblings(dataSelector);

            // If not found, look within the closest card/review/media container
            if (!$dataScript.length) {
                const $card = $container.closest('.yayrev-media-grid, .yayrev-review-card, .yayrev-widget-review, .yayrev-store-review, .yayrev-store-media, [id^="li-comment-"]');
                if ($card.length) {
                    $dataScript = $card.find(dataSelector);
                }
            }

            if ($dataScript.length) {
                try {
                    this.mediaItems = JSON.parse($dataScript.text());
                } catch (e) {
                    console.error('YayReviews: Failed to parse media data');
                    this.mediaItems = [];
                }
            }
        },

        /**
         * Open gallery at specific index
         */
        open: function(index) {
            if (this.mediaItems.length === 0) return;

            this.currentIndex = index || 0;
            this.isOpen = true;

            // Build thumbnails
            this.buildThumbnails();

            // Show current item
            this.showItem(this.currentIndex);

            // Update counter
            this.updateCounter();

            // Reset to image-view state
            this.resetMobileState();

            // Show modal
            this.$modal.addClass('is-open');
            $('body').addClass('yayrev-gallery-open');

            // Focus trap
            this.$modal.find('.yayrev-gallery-close').first().trigger('focus');
        },

        /**
         * Close gallery
         */
        close: function() {
            this.isOpen = false;
            this.$modal.removeClass('is-open');
            $('body').removeClass('yayrev-gallery-open');

            // Stop any playing video
            this.$mediaPanel.find('video').each(function() {
                this.pause();
            });

            // Clear content
            this.$mediaPanel.empty();
        },

        /**
         * Open grid modal (shows all media in a grid)
         */
        openGrid: function() {
            if (this.mediaItems.length === 0) return;

            this.isGridOpen = true;
            this.buildGrid();
            this.$gridModal.addClass('is-open');
            $('body').addClass('yayrev-grid-open');
        },

        /**
         * Close grid modal
         */
        closeGrid: function() {
            this.isGridOpen = false;
            this.$gridModal.removeClass('is-open');
            $('body').removeClass('yayrev-grid-open');
        },

        /**
         * Build the grid view with all media items
         */
        buildGrid: function() {
            const self = this;
            const $grid = this.$gridModal.find('.yayrev-grid-modal-grid');
            $grid.empty();

            this.mediaItems.forEach((item, index) => {
                const isVideo = item.type === 'video';
                const thumbnail = item.thumbnail || this.getVideoPlaceholder();

                let itemHtml = `
                    <div class="yayrev-grid-modal-item" data-index="${index}" data-type="${item.type}" ${isVideo ? `data-video-url="${item.url}"` : ''}>
                        <img src="${thumbnail}" alt="" loading="lazy" />
                        ${isVideo ? `
                            <span class="yayrev-grid-modal-play">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                    <polygon points="5,3 19,12 5,21"/>
                                </svg>
                            </span>
                        ` : ''}
                    </div>
                `;

                $grid.append(itemHtml);
            });

            // Extract video thumbnails if available
            if (window.YayRevVideoThumbnail) {
                $grid.find('.yayrev-grid-modal-item[data-type="video"]').each(function() {
                    const $item = $(this);
                    const videoUrl = $item.data('video-url');
                    if (videoUrl && !$item.thumbnail) {
                        window.YayRevVideoThumbnail.extractThumbnail(videoUrl)
                            .then(dataUrl => {
                                $item.find('img').attr('src', dataUrl);
                            })
                            .catch(() => {});
                    }
                });
            }
        },

        /**
         * Go to previous item
         */
        prev: function() {
            if (this.currentIndex > 0) {
                this.goTo(this.currentIndex - 1);
            } else {
                // Loop to end
                this.goTo(this.mediaItems.length - 1);
            }
        },

        /**
         * Go to next item
         */
        next: function() {
            if (this.currentIndex < this.mediaItems.length - 1) {
                this.goTo(this.currentIndex + 1);
            } else {
                // Loop to start
                this.goTo(0);
            }
        },

        /**
         * Go to specific index
         */
        goTo: function(index) {
            if (index < 0 || index >= this.mediaItems.length) return;

            // Pause current video if any
            this.$mediaPanel.find('video').each(function() {
                this.pause();
            });

            this.currentIndex = index;
            this.showItem(index);
            this.updateCounter();
            this.updateThumbnails();
        },

        /**
         * Show specific media item
         */
        showItem: function(index) {
            const item = this.mediaItems[index];
            if (!item) return;

            // Show media
            this.$mediaPanel.empty();
            if (item.type === 'video') {
                this.showVideo(item);
            } else {
                this.showImage(item);
            }

            // Show review info
            this.showReviewInfo(item.review);

            // Update navigation visibility
            this.updateNavigation();
        },

        /**
         * Show image
         */
        showImage: function(item) {
            const $wrapper = $('<div class="yayrev-gallery-image-wrapper"></div>');
            const $img = $('<img />')
                .attr('src', item.full || item.url)
                .attr('alt', item.alt || '')
                .addClass('yayrev-gallery-image');

            // Loading state
            $wrapper.addClass('is-loading');

            $img.on('load', function() {
                $wrapper.removeClass('is-loading');
            });

            $wrapper.append($img);
            this.$mediaPanel.append($wrapper);
        },

        /**
         * Show video
         */
        showVideo: function(item) {
            const $wrapper = $('<div class="yayrev-gallery-video-wrapper"></div>');
            const $video = $('<video controls playsinline></video>')
                .attr('src', item.url)
                .attr('poster', item.thumbnail)
                .addClass('yayrev-gallery-video');

            $wrapper.append($video);
            this.$mediaPanel.append($wrapper);

            // Auto-play video
            $video[0].play().catch(function() {
                // Autoplay blocked, user needs to click
            });
        },

        /**
         * Show review information in right panel
         */
        showReviewInfo: function(review) {
            if (!review) {
                this.$reviewPanel.closest('.yayrev-gallery-review-panel').hide();
                return;
            }

            this.$reviewPanel.closest('.yayrev-gallery-review-panel').show();

            // Avatar (gravatar / initials / none) via the shared renderer.
            const $avatarWrap = this.$reviewPanel.find('.yayrev-gallery-review-avatar-wrap');
            $avatarWrap.empty();
            if (review.avatar && window.YayRevAvatarRender) {
                // size 0 → defer to .yayrev-gallery-review-avatar CSS (responsive).
                $avatarWrap.html(
                    window.YayRevAvatarRender.render(review.avatar, 0, 'yayrev-gallery-review-avatar'),
                );
            }

            // Author name (already formatted by PHP based on settings)
            this.$reviewPanel.find('.yayrev-gallery-review-author').text(review.author);

            // Review count (if enabled and available)
            const $reviewCount = this.$reviewPanel.find('.yayrev-gallery-review-count');
            if (review.reviewCount) {
                $reviewCount.text(review.reviewCount).show();
            } else {
                $reviewCount.hide();
            }

            // Date (respect display.show_review_date setting, already formatted by PHP).
            // dateHtml is server-built <time> markup (yayrev_time_tag) that the
            // time-localizer rewrites into the visitor's timezone after injection.
            const $date = this.$reviewPanel.find('.yayrev-gallery-review-date');
            const showReviewDate = window.yayrevGallerySettings?.showReviewDate !== false && window.yayrevGallerySettings?.showReviewDate !== '';
            if (showReviewDate && review.date) {
                if (review.dateHtml) {
                    $date.html(review.dateHtml).show();
                } else {
                    $date.text(review.date).show();
                }
            } else {
                $date.hide();
            }

            // Rating (supports custom rating types)
            const $rating = this.$reviewPanel.find('.yayrev-gallery-review-rating');
            $rating.empty();

            // Delegate rating-star markup to the shared renderer (single source of
            // truth: assets/js/frontend/rating-render.js, mirrors PHP render_rating_html).
            if (window.YayRevRatingRender) {
                $rating.html(window.YayRevRatingRender.render(review.rating, review.ratingType));
            }

            // Badges (verified + custom badges from badge system)
            const $badges = this.$reviewPanel.find('.yayrev-gallery-review-badges');
            $badges.empty();

            // Add verified badge if enabled and verified (shared .yayrev-verified-badge design)
            const showVerifiedBadge = window.yayrevGallerySettings?.showVerifiedBadge;
            if (showVerifiedBadge && review.verified) {
                $badges.append(`
                    <span class="yayrev-verified-badge">
                        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M13.6894 6.11822L12.7373 5.0125C12.5553 4.80255 12.4083 4.41065 12.4083 4.13072V2.94101C12.4083 2.1992 11.7992 1.59035 11.0572 1.59035H9.86711C9.5941 1.59035 9.19507 1.44339 8.98506 1.26143L7.87899 0.309673C7.39596 -0.103224 6.60491 -0.103224 6.11488 0.309673L5.01581 1.26843C4.8058 1.44339 4.40677 1.59035 4.13376 1.59035H2.92268C2.18064 1.59035 1.5716 2.1992 1.5716 2.94101V4.13772C1.5716 4.41065 1.42459 4.80255 1.24958 5.0125L0.304519 6.12522C-0.101506 6.6081 -0.101506 7.3919 0.304519 7.87478L1.24958 8.9875C1.42459 9.19745 1.5716 9.58935 1.5716 9.86228V11.059C1.5716 11.8008 2.18064 12.4096 2.92268 12.4096H4.13376C4.40677 12.4096 4.8058 12.5566 5.01581 12.7386L6.12188 13.6903C6.60491 14.1032 7.39596 14.1032 7.88599 13.6903L8.99206 12.7386C9.20207 12.5566 9.5941 12.4096 9.87411 12.4096H11.0642C11.8062 12.4096 12.4153 11.8008 12.4153 11.059V9.86928C12.4153 9.59635 12.5623 9.19745 12.7443 8.9875L13.6964 7.88178C14.1024 7.3989 14.1024 6.6011 13.6894 6.11822ZM9.90911 5.67733L6.5279 9.05748C6.4299 9.15546 6.29689 9.21145 6.15688 9.21145C6.01687 9.21145 5.88387 9.15546 5.78586 9.05748L4.09175 7.36391C3.88874 7.16096 3.88874 6.82504 4.09175 6.62209C4.29477 6.41915 4.63079 6.41915 4.8338 6.62209L6.15688 7.94476L9.16707 4.93552C9.37008 4.73257 9.7061 4.73257 9.90911 4.93552C10.1121 5.13847 10.1121 5.47438 9.90911 5.67733Z" fill="#088D59"/></svg>
                        <span>${yayrevGalleryI18n?.verified || 'Verified'}</span>
                    </span>
                `);
            }

            // Add custom badges from badge system (show ALL badges in lightbox - no limit)
            if (review.badges && Array.isArray(review.badges) && review.badges.length > 0) {
                review.badges.forEach(badge => {
                    const icon = badge.icon ? `<span class="yayrev-gallery-badge__icon">${badge.icon}</span>` : '';
                    $badges.append(`
                        <span class="yayrev-gallery-badge" style="--badge-color: ${badge.color || '#6b7280'};" title="${badge.name}">
                            ${icon}
                            <span class="yayrev-gallery-badge__label">${badge.name}</span>
                        </span>
                    `);
                });
            }

            // Variation attributes
            const $variationAttributes = this.$reviewPanel.find('.yayrev-gallery-review-variation-attributes');
            if (review.variationAttributes) {
                $variationAttributes.text(review.variationAttributes).show();
            } else {
                $variationAttributes.hide();
            }

            // Title (respect display.show_review_title setting)
            const $title = this.$reviewPanel.find('.yayrev-gallery-review-title');
            const showReviewTitle = window.yayrevGallerySettings?.showReviewTitle !== false;
            if (showReviewTitle && review.title) {
                $title.text(review.title).show();
            } else {
                $title.hide();
            }

            // Review text
            this.$reviewPanel.find('.yayrev-gallery-review-text').html(review.content);

            // Store replies: cards on a thread line, like review-display/store-reply.php.
            // Store-review payloads still send a single `reply` (or null).
            const replies = Array.isArray(review.replies) ? review.replies : (review.reply ? [review.reply] : []);
            const $replies = this.$reviewPanel.find('.yayrev-gallery-review-replies').empty();
            replies.forEach((reply) => {
                const $date = $('<span class="yayrev-gallery-review-reply-date"></span>');
                reply.dateHtml ? $date.html(reply.dateHtml) : $date.text(reply.date || '');
                $('<div class="yayrev-gallery-review-reply"></div>')
                    .append(
                        $('<div class="yayrev-gallery-review-reply-person"></div>').append(
                            $('<span class="yayrev-gallery-review-reply-mark" aria-hidden="true"></span>').html(STORE_ICON),
                            $('<div class="yayrev-gallery-review-reply-meta"></div>').append(
                                $('<span class="yayrev-gallery-review-reply-author"></span>').text(reply.author || ''),
                                $date
                            )
                        ),
                        $('<div class="yayrev-gallery-review-reply-content"></div>').html(reply.content || '')
                    )
                    .appendTo($replies);
            });
            $replies.toggle(replies.length > 0);

            // Product footer
            const $product = this.$reviewPanel.closest('.yayrev-gallery-review-panel').find('.yayrev-gallery-review-product');
            if (review.product && review.product.url) {
                $product.find('.yayrev-gallery-review-product__img').attr('src', review.product.image || '').attr('alt', review.product.name || '').toggle(!!review.product.image);
                $product.find('.yayrev-gallery-review-product__name').text(review.product.name || '');
                $product.find('.yayrev-gallery-review-product__link').attr('href', review.product.url);
                $product.show();
            } else {
                $product.hide();
            }
        },

        /**
         * Toggle video play/pause
         */
        toggleVideo: function() {
            const $video = this.$mediaPanel.find('video');
            if ($video.length) {
                if ($video[0].paused) {
                    $video[0].play();
                } else {
                    $video[0].pause();
                }
            }
        },

        /**
         * Build thumbnails strip
         */
        buildThumbnails: function() {
            const self = this;
            this.$thumbnails.empty();

            if (this.mediaItems.length <= 1) {
                this.$thumbnails.hide();
                return;
            }

            this.$thumbnails.show();

            this.mediaItems.forEach(function(item, index) {
                const $thumb = $('<button type="button" class="yayrev-gallery-thumb"></button>')
                    .attr('data-index', index)
                    .attr('aria-label', 'View item ' + (index + 1));

                const thumbnail = item.thumbnail || self.getVideoPlaceholder();

                if (item.type === 'video') {
                    $thumb.addClass('is-video');
                    $thumb.attr('data-video-url', item.url);
                    $thumb.html(`
                        <img src="${thumbnail}" alt="" />
                        <span class="yayrev-gallery-thumb-play">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5,3 19,12 5,21"/>
                            </svg>
                        </span>
                    `);

                    // Extract thumbnail if no custom one
                    if (!item.thumbnail && window.YayRevVideoThumbnail) {
                        window.YayRevVideoThumbnail.extractThumbnail(item.url)
                            .then(dataUrl => {
                                $thumb.find('img').attr('src', dataUrl);
                            })
                            .catch(() => {});
                    }
                } else {
                    $thumb.html(`<img src="${item.thumbnail}" alt="" />`);
                }

                if (index === self.currentIndex) {
                    $thumb.addClass('is-active');
                }

                self.$thumbnails.append($thumb);
            });
        },

        /**
         * Get video placeholder SVG
         */
        getVideoPlaceholder: function() {
            return 'data:image/svg+xml,' + encodeURIComponent(`
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100">
                    <rect fill="#e5e7eb" width="100" height="100"/>
                    <polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/>
                </svg>
            `.trim());
        },

        /**
         * Update thumbnails active state
         */
        updateThumbnails: function() {
            this.$thumbnails.find('.yayrev-gallery-thumb')
                .removeClass('is-active')
                .eq(this.currentIndex)
                .addClass('is-active');

            // Scroll thumbnail into view
            const $active = this.$thumbnails.find('.is-active');
            if ($active.length) {
                $active[0].scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                    inline: 'center'
                });
            }
        },

        /**
         * Update counter display
         */
        updateCounter: function() {
            this.$counter.find('.yayrev-gallery-current').text(this.currentIndex + 1);
            this.$counter.find('.yayrev-gallery-total').text(this.mediaItems.length);
        },

        /**
         * Update navigation buttons visibility
         */
        updateNavigation: function() {
            const $prev = this.$modal.find('.yayrev-gallery-prev');
            const $next = this.$modal.find('.yayrev-gallery-next');

            if (this.mediaItems.length <= 1) {
                $prev.hide();
                $next.hide();
            } else {
                $prev.show();
                $next.show();
            }
        },

        /**
         * Check if viewport is in mobile (≤480px)
         */
        isMobile: function() {
            return window.innerWidth <= 480;
        },

        /**
         * Reset to default image-view state
         */
        resetMobileState: function() {
            this.contentExpanded = false;
            this.$modal.find('.yayrev-gallery-container').removeClass('is-content-expanded');
        },

        /**
         * Expand review panel to content-view state
         */
        expandContent: function() {
            this.contentExpanded = true;
            this.$modal.find('.yayrev-gallery-container').addClass('is-content-expanded');
        },

        /**
         * Collapse review panel to image-view state
         */
        collapseContent: function() {
            this.contentExpanded = false;
            this.$modal.find('.yayrev-gallery-container').removeClass('is-content-expanded');
        },

        /**
         * Handle vertical touch swipe (review panel — expand/collapse)
         */
        handleVerticalSwipe: function() {
            if (!this.isMobile()) return;

            const threshold = 40; // minimum swipe distance
            const diff = this.touchStartY - this.touchEndY;

            if (Math.abs(diff) < threshold) return;

            if (diff > 0) {
                // Swiped up - expand content
                this.expandContent();
            } else {
                // Swiped down - collapse content
                this.collapseContent();
            }
        },

        /**
         * Handle touch swipe
         */
        handleSwipe: function() {
            const threshold = 50; // minimum swipe distance
            const diff = this.touchStartX - this.touchEndX;

            if (Math.abs(diff) < threshold) return;

            if (diff > 0) {
                // Swiped left - next
                this.next();
            } else {
                // Swiped right - prev
                this.prev();
            }
        }
    };

    // Initialize on document ready
    $(function() {
        YayRevGallery.init();
    });

    // Expose for external use
    window.YayRevGallery = YayRevGallery;

})(jQuery);
