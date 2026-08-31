/**
 * Read-only highlight backdrop behind the single review edit page's
 * <textarea id="content"> (classic "highlight-within-textarea" technique):
 * an absolutely-positioned div with matching font metrics renders the same
 * text with <mark> spans; the real textarea sits on top with a transparent
 * background so its native editing/caret/selection keep working unmodified.
 */
// Stays a STATIC import (unlike its sibling vanilla-only files): this file is
// ALSO consumed by apps/admin-settings via the `@nugget-core` Vite alias
// (see nugget-core/index.js), and Vite/Rollup can't statically bundle a
// computed dynamic import specifier. render.js is small/stable and reached
// via a versioned dynamic import from its own callers (dom-mark-surface.js,
// textarea-surface.js), so this residual unversioned edge is low-risk.
import { buildHighlightHtml } from './render.js';

var COPIED_STYLES = [
  'boxSizing', 'width', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
  'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth',
  'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'tabSize',
];

var textarea = null;
var overlay = null;
var pendingRanges = null; // last render() request received before mount finished

/**
 * WordPress prints quicktags' `canvas.parentNode.insertBefore(toolbar, canvas)`
 * call from WP_Editor::editor_js() (admin_print_footer_scripts priority 50),
 * which runs AFTER our own enqueued footer script (_wp_footer_scripts, priority
 * 10). If we reparent the textarea before that runs, quicktags inserts its
 * toolbar as a sibling INSIDE our wrapper instead of before it, shifting the
 * overlay's top:0 origin down onto the toolbar. Wait for QTags.instances[id]
 * (set synchronously once quicktags() has run) before mounting; give up and
 * mount anyway after ~1.2s in case quicktags is disabled for this field.
 */
function whenQuicktagsReady(id, callback) {
  var attempts = 0;
  (function check() {
    var ready = window.QTags && window.QTags.instances && window.QTags.instances[id];
    if (ready || ++attempts > 40) {
      callback();
      return;
    }
    window.setTimeout(check, 30);
  })();
}

export function mount(target) {
  if (overlay || textarea) {
    return; // already mounted or mount already scheduled
  }
  textarea = target;
  whenQuicktagsReady(target.id, doMount);
}

function doMount() {
  var wrap = document.createElement('div');
  wrap.className = 'yayrev-nugget-editor-wrap';
  textarea.parentNode.insertBefore(wrap, textarea);

  overlay = document.createElement('div');
  overlay.className = 'yayrev-nugget-overlay';
  wrap.appendChild(overlay);
  wrap.appendChild(textarea);

  var computed = window.getComputedStyle(textarea);
  COPIED_STYLES.forEach(function (prop) {
    overlay.style[prop] = computed[prop];
  });
  textarea.classList.add('yayrev-nugget-textarea-transparent');

  textarea.addEventListener('scroll', syncScroll);
  window.addEventListener('resize', function () {
    overlay.style.width = window.getComputedStyle(textarea).width;
  });

  if (pendingRanges) {
    render(pendingRanges);
  }
}

function syncScroll() {
  overlay.style.transform = 'translateY(-' + textarea.scrollTop + 'px)';
}

/**
 * @param {Array<{start:number,end:number}>} ranges normalized [start,end) offsets
 */
export function render(ranges) {
  pendingRanges = ranges;
  if (!overlay || !textarea) {
    return; // mount() still waiting on quicktags; doMount() will flush pendingRanges
  }
  overlay.innerHTML = buildHighlightHtml(textarea.value, ranges);
  syncScroll();
}
