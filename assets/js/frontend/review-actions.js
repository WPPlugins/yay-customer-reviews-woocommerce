/**
 * YayReviews - Review Edit/Reply Actions
 * Handles AJAX forms for editing reviews and posting store replies
 */
(function($) {
    'use strict';

    if (typeof yayrevReviewActions === 'undefined') {
        return;
    }

    const config = yayrevReviewActions;
    const i18n = config.i18n || {};

    /**
     * Initialize review action handlers
     */
    function init() {
        // Handle action button clicks (Edit/Reply)
        $(document).on('click', '.yayrev-action-buttons .yayrev-btn', handleActionClick);

        // Handle cancel button clicks
        $(document).on('click', '.yayrev-btn-cancel', handleCancelClick);

        // Handle form submissions
        $(document).on('click', '.yayrev-btn-submit[data-action="submit-edit"]', handleEditSubmit);
        $(document).on('click', '.yayrev-btn-submit[data-action="submit-reply"]', handleReplySubmit);

        // Handle rating icon clicks
        $(document).on('click', '.yayrev-edit-rating .yayrev-rating-icon', handleRatingClick);

        // Handle progressive mode hover
        $(document).on('mouseenter', '.yayrev-edit-rating--progressive .yayrev-rating-icon', handleRatingHover);
        $(document).on('mouseleave', '.yayrev-edit-rating--progressive', handleRatingLeave);

        // Handle keyboard navigation
        $(document).on('keydown', '.yayrev-edit-rating .yayrev-rating-icon', handleRatingKeydown);

        // Handle escape key to close forms
        $(document).on('keydown', handleEscapeKey);
    }

    /**
     * Handle action button click (Edit/Reply)
     */
    function handleActionClick(e) {
        e.preventDefault();

        const $btn = $(this);
        const action = $btn.data('action');
        const $container = $btn.closest('.yayrev-action-buttons');
        const reviewId = $container.data('review-id');
        const $formsContainer = $(`.yayrev-action-forms[data-review-id="${reviewId}"]`);

        // Hide all forms first
        $formsContainer.find('.yayrev-form').slideUp(200);

        // Show the appropriate form
        if (action === 'edit') {
            $formsContainer.find('.yayrev-edit-form').slideDown(200);
        } else if (action === 'reply') {
            $formsContainer.find('.yayrev-reply-form').slideDown(200);
        }

        // Hide action buttons while form is open
        $container.addClass('yayrev-hidden');
    }

    /**
     * Handle cancel button click
     */
    function handleCancelClick(e) {
        e.preventDefault();

        const $form = $(this).closest('.yayrev-form');
        const $formsContainer = $form.closest('.yayrev-action-forms');
        const reviewId = $formsContainer.data('review-id');
        const $buttonsContainer = $(`.yayrev-action-buttons[data-review-id="${reviewId}"]`);

        // Check if form has changes
        const hasChanges = checkFormChanges($form);

        if (hasChanges && !confirm(i18n.confirmCancel || 'Discard changes?')) {
            return;
        }

        // Reset form
        resetForm($form);

        // Hide form
        $form.slideUp(200);

        // Show action buttons
        $buttonsContainer.removeClass('yayrev-hidden');
    }

    /**
     * Handle edit form submission
     */
    function handleEditSubmit(e) {
        e.preventDefault();

        const $btn = $(this);
        const $form = $btn.closest('.yayrev-edit-form');
        const $formsContainer = $form.closest('.yayrev-action-forms');
        const reviewId = $formsContainer.data('review-id');

        // Get form data
        const content = $form.find('textarea[name="content"]').val().trim();
        const rating = parseInt($form.find('input[name="rating"]').val(), 10);

        // Validate
        if (!content) {
            showFormError($form, 'Review content is required.');
            return;
        }

        // Disable button and show loading
        setButtonLoading($btn, true, i18n.saving);

        // Make API request
        $.ajax({
            url: `${config.restUrl}/${reviewId}`,
            method: 'PUT',
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-WP-Nonce', config.nonce);
            },
            data: {
                content: content,
                rating: rating
            },
            success: function(response) {
                if (response.success && response.data && response.data.html) {
                    // Replace review HTML
                    const $review = $(`#comment-${reviewId}`);
                    if ($review.length) {
                        $review.replaceWith(response.data.html);
                    } else {
                        // Fallback: reload page
                        window.location.reload();
                    }
                } else {
                    showFormError($form, response.message || i18n.error);
                    setButtonLoading($btn, false, i18n.saveChanges);
                }
            },
            error: function(xhr) {
                const response = xhr.responseJSON || {};
                showFormError($form, response.message || i18n.error);
                setButtonLoading($btn, false, i18n.saveChanges);
            }
        });
    }

    /**
     * Handle reply form submission
     */
    function handleReplySubmit(e) {
        e.preventDefault();

        const $btn = $(this);
        const $form = $btn.closest('.yayrev-reply-form');
        const $formsContainer = $form.closest('.yayrev-action-forms');
        const reviewId = $formsContainer.data('review-id');

        // Get form data
        const content = $form.find('textarea[name="content"]').val().trim();

        // Validate
        if (!content) {
            showFormError($form, 'Reply content is required.');
            return;
        }

        // Disable button and show loading
        setButtonLoading($btn, true, i18n.posting);

        // Make API request
        $.ajax({
            url: `${config.restUrl}/${reviewId}/reply`,
            method: 'POST',
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-WP-Nonce', config.nonce);
            },
            data: {
                content: content
            },
            success: function(response) {
                if (response.success && response.data) {
                    // Insert reply HTML
                    const $repliesContainer = $(`.yayrev-store-replies[data-review-id="${reviewId}"]`);

                    if ($repliesContainer.length) {
                        // Append to existing replies container
                        $repliesContainer.append(response.data.html);
                    } else {
                        // Create replies container and insert after forms
                        const replyHtml = `
                            <div class="yayrev-store-replies" data-review-id="${reviewId}">
                                ${response.data.html}
                            </div>
                        `;
                        $formsContainer.after(replyHtml);
                    }

                    // Hide form and remove reply button (only one reply allowed)
                    $form.slideUp(200);
                    $(`.yayrev-action-buttons[data-review-id="${reviewId}"] .yayrev-btn-reply`).remove();

                    // Show remaining buttons if any
                    const $buttonsContainer = $(`.yayrev-action-buttons[data-review-id="${reviewId}"]`);
                    $buttonsContainer.removeClass('yayrev-hidden');

                    // If no buttons left, remove the container
                    if ($buttonsContainer.find('.yayrev-btn').length === 0) {
                        $buttonsContainer.remove();
                    }

                    // Remove the reply form
                    $form.remove();

                } else {
                    showFormError($form, response.message || i18n.error);
                    setButtonLoading($btn, false, i18n.postReply);
                }
            },
            error: function(xhr) {
                const response = xhr.responseJSON || {};
                showFormError($form, response.message || i18n.error);
                setButtonLoading($btn, false, i18n.postReply);
            }
        });
    }

    /**
     * Handle rating icon click
     */
    function handleRatingClick(e) {
        const $icon = $(this);
        const $container = $icon.closest('.yayrev-edit-rating');
        const $field = $icon.closest('.yayrev-rating-field');
        const level = parseInt($icon.data('level'), 10);
        const wcRating = parseInt($icon.data('wc-rating'), 10);
        const displayMode = $container.data('display-mode') || 'progressive';

        // Update hidden input with WC rating value
        $field.find('input[name="rating"]').val(wcRating);

        // Store current level for hover restore
        $container.data('current-level', level);

        // Update icon display
        updateRatingDisplay($container, level, displayMode);
    }

    /**
     * Handle progressive mode hover
     */
    function handleRatingHover(e) {
        const $icon = $(this);
        const $container = $icon.closest('.yayrev-edit-rating');
        const hoverLevel = parseInt($icon.data('level'), 10);

        updateRatingDisplay($container, hoverLevel, 'progressive');
    }

    /**
     * Handle progressive mode mouse leave
     */
    function handleRatingLeave(e) {
        const $container = $(this);
        const currentLevel = parseInt($container.data('current-level'), 10) || 0;

        updateRatingDisplay($container, currentLevel, 'progressive');
    }

    /**
     * Handle keyboard navigation for rating
     */
    function handleRatingKeydown(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        } else if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            const $icon = $(this);
            const $container = $icon.closest('.yayrev-edit-rating');
            const $icons = $container.find('.yayrev-rating-icon');
            const currentIndex = $icons.index($icon);
            let nextIndex;

            if (e.key === 'ArrowRight') {
                nextIndex = (currentIndex + 1) % $icons.length;
            } else {
                nextIndex = (currentIndex - 1 + $icons.length) % $icons.length;
            }

            $icons.eq(nextIndex).focus();
        }
    }

    /**
     * Update rating display based on level and mode
     */
    function updateRatingDisplay($container, upToLevel, displayMode) {
        const $icons = $container.find('.yayrev-rating-icon');

        $icons.each(function() {
            const $icon = $(this);
            const iconLevel = parseInt($icon.data('level'), 10);

            if (displayMode === 'progressive') {
                // Progressive: fill 1 to upToLevel
                if (iconLevel <= upToLevel) {
                    $icon.addClass('yayrev-rating-icon--filled');
                } else {
                    $icon.removeClass('yayrev-rating-icon--filled');
                }
            } else {
                // Single: only highlight the selected one
                if (iconLevel === upToLevel) {
                    $icon.addClass('yayrev-rating-icon--filled');
                } else {
                    $icon.removeClass('yayrev-rating-icon--filled');
                }
            }
        });
    }

    /**
     * Handle escape key to close forms
     */
    function handleEscapeKey(e) {
        if (e.key !== 'Escape') {
            return;
        }

        const $visibleForms = $('.yayrev-form:visible');
        if ($visibleForms.length) {
            $visibleForms.find('.yayrev-btn-cancel').first().trigger('click');
        }
    }

    /**
     * Check if form has unsaved changes
     */
    function checkFormChanges($form) {
        if ($form.hasClass('yayrev-edit-form')) {
            const $textarea = $form.find('textarea[name="content"]');
            const originalContent = $textarea.data('original') || $textarea.text();
            return $textarea.val() !== originalContent;
        }

        if ($form.hasClass('yayrev-reply-form')) {
            return $form.find('textarea[name="content"]').val().trim().length > 0;
        }

        return false;
    }

    /**
     * Reset form to original state
     */
    function resetForm($form) {
        // Clear error messages
        hideFormError($form);

        if ($form.hasClass('yayrev-reply-form')) {
            $form.find('textarea[name="content"]').val('');
        }

        // Reset button state
        $form.find('.yayrev-btn-submit').prop('disabled', false);
    }

    /**
     * Show form error message
     */
    function showFormError($form, message) {
        const $error = $form.find('.yayrev-form-error');
        $error.text(message).slideDown(200);
    }

    /**
     * Hide form error message
     */
    function hideFormError($form) {
        $form.find('.yayrev-form-error').slideUp(200);
    }

    /**
     * Set button loading state
     */
    function setButtonLoading($btn, loading, text) {
        if (loading) {
            $btn.prop('disabled', true).addClass('yayrev-loading');
            $btn.data('original-text', $btn.text());
            $btn.text(text || 'Loading...');
        } else {
            $btn.prop('disabled', false).removeClass('yayrev-loading');
            $btn.text(text || $btn.data('original-text'));
        }
    }

    // Initialize on DOM ready
    $(document).ready(init);

})(jQuery);
