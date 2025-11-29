/**
 * YAY Reviews - Custom Reply Form Logic
 * 
 * Handles reply form functionality:
 * - Keep main review form in place
 * - Create one reply form that moves between comments
 * 
 * @since 1.0.0
 */
jQuery(document).ready(function ($) {
  let replyFormInstance = null;
  let originalFormData = null;

  /**
   * Create reply form (only once)
   * Clones the main review form and prepares it for use as a reply form
   * 
   * @return {jQuery|null} The reply form wrapper or null if creation fails
   */
  function createReplyForm() {
    if (replyFormInstance) {
      return replyFormInstance;
    }

    const originalForm = $('#respond');
    if (!originalForm.length) {
      console.warn('YAY Reviews: Cannot find #respond element to create reply form');
      return null;
    }

    originalFormData = {
      parent: originalForm.parent(),
      nextSibling: originalForm.next()
    };

    const cloneForm = originalForm.clone(true, true);
    cloneForm.attr('id', 'respond-reply');
    cloneForm.find('#commentform').attr('id', 'commentform-reply');
    
    cloneForm.addClass('yayrev-reply-form');
    
    const submitButton = cloneForm.find('button[type="submit"], input[type="submit"]');
    submitButton.text('Post reply');
    
    const commentLabel = cloneForm.find('.yayrev-review-content__label');
    if (commentLabel.length) {
      commentLabel.text('Your reply');
      commentLabel.append('<span class="required">&nbsp;*</span>');
    }
    
    const wrapper = $('<div class="yayrev-reply-form-wrapper" style="display:none;"></div>');
    wrapper.append(cloneForm);

    $('body').append(wrapper);
    
    replyFormInstance = wrapper;
    return wrapper;
  }

  /**
   * Move reply form to a specific comment
   * 
   * @param {jQuery} commentElement The comment element to attach the reply form to
   * @param {string|number} commentId The ID of the comment being replied to
   * @param {string} replyTo The name/text to show in the reply heading
   */
  function moveReplyFormTo(commentElement, commentId, replyTo) {
    // Check if reply form is already open on this comment
    const currentCommentParent =
      replyFormInstance &&
      replyFormInstance.find('input[name="comment_parent"]').val();
    if (currentCommentParent === commentId.toString()) {
      return;
    }

    if (!replyFormInstance) {
      createReplyForm();
    }

    if (!replyFormInstance) {
      console.warn('YAY Reviews: Cannot create reply form');
      return;
    }

    replyFormInstance.find('input[name="comment_parent"]').val(commentId);

    const replyTitle = replyFormInstance.find('.comment-reply-title');
    replyTitle.html(replyTo);
    let cancelLink = replyFormInstance.find('#cancel-comment-reply-link');
    if (!cancelLink.length) {
      cancelLink = $('<a id="cancel-comment-reply-link" href="#" rel="nofollow" style="margin-left: 10px; font-size: 14px;">Cancel</a>');
      replyTitle.append(cancelLink);
    }
    cancelLink.show();

    replyFormInstance
      .find(
        '#commentform-reply > *:not(input):not(.yayrev-form-buttons):not(.comment-form-comment):not(.comment-form-author):not(.comment-form-email)'
      )
      .remove();

    replyFormInstance.find('#commentform-reply #comment').val('');
    
    // Ensure author and email fields are present for non-logged in users
    ensureAuthorEmailFields();
    
    const commentContainer = commentElement.find('.comment_container, .yayrev-single-review-container').first();
    
    if (commentContainer.length) {
      commentContainer.after(replyFormInstance);
    } else {
      commentElement.append(replyFormInstance);
    }
    
    replyFormInstance.slideDown(300);
    
    setTimeout(() => {
      replyFormInstance.find('textarea[name="comment"]').focus();
    }, 350);
  }

  /**
   * Ensure author and email fields are present for non-logged in users
   * Adds these fields if they don't exist in the reply form
   */
  function ensureAuthorEmailFields() {
    if (!replyFormInstance) return;
    
    const form = replyFormInstance.find('#commentform-reply');
    const authorField = form.find('.comment-form-author');
    const emailField = form.find('.comment-form-email');
    
    const isLoggedIn = form.find('.logged-in-as').length > 0;
    
    if (!isLoggedIn) {
      if (!authorField.length) {
        const authorHtml = '<p class="comment-form-author"><label for="author">Name <span class="required">*</span></label> <input id="author" name="author" type="text" value="" size="30" required placeholder="Enter your name" /></p>';
        form.find('.comment-form-comment').before(authorHtml);
      }
      
      if (!emailField.length) {
        const emailHtml = '<p class="comment-form-email"><label for="email">Email <span class="required">*</span></label> <input id="email" name="email" type="email" value="" size="30" required placeholder="Enter your email" /></p>';
        form.find('.comment-form-comment').before(emailHtml);
      }
    }
  }

  /**
   * Hide reply form and move it back to body
   * Resets the form to its initial state
   */
  function hideReplyForm() {
    if (!replyFormInstance) return;
    
    replyFormInstance.slideUp(300, function() {
      $('body').append(replyFormInstance);
    });
    
    replyFormInstance.find('input[name="comment_parent"]').val('0');
  }

  /**
   * Event: Click reply link
   * Handles when user clicks on "Reply" link below a comment
   */
  $(document).on('click', '.comment-reply-link', function (e) {
    e.preventDefault();
    e.stopImmediatePropagation();
    
    const commentId = $(this).data('commentid') || $(this).attr('data-commentid');
    const replyTo = $(this).data('replyto') || $(this).attr('data-replyto') || 'this comment';
    const commentElement = $(this).closest('.comment, .yayrev-single-review, li[id^="comment-"]');
    
    if (!commentId || !commentElement.length) {
      console.warn('YAY Reviews: Cannot find comment element or ID', {
        commentId: commentId,
        elementFound: commentElement.length > 0
      });
      return false;
    }
    
    moveReplyFormTo(commentElement, commentId, replyTo);
    
    return false;
  });

  /**
   * Event: Click cancel reply
   * Handles when user clicks "Cancel" link in reply form
   */
  $(document).on('click', '#cancel-comment-reply-link', function (e) {
    e.preventDefault();
    e.stopImmediatePropagation();
    hideReplyForm();
    return false;
  });

  /**
   * Event: Submit reply form
   * Validates reply form before submission
   */
  $(document).on('submit', '#commentform-reply', function (e) {
    const form = $(this);
    const comment = form.find('textarea[name="comment"]').val();
    const author = form.find('input[name="author"]').val();
    const email = form.find('input[name="email"]').val();
    
    // Basic validation
    if (!comment || comment.trim() === '') {
      e.preventDefault();
      alert('Please enter your reply');
      form.find('textarea[name="comment"]').focus();
      return false;
    }
    
    // Validate author and email for non-logged in users
    const isLoggedIn = form.find('.logged-in-as').length > 0;
    if (!isLoggedIn) {
      if (!author || author.trim() === '') {
        e.preventDefault();
        alert('Please enter your name');
        form.find('input[name="author"]').focus();
        return false;
      }
      
      if (!email || email.trim() === '') {
        e.preventDefault();
        alert('Please enter your email');
        form.find('input[name="email"]').focus();
        return false;
      }
      
      // Basic email validation
      const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!emailRegex.test(email)) {
        e.preventDefault();
        alert('Please enter a valid email address');
        form.find('input[name="email"]').focus();
        return false;
      }
    }
  });

});

