/**
 * Unified nugget attach script — one file for all three admin surfaces that
 * let an admin select review text and save it as a "nugget" highlight:
 * the WP Product Reviews list page, the React dashboard/Add-Nugget dialog,
 * and the single review-edit page's <textarea>. Reads window.yayrevNuggets
 * (localized per-screen by NuggetAdminHooks::enqueue_assets()) and starts
 * whichever surface(s) that screen's config calls for — see
 * nugget-core/{dom-mark-surface,textarea-surface}.js for the actual logic.
 */
import { startDomMarkSurface } from './nugget-core/dom-mark-surface.js';
import { startTextareaSurface } from './nugget-core/textarea-surface.js';

(function (window, document) {
  'use strict';

  var config = window.yayrevNuggets;
  if (!config) {
    return;
  }

  if (config.textarea) {
    startTextareaSurface(config);
  }

  if (config.contentSelector) {
    var surface = startDomMarkSurface(config);
    surface.scan(document);

    // React surfaces mount their containers asynchronously (after their own
    // data fetch), unlike the two PHP-rendered surfaces — watch for late
    // arrivals instead of relying on a single scan at load.
    if (config.observeRoot) {
      var root = document.querySelector(config.observeRoot);
      if (root) {
        var rescanTimer = null;
        var observer = new MutationObserver(function () {
          window.clearTimeout(rescanTimer);
          rescanTimer = window.setTimeout(function () {
            surface.scan(root);
          }, 50);
        });
        observer.observe(root, { childList: true, subtree: true });
      }
    }
  }
})(window, document);
