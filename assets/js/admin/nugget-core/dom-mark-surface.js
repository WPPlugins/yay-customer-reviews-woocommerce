/**
 * DOM-<mark> surface: containers whose innerHTML already IS the (server
 * wp_kses'd) review content — the WP Product Reviews list page and the React
 * dashboard/Add-Nugget dialog both render this same contract (see
 * assets/js/admin/nugget-attach.js). This module discovers containers,
 * fetches + renders their nugget highlights, and wires the selection popover.
 *
 * Containers carry an optional `data-review-type` ('product' | 'store'),
 * defaulting to 'product' when absent (backward compatible with the two
 * existing product-only surfaces). review_id is NOT unique across types, so
 * the local nugget cache and the `by-reviews` prefetch are both keyed/batched
 * per type — see keyFor() below.
 */
// Dynamic + versioned — see the comment in nugget-attach.js for why a plain
// `import './x.js'` here would leave these files permanently CDN/browser
// cached under an unversioned URL, immune to plugin-version cache-busting.
var ver = new URL(import.meta.url).search;
var { selectionToOffsets } = await import('./offset-math.js' + ver);
var { highlightRanges } = await import('./render.js' + ver);
var { restRequest } = await import('./rest.js' + ver);
var { openPopover, closePopover, isPopoverTarget } = await import('./popover.js' + ver);

var INIT_ATTR = 'data-yayrev-nugget-init';

function reviewTypeOf(container) {
  return container.dataset.reviewType || 'product';
}

/** A Range boundary point's node -> the element to call .closest() on */
function elementOf(node) {
  return node && (node.nodeType === 1 ? node : node.parentElement);
}

/** Composite cache key — review_id alone collides across review types. */
function keyFor(reviewId, reviewType) {
  return reviewType + ':' + reviewId;
}

export function startDomMarkSurface(config) {
  var selector = config.contentSelector;
  var nuggetsByReview = {};

  function highlightReview(container) {
    var reviewId = container.dataset.reviewId;
    var reviewType = reviewTypeOf(container);
    var items = (nuggetsByReview[keyFor(reviewId, reviewType)] || []).filter(function (n) {
      return !n.orphaned;
    });
    highlightRanges(
      container,
      items.map(function (n) {
        return { start: n.start_offset, end: n.end_offset, id: n.id };
      }),
    );
  }

  function fetchByType(reviewType, containers) {
    var ids = containers
      .map(function (el) {
        return el.dataset.reviewId;
      })
      .filter(Boolean);
    if (!ids.length) {
      return;
    }
    restRequest(
      config,
      '/nuggets/by-reviews?ids=' + ids.join(',') + '&review_type=' + reviewType,
      { method: 'GET' },
    )
      .then(function (data) {
        Object.keys(data.items_by_review || {}).forEach(function (reviewId) {
          nuggetsByReview[keyFor(reviewId, reviewType)] = data.items_by_review[reviewId];
        });
        containers.forEach(highlightReview);
      })
      .catch(function () {
        /* silent: highlights are non-critical */
      });
  }

  /** Batch one `by-reviews` request per type — a single surface (e.g. the Add
   * Nugget dialog) can host both product and store containers at once. */
  function loadAndHighlight(containers) {
    var byType = {};
    containers.forEach(function (el) {
      var type = reviewTypeOf(el);
      (byType[type] = byType[type] || []).push(el);
    });
    Object.keys(byType).forEach(function (type) {
      fetchByType(type, byType[type]);
    });
  }

  /** Scan `root` for un-init'd containers, mark them, fetch + highlight the new ones. */
  function scan(root) {
    var all = Array.prototype.slice.call((root || document).querySelectorAll(selector));
    var fresh = all.filter(function (el) {
      if (el.hasAttribute(INIT_ATTR)) {
        return false;
      }
      el.setAttribute(INIT_ATTR, '');
      return true;
    });
    if (fresh.length) {
      loadAndHighlight(fresh);
    }
  }

  /**
   * The same review can be mounted in more than one container at once (e.g.
   * the Store Reviews list row AND its "Review Details" dialog, open
   * simultaneously) — each holds its own copy of the rendered marks. A
   * save/delete only re-renders the ONE container the selection happened in
   * (see popover.js's onChange), so without this, closing the dialog leaves
   * the list row showing stale highlights. Re-fetch + re-render every
   * currently-mounted container for that exact review_id + review_type
   * whenever ANY surface reports a change.
   */
  window.addEventListener('yayrev:nugget-changed', function (event) {
    var detail = event.detail || {};
    if (detail.reviewId == null) {
      return;
    }
    var changedType = detail.reviewType || 'product';
    var matches = Array.prototype.slice.call(document.querySelectorAll(selector)).filter(function (el) {
      return String(el.dataset.reviewId) === String(detail.reviewId) && reviewTypeOf(el) === changedType;
    });
    if (matches.length) {
      loadAndHighlight(matches);
    }
  });

  document.addEventListener('mouseup', function (event) {
    if (isPopoverTarget(event.target)) {
      return;
    }
    window.setTimeout(function () {
      var selection = window.getSelection();
      var container = null;
      if (selection && selection.rangeCount && !selection.isCollapsed) {
        var range = selection.getRangeAt(0);
        // Prefer the start point's container, falling back to the end point's.
        // The commonAncestorContainer alone isn't enough: a selection that
        // overflows past our container (e.g. triple-click "select paragraph"
        // commonly extends into a following sibling) has a common ancestor
        // ABOVE our container in the tree, and .closest() only walks upward —
        // it can never find a DESCENDANT match there.
        var startEl = elementOf(range.startContainer);
        var endEl = elementOf(range.endContainer);
        container = (startEl && startEl.closest(selector)) || (endEl && endEl.closest(selector)) || null;
      }
      if (!container) {
        closePopover();
        return;
      }
      var sel = selectionToOffsets(container, selection);
      if (!sel) {
        closePopover();
        return;
      }
      var reviewId = container.dataset.reviewId;
      var reviewType = reviewTypeOf(container);
      var cacheKey = keyFor(reviewId, reviewType);
      openPopover({
        sel: sel,
        anchor: { rect: selection.getRangeAt(0).getBoundingClientRect() },
        existingNuggets: nuggetsByReview[cacheKey] || [],
        reviewId: parseInt(reviewId, 10),
        reviewType: reviewType,
        config: config,
        onChange: function (next) {
          nuggetsByReview[cacheKey] = next;
          window.getSelection().removeAllRanges();
          highlightReview(container);
        },
        isOrigin: function (target) {
          return container.contains(target);
        },
      });
    }, 0);
  });

  return { scan: scan };
}
