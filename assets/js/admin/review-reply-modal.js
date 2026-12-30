/**
 * "Reply to review" popup on WooCommerce's review screens (Products > Reviews
 * row action and the single review edit screen's Store Reply meta box).
 * Opened by any `.yayrev-reply-open[data-review-id]` button that
 * ReviewReplyAdminHooks renders. Reads window.yayrevReviewReply, loads
 * GET /admin/reviews/{id}/reply-context and posts to POST /reviews/{id}/reply.
 * The SPA's ReplyToReviewDialog renders the same layout in React.
 */
(function (window, document) {
  'use strict';

  var config = window.yayrevReviewReply;
  if (!config) {
    return;
  }

  var i18n = config.i18n || {};
  var maxLength = parseInt(config.maxLength, 10) || 4000;
  var STAR_PATH =
    'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z';
  var STORE_ICON =
    '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/><path d="M22 7v3a2 2 0 0 1-2 2a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12a2 2 0 0 1-2-2V7"/></svg>';
  var ARROW_ICON =
    '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>';
  var LOCK_ICON =
    '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M17 9V7a5 5 0 0 0-10 0v2H5v13h14V9h-2zm-8-2a3 3 0 0 1 6 0v2H9V7z"/></svg>';
  var CLOSE_ICON =
    '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

  var state = null; // { root, opener, reviewId, review, sending }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text !== undefined && text !== null) {
      node.textContent = String(text);
    }
    return node;
  }

  function format(template, value) {
    return String(template || '').replace('%s', value);
  }

  function formatNumber(value, digits) {
    try {
      return Number(value).toLocaleString(document.documentElement.lang || undefined, {
        maximumFractionDigits: digits || 0,
      });
    } catch (e) {
      return String(value);
    }
  }

  function stars(rating, sizeClass) {
    var wrap = el('span', 'yayrev-reply-modal__stars ' + (sizeClass || ''));
    wrap.setAttribute('role', 'img');
    wrap.setAttribute('aria-label', format(i18n.ratedOutOf5, rating));
    for (var i = 1; i <= 5; i++) {
      var filled = i <= Math.round(rating);
      wrap.insertAdjacentHTML(
        'beforeend',
        '<svg viewBox="0 0 24 24" class="' +
          (filled ? 'is-filled' : 'is-empty') +
          '" aria-hidden="true"><path d="' +
          STAR_PATH +
          '"/></svg>'
      );
    }
    return wrap;
  }

  function request(method, path, body) {
    return window
      .fetch(config.restUrl.replace(/\/$/, '') + path, {
        method: method,
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': config.nonce,
        },
        body: body ? JSON.stringify(body) : undefined,
      })
      .then(function (response) {
        return response
          .json()
          .catch(function () {
            return {};
          })
          .then(function (data) {
            if (!response.ok || data.success === false) {
              var error = new Error((data && data.message) || '');
              throw error;
            }
            return data;
          });
      });
  }

  // ---------------------------------------------------------------------------
  // Modal shell
  // ---------------------------------------------------------------------------

  function open(reviewId, opener) {
    close();

    var root = el('div', 'yayrev-reply-modal');
    var overlay = el('div', 'yayrev-reply-modal__overlay');
    var dialog = el('div', 'yayrev-reply-modal__dialog');
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'yayrev-reply-modal-title');
    dialog.tabIndex = -1;

    var header = el('div', 'yayrev-reply-modal__header');
    var title = el('h2', 'yayrev-reply-modal__title', i18n.title);
    title.id = 'yayrev-reply-modal-title';
    var closeBtn = el('button', 'yayrev-reply-modal__close');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', i18n.close);
    closeBtn.innerHTML = CLOSE_ICON;
    closeBtn.addEventListener('click', close);
    header.appendChild(title);
    header.appendChild(closeBtn);

    var body = el('div', 'yayrev-reply-modal__body');
    body.appendChild(el('p', 'yayrev-reply-modal__status', i18n.loading));

    dialog.appendChild(header);
    dialog.appendChild(body);
    root.appendChild(overlay);
    root.appendChild(dialog);
    overlay.addEventListener('click', close);
    root.addEventListener('keydown', onKeydown);

    document.body.appendChild(root);
    document.body.classList.add('yayrev-reply-modal-open');

    state = { root: root, dialog: dialog, body: body, opener: opener, reviewId: reviewId, sending: false };
    closeBtn.focus();

    request('GET', '/admin/reviews/' + reviewId + '/reply-context')
      .then(function (context) {
        if (state && state.root === root) {
          render(context);
        }
      })
      .catch(function (error) {
        if (state && state.root === root) {
          body.innerHTML = '';
          body.appendChild(el('p', 'yayrev-reply-modal__status is-error', error.message || i18n.loadError));
        }
      });
  }

  function close() {
    if (!state) {
      return;
    }
    var opener = state.opener;
    state.root.remove();
    state = null;
    document.body.classList.remove('yayrev-reply-modal-open');
    if (opener && document.contains(opener)) {
      opener.focus();
    }
  }

  function onKeydown(event) {
    if (event.key === 'Escape') {
      event.preventDefault();
      if (state && !state.sending) {
        close();
      }
      return;
    }
    if (event.key !== 'Tab' || !state) {
      return;
    }
    // Keep focus inside the dialog
    var focusable = state.dialog.querySelectorAll(
      'a[href], button:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    );
    if (!focusable.length) {
      return;
    }
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  // ---------------------------------------------------------------------------
  // Content
  // ---------------------------------------------------------------------------

  function renderProduct(product) {
    var card = el('div', 'yayrev-reply-modal__product');
    var thumb = el('div', 'yayrev-reply-modal__product-thumb');
    if (product.image) {
      var img = el('img');
      img.src = product.image;
      img.alt = '';
      thumb.appendChild(img);
    }
    var info = el('div', 'yayrev-reply-modal__product-info');
    info.appendChild(el('div', 'yayrev-reply-modal__product-name', product.name));
    var meta = el('div', 'yayrev-reply-modal__product-meta');
    var avg = el('span', 'yayrev-reply-modal__product-avg');
    avg.insertAdjacentHTML(
      'beforeend',
      '<svg viewBox="0 0 24 24" class="is-filled" aria-hidden="true"><path d="' + STAR_PATH + '"/></svg>'
    );
    avg.appendChild(document.createTextNode(formatNumber(product.average_rating, 2)));
    meta.appendChild(avg);
    meta.appendChild(el('span', 'yayrev-reply-modal__dot'));
    var count = parseInt(product.review_count, 10) || 0;
    meta.appendChild(el('span', '', format(count === 1 ? i18n.reviewsOne : i18n.reviewsMany, formatNumber(count))));
    info.appendChild(meta);

    card.appendChild(thumb);
    card.appendChild(info);

    if (product.permalink) {
      var link = el('a', 'yayrev-reply-modal__product-link');
      link.href = product.permalink;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      link.setAttribute('aria-label', i18n.viewProduct);
      link.innerHTML = ARROW_ICON;
      card.appendChild(link);
    }
    return card;
  }

  function renderReview(review) {
    var row = el('div', 'yayrev-reply-modal__review');
    row.appendChild(el('div', 'yayrev-reply-modal__avatar', review.initials));

    var main = el('div', 'yayrev-reply-modal__review-main');
    var head = el('div', 'yayrev-reply-modal__review-head');
    var who = el('div');
    who.appendChild(el('div', 'yayrev-reply-modal__author', review.author));
    who.appendChild(stars(review.rating));
    head.appendChild(who);
    head.appendChild(el('div', 'yayrev-reply-modal__date', review.date_display));
    main.appendChild(head);

    if (review.title) {
      main.appendChild(el('div', 'yayrev-reply-modal__review-title', review.title));
    }
    var content = el('div', 'yayrev-reply-modal__content');
    content.innerHTML = review.content; // wp_kses_post'ed by the server
    main.appendChild(content);

    row.appendChild(main);
    return row;
  }

  function renderStoreHead(name, extraText) {
    var head = el('div', 'yayrev-reply-modal__store');
    var icon = el('div', 'yayrev-reply-modal__store-icon');
    icon.innerHTML = STORE_ICON;
    var text = el('div');
    text.appendChild(el('div', 'yayrev-reply-modal__store-name', name));
    text.appendChild(el('div', 'yayrev-reply-modal__store-role', extraText || i18n.storeOwner));
    head.appendChild(icon);
    head.appendChild(text);
    return head;
  }

  function renderReplies(replies) {
    var list = el('div', 'yayrev-reply-modal__replies');
    replies.forEach(function (reply) {
      var item = el('div', 'yayrev-reply-modal__reply');
      item.appendChild(renderStoreHead(reply.author, reply.date_display));
      var content = el('div', 'yayrev-reply-modal__content');
      content.innerHTML = reply.content; // wp_kses_post'ed by the server
      item.appendChild(content);
      list.appendChild(item);
    });
    return list;
  }

  function render(context) {
    var body = state.body;
    var review = context.review;
    var limit = parseInt(context.max_length, 10) || maxLength;
    state.review = review;
    body.innerHTML = '';

    body.appendChild(renderProduct(context.product));

    var thread = el('div', 'yayrev-reply-modal__thread');
    thread.appendChild(renderReview(review));
    if (context.replies && context.replies.length) {
      thread.appendChild(renderReplies(context.replies));
    }

    var composer = el('div', 'yayrev-reply-modal__composer');
    composer.appendChild(renderStoreHead(context.store.name));
    var textarea = el('textarea', 'yayrev-reply-modal__textarea');
    textarea.rows = 6;
    textarea.placeholder = i18n.placeholder;
    textarea.setAttribute('aria-label', i18n.placeholder);
    composer.appendChild(textarea);

    var foot = el('div', 'yayrev-reply-modal__composer-foot');
    var note = el('span', 'yayrev-reply-modal__note');
    note.innerHTML = LOCK_ICON;
    note.appendChild(document.createTextNode(i18n.publicNote));
    var counter = el('span', 'yayrev-reply-modal__counter');
    counter.setAttribute('aria-live', 'polite');
    foot.appendChild(note);
    foot.appendChild(counter);
    composer.appendChild(foot);

    var error = el('p', 'yayrev-reply-modal__error');
    error.setAttribute('role', 'alert');
    error.hidden = true;
    composer.appendChild(error);

    thread.appendChild(composer);
    body.appendChild(thread);

    var footer = el('div', 'yayrev-reply-modal__footer');
    var cancel = el('button', 'button yayrev-reply-modal__cancel', i18n.cancel);
    cancel.type = 'button';
    cancel.addEventListener('click', close);
    var submitLabel = review.status === 'pending' ? i18n.approveReply : i18n.replyNow;
    var submit = el('button', 'button button-primary yayrev-reply-modal__submit', submitLabel);
    submit.type = 'button';
    footer.appendChild(cancel);
    footer.appendChild(submit);
    state.dialog.appendChild(footer);

    function update() {
      var length = textarea.value.length;
      counter.textContent = formatNumber(length) + '/' + formatNumber(limit);
      counter.classList.toggle('is-over', length > limit);
      submit.disabled = state.sending || !textarea.value.trim() || length > limit;
    }

    textarea.addEventListener('input', function () {
      error.hidden = true;
      update();
    });

    submit.addEventListener('click', function () {
      if (submit.disabled) {
        return;
      }
      state.sending = true;
      textarea.disabled = true;
      cancel.disabled = true;
      submit.textContent = i18n.sending;
      update();

      request('POST', '/reviews/' + review.id + '/reply', {
        content: textarea.value.trim(),
        approve_parent: review.status === 'pending',
      })
        .then(function () {
          if (window.wp && window.wp.a11y) {
            window.wp.a11y.speak(i18n.sent);
          }
          // The list table and meta box are server-rendered: reload to show
          // the new reply count, the approved status and the reply itself.
          state.sending = false;
          close();
          window.location.reload();
        })
        .catch(function (err) {
          if (!state) {
            return;
          }
          state.sending = false;
          textarea.disabled = false;
          cancel.disabled = false;
          submit.textContent = submitLabel;
          error.textContent = err.message || i18n.sendError;
          error.hidden = false;
          update();
        });
    });

    update();
    textarea.focus();
  }

  // Capture phase, so WooCommerce/core comment handlers never see the click
  document.addEventListener(
    'click',
    function (event) {
      var button = event.target.closest && event.target.closest('.yayrev-reply-open[data-review-id]');
      if (!button) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      var reviewId = parseInt(button.getAttribute('data-review-id'), 10);
      if (reviewId > 0) {
        open(reviewId, button);
      }
    },
    true
  );
})(window, document);
