/**
 * YayReviews - Media Gallery (Amazon-style Split Lightbox)
 *
 * Left panel: Media (image/video)
 * Right panel: Review information
 */
(function($) {
    'use strict';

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

                                <div class="yayrev-gallery-review-reply" style="display: none;">
                                    <div class="yayrev-gallery-review-reply-header">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                                        </svg>
                                        <span class="yayrev-gallery-review-reply-author"></span>
                                        <span class="yayrev-gallery-review-reply-date"></span>
                                    </div>
                                    <blockquote class="yayrev-gallery-review-reply-content"></blockquote>
                                </div>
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

            // Click on product media item to open gallery
            $(document).on('click', '.yayrev-product-media-item', function(e) {
                e.preventDefault();
                const $item = $(this);
                const $container = $item.closest('.yayrev-product-media');
                const index = parseInt($item.data('index'), 10);

                self.loadMediaFromContainer($container, '.yayrev-product-media-data');
                self.open(index);
            });

            // View all product media - opens grid modal first
            $(document).on('click', '.yayrev-product-media-view-all, .yayrev-product-media-more', function(e) {
                e.preventDefault();
                e.stopPropagation();
                let $container = $(this).closest('.yayrev-product-media');

                // "See All" button lives outside .yayrev-product-media grid,
                // so fall back to finding the grid within the shared parent wrapper
                if (!$container.length) {
                    $container = $(this).closest('.yayrev-store-media, .yayrev-product-media-section')
                        .find('.yayrev-product-media');
                }

                self.loadMediaFromContainer($container, '.yayrev-product-media-data');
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
                const $card = $container.closest('.yayrev-review-card, .yayrev-widget-review, .yayrev-store-review, .yayrev-store-media, [id^="li-comment-"]');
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
            this.$modal.find('.yayrev-gallery-close').first().focus();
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

            // Avatar (supports gravatar or initials based on settings)
            const $avatarWrap = this.$reviewPanel.find('.yayrev-gallery-review-avatar-wrap');
            $avatarWrap.empty();
            if (review.avatar) {
                if (review.avatar.type === 'initials') {
                    // Render initials avatar
                    $avatarWrap.html(`
                        <span class="yayrev-avatar-initials" style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:50%;background-color:#6366f1;color:#fff;font-size:19px;font-weight:600;">
                            ${review.avatar.initial}
                        </span>
                    `);
                } else {
                    // Render gravatar image
                    $avatarWrap.html(`<img class="yayrev-gallery-review-avatar" src="${review.avatar.url}" alt="${review.author}" />`);
                }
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

            // Date (respect display.show_review_date setting, already formatted by PHP)
            const $date = this.$reviewPanel.find('.yayrev-gallery-review-date');
            const showReviewDate = window.yayrevGallerySettings?.showReviewDate !== false && window.yayrevGallerySettings?.showReviewDate !== '';
            if (showReviewDate && review.date) {
                $date.text(review.date).show();
            } else {
                $date.hide();
            }

            // Rating (supports custom rating types)
            const $rating = this.$reviewPanel.find('.yayrev-gallery-review-rating');
            $rating.empty();

            if (review.rating && review.ratingType) {
                const ratingType = review.ratingType;
                const displayLevel = ratingType.displayLevel || review.rating;
                const levels = ratingType.levels || 5;
                const displayMode = ratingType.displayMode || 'progressive';
                const icons = ratingType.icons || {};
                const labels = ratingType.labels || {};
                const renderIconMarkup = (icon) => {
                    if (!icon) return '';
                    icon = icon.trim();
                
                    const isImage = icon !== '' && /^(https?:\/\/|\/\/|\/)/.test(icon);
                    if (isImage) {
                        return `<img src="${icon}" alt="" class="yayrev-rating-icon-image" />`;
                    }
                
                    return icon;
                };

                // Render rating icons based on display mode
                if (displayMode === 'single') {
                    // Single mode: show only the selected icon
                    const icon = icons[displayLevel] || '⭐';
                    const label = labels[displayLevel] || '';
                    const iconMarkup = renderIconMarkup(icon);

                    if (ratingType.type === 'emoji') {
                        $rating.append(`
                            <span class="yayrev-rating-icon yayrev-rating-icon--filled" title="${label}">
                                ${iconMarkup}
                            </span>
                        `);
                    } else if (ratingType.type === 'lucide') {
                        $rating.append(`
                            <span class="yayrev-rating-icon yayrev-rating-icon--filled yayrev-rating-icon--lucide" data-icon="${icon}" title="${label}">
                                ${iconMarkup}
                            </span>
                        `);
                    } else {
                        $rating.append(`
                            <svg class="yayrev-star filled" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2">
                                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                            </svg>
                        `);
                    }
                } else {
                    // Progressive mode: show all icons with filled/empty states
                    for (let level = 1; level <= levels; level++) {
                        const isFilled = level <= displayLevel;
                        const icon = icons[level] || '⭐';
                        const label = labels[level] || '';
                        const className = isFilled ? 'filled' : 'empty';
                        const iconMarkup = renderIconMarkup(icon);

                        if (ratingType.type === 'emoji') {
                            $rating.append(`
                                <span class="yayrev-rating-icon yayrev-rating-icon--${className}" title="${label}">
                                    ${iconMarkup}
                                </span>
                            `);
                        } else if (ratingType.type === 'lucide') {
                            $rating.append(`
                                <span class="yayrev-rating-icon yayrev-rating-icon--${className} yayrev-rating-icon--lucide" data-icon="${icon}" title="${label}">
                                    ${iconMarkup}
                                </span>
                            `);
                        } else {
                            const fill = isFilled ? 'currentColor' : 'none';
                            $rating.append(`
                                <svg class="yayrev-star ${className}" width="18" height="18" viewBox="0 0 24 24" fill="${fill}" stroke="currentColor" stroke-width="2">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            `);
                        }
                    }
                }

                // Show label if enabled
                if (ratingType.showLabel && labels[displayLevel]) {
                    $rating.append(`
                        <span class="yayrev-rating-label">${labels[displayLevel]}</span>
                    `);
                }
            } else if (review.rating) {
                // Fallback to default 5 stars (no rating type data)
                for (let i = 1; i <= 5; i++) {
                    const starClass = i <= review.rating ? 'filled' : 'empty';
                    $rating.append(`
                        <svg class="yayrev-star ${starClass}" width="18" height="18" viewBox="0 0 24 24" fill="${i <= review.rating ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                        </svg>
                    `);
                }
            }

            // Badges (verified + custom badges from badge system)
            const $badges = this.$reviewPanel.find('.yayrev-gallery-review-badges');
            $badges.empty();

            // Add verified badge if enabled and verified
            const showVerifiedBadge = window.yayrevGallerySettings?.showVerifiedBadge;
            if (showVerifiedBadge && review.verified) {
                $badges.append(`
                    <span class="yayrev-gallery-badge yayrev-gallery-badge--verified">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                        </svg>
                        <span>${yayrevGalleryI18n?.verified || 'Verified Purchase'}</span>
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

            // Store reply (quote style at the end)
            const $reply = this.$reviewPanel.find('.yayrev-gallery-review-reply');
            if (review.reply) {
                $reply.find('.yayrev-gallery-review-reply-author').text(review.reply.author);
                $reply.find('.yayrev-gallery-review-reply-date').text(review.reply.date);
                $reply.find('.yayrev-gallery-review-reply-content').html(review.reply.content);
                $reply.show();
            } else {
                $reply.hide();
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
