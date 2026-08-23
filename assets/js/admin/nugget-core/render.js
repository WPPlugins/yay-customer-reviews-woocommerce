/**
 * Highlight rendering: DOM mutation (shared by vanilla admin + React, which
 * both wrap saved nugget ranges in <mark> over real DOM), string builder
 * (textarea overlay, no DOM children possible), and HTML->plaintext (the
 * disabled-extension fallback render).
 */
import { buildOffsetMap, buildOffsetMapForHtml, normToRawRange } from './offset-math.js';

function escapeHtml(text) {
  var div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

/**
 * Build an HTML string of `raw` with normalized [start,end) ranges wrapped in
 * <mark class="yayrev-nugget">. Pure string builder (no DOM mutation) — used
 * to render a read-only highlight backdrop behind a <textarea>. `raw` is a
 * <textarea>.value, so any comment_content markup is LITERAL text here (not
 * parsed tags) — use the tag-aware map so ranges land on the same characters
 * the DB offsets (computed against tag-stripped plaintext) actually mean.
 */
export function buildHighlightHtml(raw, ranges) {
  var map = buildOffsetMapForHtml(raw);
  var rawRanges = [];
  ranges.forEach(function (r) {
    var rawRange = normToRawRange(map, raw, r.start, r.end);
    if (rawRange) {
      rawRanges.push(rawRange);
    }
  });
  rawRanges.sort(function (a, b) {
    return a.start - b.start;
  });

  var html = '';
  var cursor = 0;
  rawRanges.forEach(function (r) {
    if (r.start < cursor) {
      return; // defensive: server enforces non-overlap, skip malformed input
    }
    html += escapeHtml(raw.slice(cursor, r.start));
    html += '<mark class="yayrev-nugget">' + escapeHtml(raw.slice(r.start, r.end)) + '</mark>';
    cursor = r.end;
  });
  html += escapeHtml(raw.slice(cursor));
  return html;
}

/** Remove previously injected highlight marks */
export function clearHighlights(container) {
  container.querySelectorAll('mark.yayrev-nugget').forEach(function (mark) {
    var parent = mark.parentNode;
    while (mark.firstChild) {
      parent.insertBefore(mark.firstChild, mark);
    }
    parent.removeChild(mark);
    parent.normalize();
  });
}

function wrapRawRange(container, rawStart, rawEnd, id) {
  var walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
  var pos = 0;
  var targets = [];
  var node;
  while ((node = walker.nextNode())) {
    var len = node.textContent.length;
    var nodeStart = pos;
    var nodeEnd = pos + len;
    pos = nodeEnd;
    if (nodeEnd <= rawStart || nodeStart >= rawEnd) {
      continue;
    }
    if (node.parentNode.closest('mark.yayrev-nugget, script, style')) {
      continue;
    }
    targets.push({ node: node, from: Math.max(0, rawStart - nodeStart), to: Math.min(len, rawEnd - nodeStart) });
  }
  targets.forEach(function (t) {
    var target = t.node;
    if (t.to < target.textContent.length) {
      target.splitText(t.to);
    }
    if (t.from > 0) {
      target = target.splitText(t.from);
    }
    var mark = document.createElement('mark');
    mark.className = 'yayrev-nugget';
    mark.dataset.nuggetId = String(id);
    target.parentNode.insertBefore(mark, target);
    mark.appendChild(target);
  });
}

/**
 * Wrap normalized ranges [{start, end, id}] in <mark class="yayrev-nugget"> spans.
 * Walks text nodes; splits at boundaries; skips ranges that no longer map (orphans).
 */
export function highlightRanges(container, ranges) {
  clearHighlights(container);
  var raw = container.textContent || '';
  var map = buildOffsetMap(raw);
  ranges.forEach(function (r) {
    var rawRange = normToRawRange(map, raw, r.start, r.end);
    if (!rawRange) {
      return;
    }
    wrapRawRange(container, rawRange.start, rawRange.end, r.id);
  });
}

/**
 * Strip tags + decode entities like the server's wp_strip_all_tags/html_entity_decode.
 * DOMParser produces an inert document — nothing executes.
 */
export function htmlToPlain(html) {
  return new DOMParser().parseFromString(html, 'text/html').body.textContent || '';
}
