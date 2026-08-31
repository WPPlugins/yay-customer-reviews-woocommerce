/**
 * My Account Rewards - AJAX Pagination (list view only, no inline editing)
 */
(function($) {
    'use strict';

    const MyAccountRewards = {
        config: null,
        isLoading: false,
        currentPage: 1,

        init: function() {
            this.config = window.yayrevMyAccountRewards || {};
            this.currentPage = parseInt($('.yayrev-my-rewards').data('page') || 1);
            this.bindEvents();
        },

        bindEvents: function() {
            $(document).on('click', '#yayrev-rewards-load-more', this.loadMore.bind(this));
        },

        loadMore: function(e) {
            e.preventDefault();

            if (this.isLoading) {
                return;
            }

            const $button = $(e.currentTarget);
            const nextPage = this.currentPage + 1;
            const perPage = this.config.perPage || 10;

            this.setLoading(true, $button);

            $.ajax({
                url: this.config.restUrl,
                method: 'GET',
                data: {
                    page: nextPage,
                    per_page: perPage
                },
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', this.config.nonce);
                }.bind(this)
            })
            .done(function(response) {
                if (response.rewards && response.rewards.length > 0) {
                    this.appendRewards(response.rewards);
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
                this.showError(this.config.i18n?.error || 'Failed to load rewards');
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

        appendRewards: function(rewards) {
            const $list = $('#yayrev-rewards-list');

            rewards.forEach(function(rewardRow) {
                $list.append(this.renderRewardRow(rewardRow));
            }.bind(this));
        },

        renderRewardRow: function(rewardRow) {
            return `
                <div class="yayrev-my-reward" data-reward-id="${this.escapeHtml(rewardRow.id)}">
                    <div class="yayrev-my-reward__product">
                        ${rewardRow.product.image ? `
                            <span class="yayrev-my-reward__image">
                                <img src="${this.escapeHtml(rewardRow.product.image)}" alt="${this.escapeHtml(rewardRow.product.name)}">
                            </span>
                        ` : ''}
                        <div class="yayrev-my-reward__product-info">
                            <span class="yayrev-my-reward__name">${this.escapeHtml(rewardRow.reward_name)}</span>
                            <span class="yayrev-my-reward__earned-for">${this.config.i18n?.earnedFor || 'Earned for reviewing'} ${this.escapeHtml(rewardRow.product.name)}</span>
                            <span class="yayrev-my-reward__date">${this.escapeHtml(rewardRow.date_formatted)}</span>
                        </div>
                    </div>
                    ${this.renderRewardBadge(rewardRow.reward)}
                    <a href="${this.escapeHtml(rewardRow.detail_url)}" class="yayrev-my-reward__view">
                        ${this.config.i18n?.viewDetails || 'View details'}
                    </a>
                </div>
            `;
        },

        // Mirrors templates/components/reward-badge.php - keep both in sync.
        // Notably: coupon_code/referral_link are only rendered when non-empty
        // (the server already blanks them once the reward is no longer usable).
        renderRewardBadge: function(reward) {
            if (!reward) {
                return '';
            }

            const status = reward.status;
            const rewardType = reward.reward_type || 'personal';
            const isReferral = rewardType === 'referral';
            const amountText = reward.type === 'percent'
                ? `${reward.amount}% off`
                : `${reward.amount_formatted} off`;

            const icons = {
                'pending': '⏳',
                'sent': '🎁',
                'used': '✓',
                'expired': '⏰',
                'cancelled': '✗'
            };
            const icon = icons[status] || '🎁';

            const typeLabels = {
                'personal': this.config.i18n?.rewardTypePersonal || 'Personal reward',
                'referral': this.config.i18n?.rewardTypeReferral || 'Referral reward'
            };
            const typeLabel = typeLabels[rewardType] || typeLabels.personal;

            let codeOrLink = '';
            if (isReferral && reward.referral_link) {
                codeOrLink = `<span class="yayrev-my-review__reward-code yayrev-my-review__reward-link">${this.escapeHtml(reward.referral_link)}</span>`;
            } else if (!isReferral && reward.coupon_code) {
                codeOrLink = `<span class="yayrev-my-review__reward-code">${this.escapeHtml(reward.coupon_code)}</span>`;
            }

            let expiresText = '';
            if (status === 'sent' && reward.expires_at) {
                expiresText = `<span class="yayrev-my-review__reward-expires">Expires: ${this.escapeHtml(reward.expires_formatted)}</span>`;
            } else if (status === 'pending') {
                expiresText = `<span class="yayrev-my-review__reward-expires">${this.config.i18n?.couponPending || 'Your reward is being processed'}</span>`;
            } else if (status === 'expired') {
                expiresText = `<span class="yayrev-my-review__reward-expires">${this.config.i18n?.couponExpired || 'This coupon has expired'}</span>`;
            } else if (status === 'used') {
                expiresText = `<span class="yayrev-my-review__reward-expires">${this.config.i18n?.couponUsed || 'You have already used this coupon'}</span>`;
            }

            return `
                <div class="yayrev-my-review__reward yayrev-reward--${this.escapeHtml(status)} yayrev-reward-type--${this.escapeHtml(rewardType)}">
                    <span class="yayrev-my-review__reward-icon">${icon}</span>
                    <div class="yayrev-my-review__reward-info">
                        <span class="yayrev-my-review__reward-type">${this.escapeHtml(typeLabel)}</span>
                        ${codeOrLink}
                        <span class="yayrev-my-review__reward-amount">${amountText}</span>
                        <span class="yayrev-my-review__reward-status yayrev-reward-status--${this.escapeHtml(status)}">
                            ${this.escapeHtml(reward.status_label)}
                        </span>
                        ${expiresText}
                    </div>
                </div>
            `;
        },

        hideLoadMore: function($button) {
            $button.closest('.yayrev-my-rewards__load-more').fadeOut();
        },

        showError: function(message) {
            alert(message);
        },

        escapeHtml: function(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
    };

    $(document).ready(function() {
        MyAccountRewards.init();
    });

})(jQuery);
