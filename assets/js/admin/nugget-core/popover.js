/**
 * Shared Add/Update/Delete nugget popover — the one piece nearly identical
 * across the DOM-mark and textarea surfaces (assets/js/admin/nugget-attach.js).
 * Surfaces differ only in how they get a selection and anchor point; this
 * module owns the popover DOM, REST calls, and global dismiss handling.
 */
// Dynamic + versioned — see the comment in nugget-attach.js.
var ver = new URL(import.meta.url).search;
var { intersects } = await import('./offset-math.js' + ver);
var { restRequest } = await import('./rest.js' + ver);

var popoverEl = null;
var isOrigin = null; // (target) => bool, set per-open, used by the outside-click dismiss

/**
 * Nugget saves/deletes happen here via plain REST, outside React's
 * query-cache lifecycle — the React "Nuggets" management list (react-query)
 * wouldn't otherwise know to refetch. Broadcast so it (or anything else) can
 * listen and invalidate its own cache (see apps/admin-settings/src/api/nuggets.ts).
 */
var CHANGE_EVENT = 'yayrev:nugget-changed';
function broadcastChange(reviewId, reviewType) {
  window.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: { reviewId: reviewId, reviewType: reviewType } }));
}

/** Surfaces mounted inside the React admin app (see api/nuggets.ts's
 * useNuggetErrorToast) turn this into a toast; the inline excerpt-text error
 * (set alongside every call site below) is what shows on the two WP-classic
 * surfaces this script also runs on, which have no React/toast to bridge to. */
var ERROR_EVENT = 'yayrev:nugget-error';
function broadcastError(message) {
  window.dispatchEvent(new CustomEvent(ERROR_EVENT, { detail: { message: message } }));
}

function request(config, path, options) {
  return restRequest(config, path, options);
}

export function closePopover() {
  if (popoverEl) {
    popoverEl.remove();
    popoverEl = null;
  }
  isOrigin = null;
}

/** True when `target` is inside the currently-open popover (e.g. to ignore a
 * surface's own mouseup handler firing from a click on the Save/Delete button). */
export function isPopoverTarget(target) {
  return !!(popoverEl && popoverEl.contains(target));
}

/**
 * @param {object} opts
 * @param {{start:number,end:number,text:string}} opts.sel
 * @param {{rect:DOMRect}|{x:number,y:number,keepSelection?:boolean}} opts.anchor
 * @param {Array<{id:number,start_offset:number,end_offset:number,orphaned:boolean}>} opts.existingNuggets
 * @param {number} opts.reviewId
 * @param {'product'|'store'} [opts.reviewType] defaults to 'product' (the two existing surfaces don't pass it)
 * @param {{restUrl:string,nonce:string,i18n:object}} opts.config
 * @param {(nextNuggets: object[]) => void} opts.onChange called with the updated nugget list on save/delete
 * @param {(target: EventTarget) => boolean} [opts.isOrigin] treated as "inside" for outside-click dismiss
 */
export function openPopover({ sel, anchor, existingNuggets, reviewId, reviewType, config, onChange, isOrigin: origin }) {
  closePopover();
  isOrigin = origin || null;

  var overlapping = existingNuggets.filter(function (n) {
    return !n.orphaned && intersects(sel.start, sel.end, n.start_offset, n.end_offset);
  });
  var exactMatch = existingNuggets.filter(function (n) {
    return !n.orphaned && n.start_offset === sel.start && n.end_offset === sel.end;
  })[0];
  var label = overlapping.length ? config.i18n.update : config.i18n.add;

  popoverEl = document.createElement('div');
  popoverEl.setAttribute('data-nugget-popover', '');
  popoverEl.className = 'yayrev-nugget-popover';
  // Captured so a slow save/delete can't close a DIFFERENT popover the user
  // has since opened (openPopover() reassigns the module-level popoverEl).
  var thisPopover = popoverEl;
  function closeIfStillCurrent() {
    if (popoverEl === thisPopover) {
      closePopover();
    }
  }

  var excerpt = document.createElement('p');
  excerpt.className = 'yayrev-nugget-popover__excerpt';
  excerpt.textContent = sel.text.length > 120 ? sel.text.slice(0, 117) + '…' : sel.text;

  var actions = document.createElement('div');
  actions.className = 'yayrev-nugget-popover__actions';

  var keepSelection = !!(anchor && anchor.keepSelection);
  var preventBlur = function (event) {
    // Textarea-only: keep native selection visually intact while the user
    // reads the popover, instead of collapsing it as soon as focus leaves.
    event.preventDefault();
  };

  var saveBtn = document.createElement('button');
  saveBtn.type = 'button';
  saveBtn.className = 'button button-primary yayrev-nugget-popover__btn';
  saveBtn.textContent = label;
  if (keepSelection) {
    saveBtn.addEventListener('mousedown', preventBlur);
  }
  saveBtn.addEventListener('click', function () {
    saveBtn.disabled = true;
    saveBtn.textContent = config.i18n.saving;
    request(config, '/nuggets', {
      method: 'POST',
      body: JSON.stringify({
        review_id: reviewId,
        review_type: reviewType || 'product',
        content: sel.text,
        start_offset: sel.start,
        end_offset: sel.end,
      }),
    })
      .then(function (data) {
        var replacedIds = data.replaced_ids || [];
        var next = existingNuggets.filter(function (n) {
          return replacedIds.indexOf(n.id) === -1;
        });
        next.push(data.nugget);
        onChange(next);
        broadcastChange(reviewId, reviewType || 'product');
        closeIfStillCurrent();
      })
      .catch(function (err) {
        saveBtn.disabled = false;
        saveBtn.textContent = label;
        var message = err.message || config.i18n.error;
        excerpt.textContent = message;
        excerpt.classList.add('is-error');
        broadcastError(message);
      });
  });
  actions.appendChild(saveBtn);

  if (exactMatch) {
    var deleteBtn = document.createElement('button');
    deleteBtn.type = 'button';
    deleteBtn.className = 'button yayrev-nugget-popover__btn yayrev-nugget-popover__btn--delete';
    deleteBtn.textContent = config.i18n.delete;
    if (keepSelection) {
      deleteBtn.addEventListener('mousedown', preventBlur);
    }
    deleteBtn.addEventListener('click', function () {
      deleteBtn.disabled = true;
      saveBtn.disabled = true;
      deleteBtn.textContent = config.i18n.deleting;
      request(config, '/nuggets/' + exactMatch.id, { method: 'DELETE' })
        .then(function () {
          var next = existingNuggets.filter(function (n) {
            return n.id !== exactMatch.id;
          });
          onChange(next);
          broadcastChange(reviewId, reviewType || 'product');
          closeIfStillCurrent();
        })
        .catch(function (err) {
          deleteBtn.disabled = false;
          saveBtn.disabled = false;
          deleteBtn.textContent = config.i18n.delete;
          var message = err.message || config.i18n.error;
          excerpt.textContent = message;
          excerpt.classList.add('is-error');
          broadcastError(message);
        });
    });
    actions.appendChild(deleteBtn);
  }

  popoverEl.appendChild(excerpt);
  popoverEl.appendChild(actions);
  document.body.appendChild(popoverEl);

  var gap = 8;
  var x = anchor.rect ? anchor.rect.left : anchor.x;
  var yTop = anchor.rect ? anchor.rect.top : anchor.y;
  var yBottom = anchor.rect ? anchor.rect.bottom : anchor.y;
  var top = yTop + window.scrollY - popoverEl.offsetHeight - gap;
  if (top < window.scrollY + gap) {
    top = yBottom + window.scrollY + gap;
  }
  var left = Math.max(
    gap,
    Math.min(x + window.scrollX, window.scrollX + document.documentElement.clientWidth - popoverEl.offsetWidth - gap),
  );
  popoverEl.style.top = top + 'px';
  popoverEl.style.left = left + 'px';
}

document.addEventListener('mousedown', function (event) {
  if (!popoverEl) {
    return;
  }
  var target = event.target;
  if (popoverEl.contains(target)) {
    return;
  }
  if (isOrigin && isOrigin(target)) {
    return;
  }
  closePopover();
});

document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape') {
    closePopover();
  }
});
