/**
 * YayReviews Social Proof Popup
 *
 * Displays recent review notifications as toast popups to create
 * social proof and drive product discovery.
 */
(function() {
    'use strict';

    // Bail if data not available
    if (typeof yayrevSocialProof === 'undefined') {
        return;
    }

    const { reviews, settings, i18n } = yayrevSocialProof;

    // Bail if no reviews
    if (!reviews || reviews.length === 0) {
        return;
    }

    // Check if already dismissed this session
    if (sessionStorage.getItem('yayrev_popup_dismissed') === '1') {
        return;
    }

    /**
     * Social Proof Popup Class
     */
    class SocialProofPopup {
        constructor() {
            this.reviews = this.shuffleArray([...reviews]);
            this.settings = settings;
            this.currentIndex = 0;
            this.shownCount = 0;
            this.container = null;
            this.hideTimeout = null;
            this.nextTimeout = null;
            this.hideStartedAt = 0;
            this.hideRemaining = 0;
            this.shownIds = this.getShownIds();
        }

        /**
         * Shuffle array (Fisher-Yates)
         */
        shuffleArray(array) {
            for (let i = array.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [array[i], array[j]] = [array[j], array[i]];
            }
            return array;
        }

        /**
         * Get already shown review IDs from session
         */
        getShownIds() {
            try {
                const stored = sessionStorage.getItem('yayrev_popup_shown');
                return stored ? JSON.parse(stored) : [];
            } catch {
                return [];
            }
        }

        /**
         * Mark review as shown in session
         */
        markAsShown(reviewId) {
            this.shownIds.push(reviewId);
            try {
                sessionStorage.setItem('yayrev_popup_shown', JSON.stringify(this.shownIds));
            } catch {
                // Ignore storage errors
            }
        }

        /**
         * Get next unshown review
         */
        getNextUnshownReview() {
            // Find first review not yet shown this session
            for (let i = 0; i < this.reviews.length; i++) {
                const review = this.reviews[i];
                if (!this.shownIds.includes(review.id)) {
                    return review;
                }
            }
            // All reviews shown this session
            return null;
        }

        /**
         * Initialize popup
         */
        init() {
            // Create container
            this.createContainer();

            // Start after delay
            setTimeout(() => {
                this.showNext();
            }, this.settings.delay * 1000);
        }

        /**
         * Create popup container
         */
        createContainer() {
            this.container = document.createElement('div');
            this.container.className = `yayrev-social-proof yayrev-social-proof--${this.settings.position}`;
            this.container.setAttribute('role', 'alert');
            this.container.setAttribute('aria-live', 'polite');
            document.body.appendChild(this.container);

            // Pause auto-hide countdown while hovered
            this.container.addEventListener('mouseenter', () => {
                this.pauseHideCountdown();
            });

            // Resume countdown from remaining time after hover ends
            this.container.addEventListener('mouseleave', () => {
                this.resumeHideCountdown();
            });
        }

        /**
         * Show next review
         */
        showNext() {
            // Check max limit
            if (this.shownCount >= this.settings.maxPerSession) {
                return;
            }

            // Check if dismissed
            if (sessionStorage.getItem('yayrev_popup_dismissed') === '1') {
                return;
            }

            // Get next unshown review
            const review = this.getNextUnshownReview();
            if (!review) {
                // All reviews shown this session - stop
                return;
            }

            // Mark as shown before displaying
            this.markAsShown(review.id);

            // Build popup HTML
            this.container.innerHTML = this.buildPopupHtml(review);
            this.container.classList.add('yayrev-social-proof--visible');

            // Bind events
            this.bindEvents();

            // Increment counter
            this.shownCount++;

            // Schedule hide
            this.hideRemaining = this.settings.duration * 1000;
            this.startHideCountdown(this.hideRemaining);
        }

        /**
         * Build a localized relative-time string from a UTC epoch.
         *
         * Mirrors the PHP relative ladder (yayrev_format_date) but runs at
         * render time, so the displayed age never goes stale behind the
         * server cache / full-page cache and is timezone-proof (both sides
         * compare UTC epochs).
         */
        formatTimeAgo(timestamp) {
            // wp_localize_script stringifies scalars, so timestamp arrives as a string.
            const ts = parseInt(timestamp, 10);
            if (!ts) {
                return '';
            }

            const diff = Math.floor(Date.now() / 1000) - ts;

            // Clock skew / future timestamp guard.
            if (diff < 60) {
                return i18n.justNow;
            }

            const pick = (n, singular, plural) => (n === 1 ? singular : plural).replace('%d', n);

            if (diff < 3600) {
                return pick(Math.floor(diff / 60), i18n.minute, i18n.minutes);
            }
            if (diff < 86400) {
                return pick(Math.floor(diff / 3600), i18n.hour, i18n.hours);
            }
            if (diff < 604800) {
                return pick(Math.floor(diff / 86400), i18n.day, i18n.days);
            }
            if (diff < 2592000) {
                return pick(Math.floor(diff / 604800), i18n.week, i18n.weeks);
            }
            if (diff < 31536000) {
                return pick(Math.floor(diff / 2592000), i18n.month, i18n.months);
            }
            return pick(Math.floor(diff / 31536000), i18n.year, i18n.years);
        }

        /**
         * Build popup HTML
         */
        buildPopupHtml(review) {
            // Prefer the server-rendered per-product rating type markup
            // (emoji/image/custom, already escaped); fall back to plain stars.
            const stars = review.rating_html
                ? review.rating_html
                : this.buildStars(review.rating);
            const location = review.location ? `<span class="yayrev-social-proof__location">${this.escapeHtml(review.location)}</span>` : '';

            return `
                <button class="yayrev-social-proof__close" aria-label="Close">&times;</button>
                <a href="${this.escapeHtml(review.product_url)}" class="yayrev-social-proof__link">
                    <div class="yayrev-social-proof__header">
                        <div class="yayrev-social-proof__stars">${stars}</div>
                    </div>
                    <div class="yayrev-social-proof__content">
                        <p class="yayrev-social-proof__text">"${this.escapeHtml(review.content)}"</p>
                        <p class="yayrev-social-proof__author">
                            ${this.escapeHtml(review.author)}${location ? ' &bull; ' + location : ''}
                        </p>
                    </div>
                    <div class="yayrev-social-proof__product">
                        <img src="${this.escapeHtml(review.product_image)}" alt="" class="yayrev-social-proof__image" loading="lazy">
                        <div class="yayrev-social-proof__product-info">
                            <span class="yayrev-social-proof__product-name">${this.escapeHtml(review.product_name)}</span>
                            <span class="yayrev-social-proof__time">${this.escapeHtml(this.formatTimeAgo(review.timestamp))}</span>
                        </div>
                    </div>
                </a>
            `;
        }

        /**
         * Build star rating HTML (fallback when the server omits rating_html).
         * Delegates to the shared renderer (rating-render.js) so the frontend has
         * a single star-render implementation. No rating-type payload here, so the
         * default 5-star markup is produced.
         */
        buildStars(rating) {
            if (window.YayRevRatingRender) {
                return window.YayRevRatingRender.render(rating, null);
            }
            return '';
        }

        /**
         * Bind event listeners
         */
        bindEvents() {
            // Close button
            const closeBtn = this.container.querySelector('.yayrev-social-proof__close');
            if (closeBtn) {
                closeBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.dismiss();
                });
            }

            // Click on popup (navigate to product)
            const link = this.container.querySelector('.yayrev-social-proof__link');
            if (link) {
                link.addEventListener('click', () => {
                    this.hide();
                });
            }
        }

        /**
         * Hide current popup
         */
        hide() {
            clearTimeout(this.hideTimeout);
            this.hideRemaining = 0;
            this.hideStartedAt = 0;
            this.container.classList.remove('yayrev-social-proof--visible');

            // Schedule next popup (showNext handles all checks)
            this.nextTimeout = setTimeout(() => {
                this.showNext();
            }, this.settings.interval * 1000);
        }

        /**
         * Dismiss all popups for this session
         */
        dismiss() {
            sessionStorage.setItem('yayrev_popup_dismissed', '1');
            clearTimeout(this.hideTimeout);
            clearTimeout(this.nextTimeout);
            this.hideRemaining = 0;
            this.hideStartedAt = 0;
            this.container.classList.remove('yayrev-social-proof--visible');
        }

        /**
         * Start hide countdown
         */
        startHideCountdown(durationMs) {
            if (!durationMs || durationMs <= 0) {
                this.hide();
                return;
            }

            clearTimeout(this.hideTimeout);
            this.hideStartedAt = Date.now();
            this.hideTimeout = setTimeout(() => {
                this.hide();
            }, durationMs);
        }

        /**
         * Pause hide countdown 
         */
        pauseHideCountdown() {
            if (!this.container || !this.container.classList.contains('yayrev-social-proof--visible') || !this.hideTimeout) {
                return;
            }

            const elapsed = Date.now() - this.hideStartedAt;
            this.hideRemaining = Math.max(0, this.hideRemaining - elapsed);
            clearTimeout(this.hideTimeout);
            this.hideTimeout = null;
            this.hideStartedAt = 0;
        }

        /**
         * Resume hide countdown
         */
        resumeHideCountdown() {
            if (!this.container || !this.container.classList.contains('yayrev-social-proof--visible') || this.hideTimeout || this.hideRemaining <= 0) {
                return;
            }

            this.startHideCountdown(this.hideRemaining);
        }

        /**
         * Escape HTML to prevent XSS
         */
        escapeHtml(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            new SocialProofPopup().init();
        });
    } else {
        new SocialProofPopup().init();
    }
})();
