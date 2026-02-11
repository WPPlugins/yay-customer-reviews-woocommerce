/**
 * YayReviews Badge Admin - Badge assignment for product reviews
 */
(function ($) {
  'use strict';

  const BadgeAdmin = {
    config: null,
    currentReviewId: null,

    init: function () {
      this.config = window.yayrevBadgeAdmin || {};

      if (!this.config.ajaxUrl) {
        console.error('YayReviews Badge Admin: Missing configuration');
        return;
      }

      this.bindEvents();
    },

    bindEvents: function () {
      // Open modal from list view "+" button
      $(document).on('click', '.yayrev-add-badge-btn', this.openModal.bind(this));

      // Close modal
      $(document).on('click', '.yayrev-badge-modal-overlay', this.handleOverlayClick.bind(this));
      $(document).on('click', '.yayrev-badge-modal-close', this.closeModal.bind(this));
      $(document).on('keydown', this.handleEscKey.bind(this));

      // Modal actions
      $(document).on('click', '.yayrev-modal-add-badge', this.addBadgeFromModal.bind(this));
      $(document).on('click', '.yayrev-modal-remove-badge', this.removeBadgeFromModal.bind(this));

      // Meta box actions (single review edit page)
      $(document).on('click', '.yayrev-assign-badge-btn', this.addBadgeFromMetaBox.bind(this));
      $(document).on('click', '.yayrev-remove-badge-btn', this.removeBadgeFromMetaBox.bind(this));
    },

    // -------------------------------------------------------------------------
    // Modal Management
    // -------------------------------------------------------------------------

    openModal: function (e) {
      e.preventDefault();
      const reviewId = $(e.currentTarget).data('review-id');
      this.currentReviewId = reviewId;

      // Create and show modal
      this.createModal();
      this.loadBadgesForModal(reviewId);
    },

    closeModal: function () {
      $('.yayrev-badge-modal-overlay').remove();
      this.currentReviewId = null;
    },

    handleOverlayClick: function (e) {
      if ($(e.target).hasClass('yayrev-badge-modal-overlay')) {
        this.closeModal();
      }
    },

    handleEscKey: function (e) {
      if (e.key === 'Escape' && $('.yayrev-badge-modal-overlay').length) {
        this.closeModal();
      }
    },

    createModal: function () {
      const i18n = this.config.i18n;

      const modal = $(`
        <div class="yayrev-badge-modal-overlay">
          <div class="yayrev-badge-modal">
            <div class="yayrev-badge-modal-header">
              <h3>${i18n.manageBadges}</h3>
              <button type="button" class="yayrev-badge-modal-close" title="${i18n.close}">&times;</button>
            </div>
            <div class="yayrev-badge-modal-body">
              <div class="yayrev-loading">${i18n.loading}</div>
            </div>
          </div>
        </div>
      `);

      $('body').append(modal);
    },

    loadBadgesForModal: function (reviewId) {
      const self = this;
      const i18n = this.config.i18n;

      $.ajax({
        url: this.config.ajaxUrl,
        type: 'POST',
        data: {
          action: 'yayrev_get_available_badges',
          nonce: this.config.nonce,
          review_id: reviewId,
        },
        success: function (response) {
          if (response.success) {
            self.renderModalContent(response.data.assigned, response.data.badges);
          } else {
            self.showModalError(response.data?.message || i18n.error);
          }
        },
        error: function () {
          self.showModalError(i18n.error);
        },
      });
    },

    renderModalContent: function (assigned, available) {
      const i18n = this.config.i18n;
      const $body = $('.yayrev-badge-modal-body');

      let html = '';

      // Assigned badges section
      html += `<div class="yayrev-badge-modal-section">
        <h4>${i18n.assignedBadges}</h4>
        <div class="yayrev-badge-list yayrev-assigned-list">`;

      if (assigned.length) {
        assigned.forEach((badge) => {
          html += this.renderBadgeListItem(badge, 'remove');
        });
      } else {
        html += `<div class="yayrev-empty-message">${i18n.noBadgesAssigned}</div>`;
      }

      html += '</div></div>';

      // Available badges section
      html += `<div class="yayrev-badge-modal-section">
        <h4>${i18n.availableBadges}</h4>
        <div class="yayrev-badge-list yayrev-available-list">`;

      if (available.length) {
        available.forEach((badge) => {
          html += this.renderBadgeListItem(badge, 'add');
        });
      } else {
        html += `<div class="yayrev-empty-message">${i18n.noMoreBadges}</div>`;
      }

      html += '</div></div>';

      $body.html(html);
    },

    renderBadgeListItem: function (badge, action) {
      const i18n = this.config.i18n;
      const buttonClass = action === 'add' ? 'button-primary yayrev-modal-add-badge' : 'button yayrev-modal-remove-badge';
      const buttonText = action === 'add' ? i18n.add : i18n.remove;

      return `
        <div class="yayrev-badge-list-item" data-badge-id="${badge.id}">
          <div class="yayrev-badge-info">
            <span class="yayrev-badge-icon-wrap" style="background-color: ${badge.color}20; color: ${badge.color};">
              ${badge.icon}
            </span>
            <span class="yayrev-badge-name">${badge.name}</span>
          </div>
          <button type="button" class="button ${buttonClass}" data-badge-id="${badge.id}">${buttonText}</button>
        </div>
      `;
    },

    showModalError: function (message) {
      $('.yayrev-badge-modal-body').html(`<div class="yayrev-empty-message" style="color: #d63638;">${message}</div>`);
    },

    // -------------------------------------------------------------------------
    // Badge Assignment Actions (Modal)
    // -------------------------------------------------------------------------

    addBadgeFromModal: function (e) {
      const $btn = $(e.currentTarget);
      const badgeId = $btn.data('badge-id');

      this.assignBadge(this.currentReviewId, badgeId, function () {
        // Reload modal content
        this.loadBadgesForModal(this.currentReviewId);
        // Update list view cell
        this.refreshListViewCell(this.currentReviewId);
      }.bind(this));
    },

    removeBadgeFromModal: function (e) {
      const $btn = $(e.currentTarget);
      const badgeId = $btn.data('badge-id');

      this.removeBadge(this.currentReviewId, badgeId, function () {
        // Reload modal content
        this.loadBadgesForModal(this.currentReviewId);
        // Update list view cell
        this.refreshListViewCell(this.currentReviewId);
      }.bind(this));
    },

    // -------------------------------------------------------------------------
    // Badge Assignment Actions (Meta Box)
    // -------------------------------------------------------------------------

    addBadgeFromMetaBox: function (e) {
      e.preventDefault();
      const $container = $(e.currentTarget).closest('.yayrev-badges-metabox');
      const reviewId = $container.data('review-id');
      const $select = $container.find('.yayrev-badge-select');
      const badgeId = $select.val();

      if (!badgeId) {
        return;
      }

      const $option = $select.find('option:selected');
      const badgeData = {
        id: parseInt(badgeId),
        icon: $option.data('icon'),
        color: $option.data('color'),
        name: $option.text().trim(),
      };

      this.assignBadge(reviewId, badgeId, function () {
        // Add badge chip to display
        const $assigned = $container.find('.yayrev-assigned-badges');
        $assigned.find('.yayrev-no-badges').remove();

        const chipHtml = `
          <span class="yayrev-badge-chip yayrev-badge-chip--large" style="background-color: ${badgeData.color}20; color: ${badgeData.color};" data-badge-id="${badgeData.id}">
            <span class="yayrev-badge-icon">${badgeData.icon}</span>
            <span class="yayrev-badge-name">${badgeData.name}</span>
            <button type="button" class="yayrev-remove-badge-btn" data-review-id="${reviewId}" data-badge-id="${badgeData.id}">&times;</button>
          </span>
        `;
        $assigned.append(chipHtml);

        // Remove option from select
        $option.remove();
        $select.val('');
      });
    },

    removeBadgeFromMetaBox: function (e) {
      e.preventDefault();
      const $btn = $(e.currentTarget);
      const reviewId = $btn.data('review-id');
      const badgeId = $btn.data('badge-id');
      const $chip = $btn.closest('.yayrev-badge-chip');

      this.removeBadge(reviewId, badgeId, function () {
        // Get badge info before removing
        const badgeIcon = $chip.find('.yayrev-badge-icon').text();
        const badgeName = $chip.find('.yayrev-badge-name').text();
        const badgeColor = $chip.css('color');

        // Remove chip
        $chip.remove();

        // Add back to select
        const $container = $btn.closest('.yayrev-badges-metabox');
        const $select = $container.find('.yayrev-badge-select');
        $select.append(`<option value="${badgeId}" data-icon="${badgeIcon}" data-color="${badgeColor}">${badgeIcon} ${badgeName}</option>`);

        // Show "no badges" message if empty
        const $assigned = $container.find('.yayrev-assigned-badges');
        if (!$assigned.find('.yayrev-badge-chip').length) {
          $assigned.html(`<p class="yayrev-no-badges">${this.config.i18n.noBadgesAssigned}</p>`);
        }
      }.bind(this));
    },

    // -------------------------------------------------------------------------
    // AJAX Helpers
    // -------------------------------------------------------------------------

    assignBadge: function (reviewId, badgeId, callback) {
      const self = this;

      $.ajax({
        url: this.config.ajaxUrl,
        type: 'POST',
        data: {
          action: 'yayrev_assign_badge',
          nonce: this.config.nonce,
          review_id: reviewId,
          badge_id: badgeId,
        },
        success: function (response) {
          if (response.success) {
            if (callback) callback();
          } else {
            alert(response.data?.message || self.config.i18n.error);
          }
        },
        error: function () {
          alert(self.config.i18n.error);
        },
      });
    },

    removeBadge: function (reviewId, badgeId, callback) {
      const self = this;

      $.ajax({
        url: this.config.ajaxUrl,
        type: 'POST',
        data: {
          action: 'yayrev_remove_badge',
          nonce: this.config.nonce,
          review_id: reviewId,
          badge_id: badgeId,
        },
        success: function (response) {
          if (response.success) {
            if (callback) callback();
          } else {
            alert(response.data?.message || self.config.i18n.error);
          }
        },
        error: function () {
          alert(self.config.i18n.error);
        },
      });
    },

    refreshListViewCell: function (reviewId) {
      const self = this;
      const $cell = $(`.yayrev-badges-cell[data-review-id="${reviewId}"]`);

      if (!$cell.length) {
        return;
      }

      // Fetch current badges and update the cell
      $.ajax({
        url: this.config.ajaxUrl,
        type: 'POST',
        data: {
          action: 'yayrev_get_available_badges',
          nonce: this.config.nonce,
          review_id: reviewId,
        },
        success: function (response) {
          if (response.success) {
            self.updateCellBadges($cell, response.data.assigned, reviewId);
          }
        },
      });
    },

    updateCellBadges: function ($cell, badges, reviewId) {
      // Remove existing badge chips (keep the + button)
      $cell.find('.yayrev-badge-chip').remove();

      // Add new badge chips before the + button
      const $addBtn = $cell.find('.yayrev-add-badge-btn');

      badges.forEach(function (badge) {
        const chip = $(
          `<span class="yayrev-badge-chip" style="background-color: ${badge.color}20; color: ${badge.color};" title="${badge.name}">${badge.icon}</span>`
        );
        $addBtn.before(chip);
      });
    },
  };

  // Initialize when DOM is ready
  $(document).ready(function () {
    BadgeAdmin.init();
  });
})(jQuery);
