/**
 * Store Review Dialog
 *
 * Opens the store review form in a modal dialog when the
 * "Write a Review" button is clicked. Follows the existing
 * lightbox pattern from store-reviews.js.
 */
(function ($) {
  'use strict';

  var OVERLAY_CLASS = 'yayrev-store-review-dialog-overlay';
  var BODY_CLASS = 'yayrev-store-review-dialog-open';

  function openDialog() {
    // Prevent duplicate dialogs
    if ($('.' + OVERLAY_CLASS).length) {
      return;
    }

    var $tpl = $('#yayrev-store-review-dialog-tpl');
    if (!$tpl.length) {
      return;
    }

    // Clone template content and append to body
    var $overlay = $($tpl.html());
    $('body').append($overlay).addClass(BODY_CLASS);

    // Initialize form JS bindings on the newly inserted form
    $(document).trigger('yayrev:init-forms');

    // Focus first visible input
    setTimeout(function () {
      $overlay
        .find('input:visible, textarea:visible, select:visible')
        .first()
        .trigger('focus');
    }, 100);
  }

  function closeDialog() {
    var $overlay = $('.' + OVERLAY_CLASS);
    if (!$overlay.length) {
      return;
    }

    $overlay.fadeOut(200, function () {
      $overlay.remove();
    });
    $('body').removeClass(BODY_CLASS);
  }

  // Open on trigger click
  $(document).on('click', '.yayrev-store-review-dialog-trigger', function (e) {
    e.preventDefault();
    openDialog();
  });

  // Close on overlay background click
  $(document).on('click', '.' + OVERLAY_CLASS, function (e) {
    if ($(e.target).hasClass(OVERLAY_CLASS)) {
      closeDialog();
    }
  });

  // Close on close button click
  $(document).on('click', '.yayrev-store-review-dialog__close', function () {
    closeDialog();
  });

  // Close on Escape key
  $(document).on('keydown', function (e) {
    if (e.key === 'Escape' && $('.' + OVERLAY_CLASS).length) {
      closeDialog();
    }
  });
})(jQuery);
