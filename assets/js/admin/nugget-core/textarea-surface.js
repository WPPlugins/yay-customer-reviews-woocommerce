/**
 * Textarea surface: the single review-edit page's native <textarea id="content">
 * (WP core comment editor, tinymce off) can't hold DOM children, so highlights
 * render in a backdrop overlay (textarea-overlay.js, UNCHANGED — keeps its
 * quicktags-timing fix) instead of wrapping <mark> in the field itself.
 * Selection is read via selectionStart/selectionEnd, not the Range API.
 *
 * The WP-core textarea can't carry a data-review-id attribute (it's not our
 * markup), so its review id rides in config.textarea.reviewId — the one
 * justified exception to selector-based self-discovery in this module set.
 */
// Dynamic + versioned — see the comment in nugget-attach.js.
var ver = new URL(import.meta.url).search;
var { textareaSelectionToOffsets } = await import('./offset-math.js' + ver);
var { restRequest } = await import('./rest.js' + ver);
var { openPopover, closePopover, isPopoverTarget } = await import('./popover.js' + ver);
var { mount, render: renderOverlay } = await import('./textarea-overlay.js' + ver);

export function startTextareaSurface(config) {
  var textareaCfg = config.textarea;
  var textarea = document.querySelector(textareaCfg.selector);
  if (!textarea) {
    return;
  }

  var reviewId = textareaCfg.reviewId;
  var nuggets = [];

  function renderHighlights() {
    var ranges = nuggets
      .filter(function (n) {
        return !n.orphaned;
      })
      .map(function (n) {
        return { start: n.start_offset, end: n.end_offset };
      });
    renderOverlay(ranges);
  }

  function renderMetaList() {
    var list = document.getElementById('yayrev-nugget-meta-list');
    if (!list) {
      return;
    }
    var visible = nuggets.filter(function (n) {
      return !n.orphaned;
    });
    list.innerHTML = '';
    visible.forEach(function (n) {
      var li = document.createElement('li');
      li.className = 'yayrev-nugget-meta-item';

      var content = document.createElement('span');
      content.className = 'yayrev-nugget-meta-item__content';
      content.textContent = '“' + (n.display_content || n.content) + '”';

      var status = document.createElement('span');
      status.className = 'yayrev-nugget-meta-item__status is-' + n.status;
      status.textContent = n.status.charAt(0).toUpperCase() + n.status.slice(1);

      li.appendChild(content);
      li.appendChild(status);
      list.appendChild(li);
    });

    var empty = document.querySelector('.yayrev-nugget-meta-empty');
    if (empty) {
      empty.style.display = visible.length ? 'none' : '';
    }
  }

  mount(textarea);

  restRequest(config, '/nuggets/by-reviews?ids=' + reviewId, { method: 'GET' })
    .then(function (data) {
      nuggets = (data.items_by_review && data.items_by_review[reviewId]) || [];
      renderHighlights();
      renderMetaList();
    })
    .catch(function () {
      /* silent: highlights are non-critical */
    });

  var reflowTimer = null;
  textarea.addEventListener('input', function () {
    // Debounced: offsets don't move as you type, this only keeps the
    // backdrop text in sync so it doesn't visually drift from the textarea.
    window.clearTimeout(reflowTimer);
    reflowTimer = window.setTimeout(renderHighlights, 150);
  });

  function handleSelectionChange(x, y) {
    var sel = textareaSelectionToOffsets(textarea);
    if (!sel) {
      closePopover();
      return;
    }
    openPopover({
      sel: sel,
      anchor: { x: x, y: y, keepSelection: true },
      existingNuggets: nuggets,
      reviewId: reviewId,
      config: config,
      onChange: function (next) {
        nuggets = next;
        renderHighlights();
        renderMetaList();
      },
      isOrigin: function (target) {
        return target === textarea;
      },
    });
  }

  textarea.addEventListener('mouseup', function (event) {
    if (isPopoverTarget(event.target)) {
      return;
    }
    handleSelectionChange(event.clientX, event.clientY);
  });

  textarea.addEventListener('keyup', function (event) {
    // Keyboard-driven selection (shift+arrow, select-all): anchor near the textarea top
    var isSelectionKey = event.shiftKey || event.key === 'a';
    if (!isSelectionKey) {
      return;
    }
    var rect = textarea.getBoundingClientRect();
    handleSelectionChange(rect.left + 16, rect.top + 16);
  });

  renderMetaList();
}
