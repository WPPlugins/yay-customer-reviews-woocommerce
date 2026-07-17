/**
 * YayReviews - Shared frontend rating-star renderer.
 *
 * SINGLE JS MIRROR of PHP `YayRev\Services\RatingTypeService::render_rating_html()`.
 * This is the ONE place the frontend builds rating-star markup from a rating +
 * rating-type payload. media-gallery.js, social-proof-popup.js and
 * my-account-reviews.js all delegate here — do NOT reintroduce inline star loops.
 *
 * IMPORTANT: if you change the markup here, keep it consistent with the PHP
 * renderer (RatingTypeService::render_rating_html) so server-rendered and
 * client-rendered stars stay identical. See the plan:
 * plans/260707-0912-star-render-consolidation/.
 *
 * @param {number} rating      WooCommerce rating (1-5).
 * @param {object|null} ratingType  Payload: {type, levels, displayMode, icons,
 *                                   labels, showLabel, displayLevel}. When null,
 *                                   renders the default 5-star SVG fallback.
 * @returns {string} HTML string (caller injects via innerHTML / jQuery .html()).
 *
 * @package YayReviews
 */
(function (root) {
    'use strict';

    function renderIconMarkup(icon) {
        if (!icon) return '';
        icon = icon.trim();

        const isImage = icon !== '' && /^(https?:\/\/|\/\/|\/)/.test(icon);
        if (isImage) {
            return `<img src="${icon}" alt="" class="yayrev-rating-icon-image" />`;
        }

        return icon;
    }

    function render(rating, ratingType) {
        const parts = [];
        const append = (html) => parts.push(html);

        if (rating && ratingType) {
            const displayLevel = ratingType.displayLevel || rating;
            const levels = ratingType.levels || 5;
            const displayMode = ratingType.displayMode || 'progressive';
            const icons = ratingType.icons || {};
            const labels = ratingType.labels || {};

            if (displayMode === 'single') {
                const icon = icons[displayLevel] || '⭐';
                const label = labels[displayLevel] || '';
                const iconMarkup = renderIconMarkup(icon);

                if (ratingType.type === 'emoji') {
                    append(`
                            <span class="yayrev-rating-icon yayrev-rating-icon--filled" title="${label}">
                                ${iconMarkup}
                            </span>
                        `);
                } else if (ratingType.type === 'lucide') {
                    append(`
                            <span class="yayrev-rating-icon yayrev-rating-icon--filled yayrev-rating-icon--lucide" data-icon="${icon}" title="${label}">
                                ${iconMarkup}
                            </span>
                        `);
                } else {
                    append(`
                            <svg class="yayrev-star filled" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2">
                                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                            </svg>
                        `);
                }
            } else {
                for (let level = 1; level <= levels; level++) {
                    const isFilled = level <= displayLevel;
                    const icon = icons[level] || '⭐';
                    const label = labels[level] || '';
                    const className = isFilled ? 'filled' : 'empty';
                    const iconMarkup = renderIconMarkup(icon);

                    if (ratingType.type === 'emoji') {
                        append(`
                                <span class="yayrev-rating-icon yayrev-rating-icon--${className}" title="${label}">
                                    ${iconMarkup}
                                </span>
                            `);
                    } else if (ratingType.type === 'lucide') {
                        append(`
                                <span class="yayrev-rating-icon yayrev-rating-icon--${className} yayrev-rating-icon--lucide" data-icon="${icon}" title="${label}">
                                    ${iconMarkup}
                                </span>
                            `);
                    } else {
                        const fill = isFilled ? 'currentColor' : 'none';
                        append(`
                                <svg class="yayrev-star ${className}" width="18" height="18" viewBox="0 0 24 24" fill="${fill}" stroke="currentColor" stroke-width="2">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            `);
                    }
                }
            }

            if (ratingType.showLabel && labels[displayLevel]) {
                append(`
                        <span class="yayrev-rating-label">${labels[displayLevel]}</span>
                    `);
            }
        } else if (rating) {
            for (let i = 1; i <= 5; i++) {
                const starClass = i <= rating ? 'filled' : 'empty';
                append(`
                        <svg class="yayrev-star ${starClass}" width="18" height="18" viewBox="0 0 24 24" fill="${i <= rating ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                        </svg>
                    `);
            }
        }

        return parts.join('');
    }

    root.YayRevRatingRender = { render: render };
})(typeof window !== 'undefined' ? window : globalThis);
