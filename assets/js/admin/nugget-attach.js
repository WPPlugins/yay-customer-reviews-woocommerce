/**
 * Unified nugget attach script — one file for all three admin surfaces that
 * let an admin select review text and save it as a "nugget" highlight:
 * the WP Product Reviews list page, the React dashboard/Add-Nugget dialog,
 * and the single review-edit page's <textarea>. Reads window.yayrevNuggets
 * (localized per-screen by NuggetAdminHooks::enqueue_assets()) and starts
 * whichever surface(s) that screen's config calls for — see
 * nugget-core/{dom-mark-surface,textarea-surface}.js for the actual logic.
 */
// Dynamic + versioned instead of `import './x.js'`: wp_enqueue_script() only
// puts WordPress's ?ver= cache-buster on THIS file's own <script> src — a
// static import specifier can't carry a query string, so bumping the plugin
// version bumped this file's URL but left every file it imports serving
// whatever a CDN/browser had cached for its bare (unversioned) URL,
// potentially indefinitely. import.meta.url is THIS module's own resolved
// URL, including the ?ver= it was loaded with — reuse that same query string
// on every relative import so the whole graph busts together. Every other
// file in nugget-core/ that has its own imports repeats this same pattern.
var ver = new URL(import.meta.url).search;
var { startDomMarkSurface } = await import('./nugget-core/dom-mark-surface.js' + ver);
var { startTextareaSurface } = await import('./nugget-core/textarea-surface.js' + ver);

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
