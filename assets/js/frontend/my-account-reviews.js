/**
 * My Account Reviews - AJAX Pagination & Inline Editing
 */
(function($) {
    'use strict';

    const MyAccountReviews = {
        config: null,
        isLoading: false,
        currentPage: 1,

        init: function() {
            this.config = window.yayrevMyAccount || {};
            this.currentPage = parseInt($('.yayrev-my-reviews').data('page') || 1);
            this.bindEvents();
        },

        bindEvents: function() {
            // Load more
            $(document).on('click', '#yayrev-load-more', this.loadMore.bind(this));

            // Edit button
            $(document).on('click', '.yayrev-my-review__edit-btn', this.showEditForm.bind(this));

            // Cancel edit
            $(document).on('click', '.yayrev-edit-cancel', this.hideEditForm.bind(this));

            // Save edit
            $(document).on('click', '.yayrev-edit-save', this.saveEdit.bind(this));
        },

        // ==================== PAGINATION ====================

        loadMore: function(e) {
            e.preventDefault();

            if (this.isLoading) {
                return;
            }

            const $button = $(e.currentTarget);
            const nextPage = this.currentPage + 1;

            this.setLoading(true, $button);

            $.ajax({
                url: this.config.restUrl,
                method: 'GET',
                data: {
                    page: nextPage,
                    per_page: 10
                },
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', this.config.nonce);
                }.bind(this)
            })
            .done(function(response) {
                if (response.reviews && response.reviews.length > 0) {
                    this.appendReviews(response.reviews);
                    this.currentPage = nextPage;
                    $button.data('page', nextPage);

                    if (!response.has_more) {
                        this.hideLoadMore($button);
                    }
                } else {
                    this.hideLoadMore($button);
                }
            }.bind(this))
            .fail(function() {
                this.showError(this.config.i18n?.error || 'Failed to load reviews');
            }.bind(this))
            .always(function() {
                this.setLoading(false, $button);
            }.bind(this));
        },

        setLoading: function(loading, $button) {
            this.isLoading = loading;

            if (loading) {
                $button.prop('disabled', true).text(this.config.i18n?.loading || 'Loading...');
            } else {
                $button.prop('disabled', false).text(this.config.i18n?.loadMore || 'Load More');
            }
        },

        appendReviews: function(reviews) {
            const $list = $('#yayrev-reviews-list');

            reviews.forEach(function(review) {
                $list.append(this.renderReview(review));
            }.bind(this));
        },

        renderReview: function(review) {
            const statusClasses = {
                'approved': 'yayrev-status--approved',
                'pending': 'yayrev-status--pending',
                'spam': 'yayrev-status--spam'
            };
            const statusLabels = {
                'approved': this.config.i18n?.published || 'Published',
                'pending': this.config.i18n?.pending || 'Pending Approval',
                'spam': this.config.i18n?.spam || 'Spam'
            };

            let editForm = '';
            let editButton = '';

            if (review.can_edit) {
                const rt = review.rating_type || { levels: 5, display_mode: 'progressive', icons: {}, labels: {}, current_level: review.rating };
                const instanceId = 'edit-rating-' + review.id;
                editForm = `
                    <div class="yayrev-my-review__edit-form" style="display: none;"
                         data-rating-type='${JSON.stringify(rt)}'
                         data-current-level="${rt.current_level}"
                         data-wc-rating="${review.rating}">
                        <div class="yayrev-edit-rating">
                            <label>${this.config.i18n?.rating || 'Rating'}</label>
                            ${this.renderRatingInput(rt, instanceId)}
                            <input type="hidden" name="rating" value="${review.rating}">
                        </div>
                        <div class="yayrev-edit-content">
                            <label>${this.config.i18n?.review || 'Review'}</label>
                            <textarea name="content" rows="4">${this.escapeHtml(review.content)}</textarea>
                        </div>
                        <div class="yayrev-edit-actions">
                            <button type="button" class="button yayrev-edit-cancel">${this.config.i18n?.cancel || 'Cancel'}</button>
                            <button type="button" class="button button-primary yayrev-edit-save">${this.config.i18n?.saveChanges || 'Save Changes'}</button>
                        </div>
                    </div>
                `;
                editButton = `<button type="button" class="yayrev-my-review__edit-btn">${this.config.i18n?.edit || 'Edit'}</button>`;
            }

            let html = `
                <div class="yayrev-my-review${review.is_reply ? ' yayrev-my-review--reply' : ''}" data-review-id="${this.escapeHtml(review.id)}">
                    <div class="yayrev-my-review__product">
                        ${review.product.image ? `
                            <a href="${this.escapeHtml(review.product.permalink)}" class="yayrev-my-review__image">
                                <img src="${this.escapeHtml(review.product.image)}" alt="${this.escapeHtml(review.product.name)}">
                            </a>
                        ` : ''}
                        <div class="yayrev-my-review__product-info">
                            <a href="${this.escapeHtml(review.product.permalink)}" class="yayrev-my-review__product-name">
                                ${this.escapeHtml(review.product.name)}
                            </a>
                            ${review.is_reply ? '' : `
                            <div class="yayrev-my-review__rating">
                                ${review.rating_html || this.renderStars(review.rating)}
                            </div>
                            `}
                        </div>
                    </div>
                    ${this.renderType(review)}
                    <div class="yayrev-my-review__content yayrev-my-review__display">
                        ${review.title ? `<h4 class="yayrev-my-review__title">${this.escapeHtml(review.title)}</h4>` : ''}
                        <p class="yayrev-my-review__text">${review.content}</p>
                    </div>
                    ${editForm}
                    <div class="yayrev-my-review__meta">
                        <span class="yayrev-my-review__date">${this.escapeHtml(review.date_formatted)}</span>
                        <span class="yayrev-my-review__status ${statusClasses[review.status] || ''}">
                            ${statusLabels[review.status] || review.status}
                        </span>
                        ${review.reply_count ? this.renderReplyCount(review) : ''}
                        ${review.reward ? this.renderReward(review.reward) : ''}
                        ${editButton}
                    </div>
                    ${review.store_reply ? this.renderStoreReply(review.store_reply, review) : ''}
                    ${review.view_url ? this.renderViewLink(review.view_url) : ''}
                </div>
            `;

            return html;
        },

        // Fallback when the server omits rating_html. Delegates to the shared
        // renderer (rating-render.js) so the frontend has a single star-render
        // implementation. No rating-type payload here → default 5-star markup.
        renderStars: function(rating) {
            if (window.YayRevRatingRender) {
                return window.YayRevRatingRender.render(rating, null);
            }
            return '';
        },

        /**
         * Render the shared rating input component HTML
         * Mirrors the PHP template: components/rating-input.php
         */
        renderRatingInput: function(ratingType, instanceId) {
            const levels = ratingType.levels || 5;
            const displayMode = ratingType.display_mode || 'progressive';
            const icons = ratingType.icons || {};
            const labels = ratingType.labels || {};
            const showLabel = ratingType.show_label || false;

            let options = '';
            for (let i = 1; i <= levels; i++) {
                const icon = icons[i] || '⭐';
                const label = labels[i] || '';
                const ariaLabel = label || `Rating ${i} of ${levels}`;
                options += `
                    <button type="button"
                            class="yayrev-rating-input__option"
                            data-value="${i}"
                            data-label="${this.escapeHtml(label)}"
                            role="radio"
                            tabindex="${i === 1 ? '0' : '-1'}"
                            aria-checked="false"
                            aria-label="${this.escapeHtml(ariaLabel)}">
                        <span class="yayrev-rating-input__icon">${this.escapeHtml(icon)}</span>
                    </button>`;
            }

            let changeBtn = '';
            if (displayMode === 'single') {
                changeBtn = `<button type="button" class="yayrev-rating-input__change" style="display: none;">${this.config.i18n?.change || 'Change'}</button>`;
            }

            let labelEl = '';
            if (showLabel) {
                labelEl = `<span class="yayrev-rating-input__selected-label" aria-live="polite"></span>`;
            }

            return `
                <div class="yayrev-rating-input yayrev-rating-input--${displayMode}"
                     id="${instanceId}"
                     data-levels="${levels}"
                     data-display-mode="${displayMode}"
                     data-icons='${JSON.stringify(icons)}'
                     data-labels='${JSON.stringify(labels)}'
                     data-show-label="${showLabel}"
                     role="radiogroup"
                     aria-label="Rating">
                    ${options}
                    ${changeBtn}
                    <input type="hidden" name="rating_level" value="" required>
                </div>
                ${labelEl}
            `;
        },

        renderViewLink: function(url) {
            return `<a href="${this.escapeHtml(url)}" class="yayrev-my-review__view">${this.config.i18n?.viewDetails || 'View details'}</a>`;
        },

        // Mirrors the review/reply type row (and the replied-to review excerpt)
        // in templates/my-account/reviews.php.
        renderType: function(review) {
            const i18n = this.config.i18n || {};
            if (!review.is_reply || !review.parent) {
                return `
                    <div class="yayrev-my-review__type">
                        <span class="yayrev-my-review__type-badge">${this.escapeHtml(i18n.yourReview || 'Your review')}</span>
                    </div>
                `;
            }
            const target = review.parent.is_own
                ? (i18n.replyTargetOwn || 'to your review')
                : (i18n.replyTarget || 'to %s\'s review').replace('%s', review.parent.author);
            return `
                <div class="yayrev-my-review__type">
                    <span class="yayrev-my-review__type-badge yayrev-my-review__type-badge--reply">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17 4 12l5-5"></path><path d="M20 18v-2a4 4 0 0 0-4-4H4"></path></svg>
                        ${this.escapeHtml(i18n.yourReply || 'Your reply')}
                    </span>
                    <span class="yayrev-my-review__type-target">${this.escapeHtml(target)}</span>
                </div>
                <a href="${this.escapeHtml(review.parent.url)}" class="yayrev-my-review__parent">
                    <span class="yayrev-my-review__parent-excerpt">${this.escapeHtml(review.parent.excerpt)}</span>
                </a>
            `;
        },

        // Mirrors the reply count pill in templates/my-account/reviews.php.
        renderReplyCount: function(review) {
            return `
                <span class="yayrev-my-review__reply-count">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    ${this.escapeHtml(review.reply_count_label)}
                </span>
            `;
        },

        // Mirrors the reply block in templates/my-account/reviews.php.
        renderStoreReply: function(reply, review) {
            const i18n = this.config.i18n || {};
            const count = parseInt(review.reply_count, 10) || 1;
            const badge = count > 1 ? (i18n.latestStoreReply || 'Latest store reply') : (i18n.storeReply || 'Store reply');
            const more = count > 1 && review.view_url
                ? `<a href="${this.escapeHtml(review.view_url)}" class="yayrev-my-review__reply-more">${this.escapeHtml((i18n.viewAllReplies || 'View all %d replies').replace('%d', count))}</a>`
                : '';
            return `
                <div class="yayrev-my-review__reply" role="group" aria-label="${this.escapeHtml(i18n.replyFromStore || 'Reply from the store')}">
                    <div class="yayrev-my-review__reply-header">
                        <span class="yayrev-my-review__reply-badge">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9 4.5 4h15L21 9"></path><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"></path><path d="M5 11.5V20h14v-8.5"></path><path d="M10 20v-5h4v5"></path></svg>
                            ${this.escapeHtml(badge)}
                        </span>
                        <span class="yayrev-my-review__reply-author">${this.escapeHtml(reply.author)}</span>
                        <span class="yayrev-my-review__reply-date">${this.escapeHtml(reply.date_formatted)}</span>
                    </div>
                    <div class="yayrev-my-review__reply-text">${reply.content}</div>
                    ${more}
                </div>
            `;
        },

        // Compact "Rewarded" badge shown next to the status pill, regardless
        // of the underlying claim status - mirrors the PHP template
        // (templates/my-account/reviews.php). Icon matches the "sent" icon
        // used by the full badge in components/reward-badge.php.
        renderReward: function(reward) {
            return `
                <a href="${this.escapeHtml(reward.detail_url)}" class="yayrev-my-review__reward-badge">
                    <span class="yayrev-my-review__reward-badge-icon">🎁</span>${this.config.i18n?.rewarded || 'Rewarded'}
                </a>
            `;
        },

        hideLoadMore: function($button) {
            $button.closest('.yayrev-my-reviews__load-more').fadeOut();
        },

        // ==================== INLINE EDITING ====================

        showEditForm: function(e) {
            e.preventDefault();
            const $review = $(e.currentTarget).closest('.yayrev-my-review');
            const $form = $review.find('.yayrev-my-review__edit-form');

            $review.find('.yayrev-my-review__display').hide();
            $form.slideDown(200);
            $review.find('.yayrev-my-review__edit-btn').hide();

            // Initialize rating selector if not already done
            this.initEditRatingSelector($form);
        },

        /**
         * Initialize the shared rating selector for edit form
         */
        initEditRatingSelector: function($form) {
            const container = $form.find('.yayrev-rating-input')[0];
            if (!container || container._yayrevSelector) return;

            if (typeof YayRevRatingSelector === 'undefined') {
                console.error('YayReviews: YayRevRatingSelector not loaded');
                return;
            }

            const selector = new YayRevRatingSelector(container);
            container._yayrevSelector = selector;

            // Set initial value from data attribute
            const currentLevel = parseInt($form.data('current-level')) || 0;
            if (currentLevel > 0) {
                selector.setValue(currentLevel);
            }

            // Sync to WC rating hidden input
            const ratingType = $form.data('rating-type') || {};
            const levels = ratingType.levels || 5;

            selector.on('change', function(detail) {
                const wcRating = this.levelToWcRating(detail.value, levels);
                $form.find('input[name="rating"]').val(wcRating);
            }.bind(this));
        },

        hideEditForm: function(e) {
            e.preventDefault();
            const $review = $(e.currentTarget).closest('.yayrev-my-review');
            $review.find('.yayrev-my-review__edit-form').slideUp(200, function() {
                $review.find('.yayrev-my-review__display').show();
                $review.find('.yayrev-my-review__edit-btn').show();
            });
        },

        /**
         * Convert display level to WooCommerce rating (1-5)
         */
        levelToWcRating: function(level, levels) {
            if (levels === 5) {
                return level;
            }
            // Map level to 1-5 scale
            // e.g., 3-level: 1->2, 2->3, 3->5
            // e.g., 4-level: 1->1, 2->2, 3->4, 4->5
            const mapping = {
                3: { 1: 2, 2: 3, 3: 5 },
                4: { 1: 1, 2: 2, 3: 4, 4: 5 }
            };
            return mapping[levels]?.[level] || level;
        },

        saveEdit: function(e) {
            e.preventDefault();
            const $button = $(e.currentTarget);
            const $review = $button.closest('.yayrev-my-review');
            const reviewId = $review.data('review-id');
            const $form = $review.find('.yayrev-my-review__edit-form');

            const rating = parseInt($form.find('input[name="rating"]').val());
            const content = $form.find('textarea[name="content"]').val().trim();

            if (!content) {
                this.showError(this.config.i18n?.contentRequired || 'Review content is required');
                return;
            }

            // Disable button
            $button.prop('disabled', true).text(this.config.i18n?.saving || 'Saving...');

            $.ajax({
                url: this.config.reviewsApiUrl + '/' + reviewId,
                method: 'PUT',
                data: JSON.stringify({
                    rating: rating,
                    content: content
                }),
                contentType: 'application/json',
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', this.config.nonce);
                }.bind(this)
            })
            .done(function(response) {
                if (response.success) {
                    // Update content display
                    $review.find('.yayrev-my-review__text').html(content);

                    // Update rating display with fresh HTML from server if available
                    const $ratingDisplay = $review.find('.yayrev-my-review__rating');
                    if (response.rating_html) {
                        $ratingDisplay.html(response.rating_html);
                    } else {
                        // Fallback: update icons manually
                        const ratingLevel = parseInt($form.find('input[name="rating_level"]').val()) || rating;
                        const displayMode = $form.find('.yayrev-edit-stars').hasClass('yayrev-edit-stars--single') ? 'single' : 'progressive';

                        const $customIcons = $ratingDisplay.find('.yayrev-rating-icon');
                        if ($customIcons.length > 0) {
                            $customIcons.each(function(index) {
                                const $icon = $(this);
                                const iconValue = parseInt($icon.data('value')) || (index + 1);

                                if (displayMode === 'single') {
                                    $icon.toggleClass('yayrev-rating-icon--filled', iconValue === ratingLevel);
                                    $icon.toggleClass('yayrev-rating-icon--empty', iconValue !== ratingLevel);
                                } else {
                                    $icon.toggleClass('yayrev-rating-icon--filled', iconValue <= ratingLevel);
                                    $icon.toggleClass('yayrev-rating-icon--empty', iconValue > ratingLevel);
                                }
                            });
                        } else {
                            $ratingDisplay.find('.star').each(function(index) {
                                $(this).toggleClass('star--filled', index < rating);
                            });
                        }
                    }

                    // Hide form
                    this.hideEditForm({ preventDefault: function(){}, currentTarget: $button });

                    this.showSuccess(this.config.i18n?.saved || 'Review updated successfully');
                } else {
                    this.showError(response.message || this.config.i18n?.saveFailed || 'Failed to save');
                }
            }.bind(this))
            .fail(function(xhr) {
                const response = xhr.responseJSON;
                this.showError(response?.message || this.config.i18n?.saveFailed || 'Failed to save');
            }.bind(this))
            .always(function() {
                $button.prop('disabled', false).text(this.config.i18n?.saveChanges || 'Save Changes');
            }.bind(this));
        },

        // ==================== UTILITIES ====================

        showError: function(message) {
            alert(message);
        },

        showSuccess: function(message) {
            // Could use a toast notification here
            // For now just log it
            console.log(message);
        },

        escapeHtml: function(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
    };

    $(document).ready(function() {
        MyAccountReviews.init();
    });

})(jQuery);
