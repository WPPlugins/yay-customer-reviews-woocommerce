/**
 * Store Review Form Shortcode JavaScript
 *
 * Handles form submission, star ratings, and media uploads for
 * the [yayrev_store_review_form] shortcode.
 */
(function ($) {
  'use strict';

  // Rating text labels
  var ratingTexts = {
    1: 'Poor',
    2: 'Fair',
    3: 'Good',
    4: 'Very Good',
    5: 'Excellent',
  };

  /**
   * Initialize all store review forms on the page
   */
  function initForms() {
    $('.yayrev-shortcode-review-form').each(function () {
      initForm($(this));
    });
  }

  /**
   * Initialize a single form
   */
  function initForm($form) {
    var formId = $form.attr('id');

    // Star rating interaction
    initStarRatings($form);

    // Character counter
    initCharCounter($form);

    // Media upload
    initMediaUpload($form);

    // Form submission
    $form.on('submit', function (e) {
      e.preventDefault();
      handleSubmit($form);
    });
  }

  /**
   * Initialize star rating interactions
   */
  function initStarRatings($form) {
    $form.find('.yayrev-star-rating').each(function () {
      var $rating = $(this);
      var $stars = $rating.find('.yayrev-star');
      var $text = $rating.find('.yayrev-rating-text');

      // Hover effect
      $stars.on('mouseenter', function () {
        var value = $(this).data('value');
        highlightStars($stars, value);
        if ($text.length && ratingTexts[value]) {
          $text.text(ratingTexts[value]);
        }
      });

      $rating.on('mouseleave', function () {
        var selectedValue = $rating.find('input:checked').val();
        if (selectedValue) {
          highlightStars($stars, parseInt(selectedValue));
          if ($text.length && ratingTexts[selectedValue]) {
            $text.text(ratingTexts[selectedValue]);
          }
        } else {
          highlightStars($stars, 0);
          $text.text('');
        }
      });

      // Click to select
      $stars.on('click', function () {
        var value = $(this).data('value');
        $(this).prev('input').prop('checked', true).trigger('change');
        highlightStars($stars, value);
        if ($text.length && ratingTexts[value]) {
          $text.text(ratingTexts[value]);
        }
        // Clear error state on selection
        var $field = $rating.closest('.yayrev-field');
        $field.removeClass('has-error');
        $field.find('.yayrev-field-error').remove();
      });
    });
  }

  /**
   * Highlight stars up to given value
   */
  function highlightStars($stars, value) {
    $stars.each(function () {
      var starValue = $(this).data('value');
      $(this).toggleClass('active', starValue <= value);
    });
  }

  /**
   * Initialize character counter for textarea
   */
  function initCharCounter($form) {
    var $textarea = $form.find('textarea[name="content"]');
    var $counter = $form.find('.yayrev-char-count .current');

    if ($textarea.length && $counter.length) {
      $textarea.on('input', function () {
        $counter.text($(this).val().length);
      });
    }
  }

  /**
   * Initialize media upload
   */
  function initMediaUpload($form) {
    var $dropzone = $form.find('.yayrev-dropzone');
    var $input = $dropzone.find('.yayrev-file-input');
    var $preview = $form.find('.yayrev-preview');
    var files = [];

    if (!$dropzone.length) return;

    // Click to select files
    $dropzone.on('click', function (e) {
      if (!$(e.target).is('input')) {
        $input.click();
      }
    });

    // Drag and drop
    $dropzone
      .on('dragover dragenter', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('dragover');
      })
      .on('dragleave dragend drop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
      })
      .on('drop', function (e) {
        var droppedFiles = e.originalEvent.dataTransfer.files;
        handleFiles(droppedFiles);
      });

    // File input change
    $input.on('change', function () {
      handleFiles(this.files);
    });

    /**
     * Handle selected files
     */
    function handleFiles(newFiles) {
      var config = window.yayrevStoreReviewForm || {};
      var maxFiles = config.maxFiles || 5;
      var maxImageSize = config.maxImageSize || 5 * 1024 * 1024;
      var maxVideoSize = config.maxVideoSize || 50 * 1024 * 1024;
      var allowVideo = config.allowVideo || false;
      var i18n = config.i18n || {};

      var allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
      var allowedVideoTypes = ['video/mp4', 'video/webm', 'video/quicktime'];

      for (var i = 0; i < newFiles.length; i++) {
        if (files.length >= maxFiles) {
          alert(i18n.maxFilesReached || 'Maximum number of files reached.');
          break;
        }

        var file = newFiles[i];
        var isImage = allowedImageTypes.indexOf(file.type) !== -1;
        var isVideo = allowedVideoTypes.indexOf(file.type) !== -1;

        // Validate type
        if (!isImage && (!allowVideo || !isVideo)) {
          alert(i18n.invalidFileType || 'Invalid file type.');
          continue;
        }

        // Validate size
        var maxSize = isImage ? maxImageSize : maxVideoSize;
        if (file.size > maxSize) {
          alert(i18n.fileTooLarge || 'File is too large.');
          continue;
        }

        files.push(file);
        addPreview(file, files.length - 1);
      }

      updateFileInput();
    }

    /**
     * Add file preview
     */
    function addPreview(file, index) {
      var $item = $('<div class="yayrev-preview-item" data-index="' + index + '">');
      var $remove = $('<button type="button" class="yayrev-preview-remove">&times;</button>');

      if (file.type.startsWith('image/')) {
        var reader = new FileReader();
        reader.onload = function (e) {
          $item.prepend('<img src="' + e.target.result + '" alt="">');
        };
        reader.readAsDataURL(file);
      } else {
        $item.prepend('<div class="yayrev-preview-video"><svg viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg></div>');
      }

      $item.append($remove);
      $preview.append($item);

      $remove.on('click', function () {
        var idx = $item.data('index');
        files.splice(idx, 1);
        $item.remove();
        updatePreviewIndexes();
        updateFileInput();
      });
    }

    /**
     * Update preview item indexes after removal
     */
    function updatePreviewIndexes() {
      $preview.find('.yayrev-preview-item').each(function (i) {
        $(this).data('index', i);
      });
    }

    /**
     * Update file input with current files
     */
    function updateFileInput() {
      var dt = new DataTransfer();
      files.forEach(function (file) {
        dt.items.add(file);
      });
      $input[0].files = dt.files;
    }
  }

  /**
   * Handle form submission
   */
  function handleSubmit($form) {
    var config = window.yayrevStoreReviewForm || {};
    var i18n = config.i18n || {};

    // Clear previous field errors
    $form.find('.yayrev-field').removeClass('has-error');
    $form.find('.yayrev-field-error').remove();
    hideError($form);

    var valid = true;

    // Overall rating required
    var $rating = $form.find('input[name="overall_rating"]:checked');
    if (!$rating.length) {
      addFieldError($form, '.yayrev-overall-rating', i18n.ratingRequired || 'Please select a rating.');
      valid = false;
    }

    // Review content required
    var content = $form.find('textarea[name="content"]').val().trim();
    if (!content) {
      addFieldError($form, 'textarea[name="content"]', i18n.reviewRequired || 'Please write a review.');
      valid = false;
    }

    // Guest validation
    if (!config.isLoggedIn) {
      var name = $form.find('input[name="author_name"]').val();
      var email = $form.find('input[name="author_email"]').val();

      if (name !== undefined && !name.trim()) {
        addFieldError($form, 'input[name="author_name"]', i18n.nameRequired || 'Please enter your name.');
        valid = false;
      }

      if (email !== undefined) {
        if (!email.trim()) {
          addFieldError($form, 'input[name="author_email"]', i18n.emailRequired || 'Please enter your email.');
          valid = false;
        } else if (!isValidEmail(email)) {
          addFieldError($form, 'input[name="author_email"]', i18n.emailInvalid || 'Please enter a valid email address.');
          valid = false;
        }
      }
    }

    if (!valid) {
      // Scroll to first error (handle both page and dialog contexts)
      var $firstError = $form.find('.yayrev-field.has-error').first();
      if ($firstError.length) {
        var $dialog = $form.closest('.yayrev-store-review-dialog');
        if ($dialog.length) {
          // Inside dialog: scroll within the dialog container
          $dialog.animate({ scrollTop: $firstError[0].offsetTop - 20 }, 300);
        } else {
          // Normal page: scroll the page
          $('html, body').animate({ scrollTop: $firstError.offset().top - 80 }, 300);
        }
      }
      return;
    }

    // Show loading state
    var $btn = $form.find('.yayrev-submit-btn');
    var $btnText = $btn.find('.yayrev-btn-text');
    var $btnLoading = $btn.find('.yayrev-btn-loading');

    $btn.prop('disabled', true);
    $btnText.hide();
    $btnLoading.show();
    hideError($form);

    // Submit via AJAX
    var formData = new FormData($form[0]);

    $.ajax({
      url: config.ajaxUrl,
      type: 'POST',
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.success) {
          showSuccess($form);

          // Check for redirect
          var redirectUrl = $form.find('input[name="redirect_url"]').val();
          if (redirectUrl) {
            setTimeout(function () {
              window.location.href = redirectUrl;
            }, 2000);
          }
        } else {
          showError($form, response.data?.message || i18n.error || 'Something went wrong.');
          resetButton();
        }
      },
      error: function (xhr) {
        var message = i18n.error || 'Something went wrong.';
        if (xhr.responseJSON?.data?.message) {
          message = xhr.responseJSON.data.message;
        }
        showError($form, message);
        resetButton();
      },
    });

    function resetButton() {
      $btn.prop('disabled', false);
      $btnText.show();
      $btnLoading.hide();
    }
  }

  /**
   * Show success message
   */
  function showSuccess($form) {
    $form.find('.yayrev-field, .yayrev-guest-fields, .yayrev-criteria-section').hide();
    $form.find('.yayrev-success-message').show();

    // If form is inside the review dialog, add a refresh link
    if ($form.closest('.yayrev-store-review-dialog').length) {
      var $success = $form.find('.yayrev-success-message');
      if (!$success.find('.yayrev-refresh-link').length) {
        $success.append(
          '<p style="margin-top:12px"><a href="#" class="yayrev-refresh-link" style="color:var(--yayrev-primary,#2563eb);text-decoration:underline">' +
            'Refresh page to see your review' +
            '</a></p>'
        );
        $success.on('click', '.yayrev-refresh-link', function (e) {
          e.preventDefault();
          location.reload();
        });
      }
    }
  }

  /**
   * Show error message
   */
  function showError($form, message) {
    var $error = $form.find('.yayrev-error-message');
    $error.find('.yayrev-error-text').text(message);
    $error.show();
  }

  /**
   * Hide error message
   */
  function hideError($form) {
    $form.find('.yayrev-error-message').hide();
  }

  /**
   * Add error to a specific field
   */
  function addFieldError($form, selector, message) {
    var $field = $form.find(selector).closest('.yayrev-field');
    $field.addClass('has-error');
    $field.append('<span class="yayrev-field-error">' + $('<span>').text(message).html() + '</span>');
  }

  /**
   * Validate email format
   */
  function isValidEmail(email) {
    var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
  }

  // Initialize on document ready
  $(document).ready(initForms);

  // Re-initialize if forms are loaded dynamically
  $(document).on('yayrev:init-forms', initForms);
})(jQuery);
