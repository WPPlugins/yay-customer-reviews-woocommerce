/**
 * DOM-<mark> surface: containers whose innerHTML already IS the (server
 * wp_kses'd) review content — the WP Product Reviews list page and the React
 * dashboard/Add-Nugget dialog both render this same contract (see
 * assets/js/admin/nugget-attach.js). This module discovers containers,
 * fetches + renders their nugget highlights, and wires the selection popover.
 */
import { selectionToOffsets } from './offset-math.js';
import { highlightRanges } from './render.js';
import { restRequest } from './rest.js';
import { openPopover, closePopover, isPopoverTarget } from './popover.js';

var INIT_ATTR = 'data-yayrev-nugget-init';

export function startDomMarkSurface(config) {
  var selector = config.contentSelector;
  var nuggetsByReview = {};

  function highlightReview(container) {
    var reviewId = container.dataset.reviewId;
    var items = (nuggetsByReview[reviewId] || []).filter(function (n) {
      return !n.orphaned;
    });
    highlightRanges(
      container,
      items.map(function (n) {
        return { start: n.start_offset, end: n.end_offset, id: n.id };
      }),
    );
  }

  function loadAndHighlight(containers) {
    var ids = containers
      .map(function (el) {
        return el.dataset.reviewId;
      })
      .filter(Boolean);
    if (!ids.length) {
      return;
    }
    restRequest(config, '/nuggets/by-reviews?ids=' + ids.join(','), { method: 'GET' })
      .then(function (data) {
        Object.keys(data.items_by_review || {}).forEach(function (reviewId) {
          nuggetsByReview[reviewId] = data.items_by_review[reviewId];
        });
        containers.forEach(highlightReview);
      })
      .catch(function () {
        /* silent: highlights are non-critical */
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

  document.addEventListener('mouseup', function (event) {
    if (isPopoverTarget(event.target)) {
      return;
    }
    window.setTimeout(function () {
      var selection = window.getSelection();
      var container = null;
      if (selection && selection.rangeCount && !selection.isCollapsed) {
        var node = selection.getRangeAt(0).commonAncestorContainer;
        var el = node.nodeType === 1 ? node : node.parentElement;
        container = el ? el.closest(selector) : null;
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
      openPopover({
        sel: sel,
        anchor: { rect: selection.getRangeAt(0).getBoundingClientRect() },
        existingNuggets: nuggetsByReview[reviewId] || [],
        reviewId: parseInt(reviewId, 10),
        config: config,
        onChange: function (next) {
          nuggetsByReview[reviewId] = next;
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
