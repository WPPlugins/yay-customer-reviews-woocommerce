/**
 * Selection <-> normalized-plaintext offset math for nuggets.
 *
 * CONTRACT: normalize() must produce byte-for-byte the same string as PHP
 * NuggetService::normalize_plaintext() (nbsp -> space, collapse whitespace, trim).
 * Offsets stored in DB are positions in this normalized string.
 */

function isWhitespace(ch) {
  return /\s/.test(ch) || ch === ' ';
}

/** Collapse whitespace exactly like the server */
export function normalize(text) {
  return text.replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
}

/**
 * Map raw text -> normalized offsets.
 * map[i] = number of normalized chars produced by raw.slice(0, i).
 */
export function buildOffsetMap(raw) {
  var map = new Array(raw.length + 1);
  var norm = 0;
  var prevWs = true; // leading whitespace produces nothing (trim)
  map[0] = 0;
  for (var i = 0; i < raw.length; i++) {
    if (isWhitespace(raw[i])) {
      if (!prevWs) {
        norm++; // first ws of a run produces one space
        prevWs = true;
      }
    } else {
      norm++;
      prevWs = false;
    }
    map[i + 1] = norm;
  }
  return map;
}

/**
 * Like buildOffsetMap(), but also treats `<...>` runs as tags producing
 * nothing — for use against a <textarea>.value, which holds comment_content
 * markup as LITERAL characters (tags aren't parsed by the browser there),
 * unlike container.textContent which the DOM has already stripped of tags.
 * Mirrors NuggetService::normalize_plaintext()'s wp_strip_all_tags() step,
 * walked char-by-char so normToRawRange() can still map back to raw indices.
 */
export function buildOffsetMapForHtml(raw) {
  var map = new Array(raw.length + 1);
  var norm = 0;
  var prevWs = true;
  var inTag = false;
  map[0] = 0;
  for (var i = 0; i < raw.length; i++) {
    var ch = raw[i];
    if (inTag) {
      if (ch === '>') {
        inTag = false;
      }
      map[i + 1] = norm;
      continue;
    }
    if (ch === '<') {
      inTag = true;
      map[i + 1] = norm;
      continue;
    }
    if (isWhitespace(ch)) {
      if (!prevWs) {
        norm++;
        prevWs = true;
      }
    } else {
      norm++;
      prevWs = false;
    }
    map[i + 1] = norm;
  }
  return map;
}

/** normalize(), but strips tags first — the buildOffsetMapForHtml() counterpart of normalize() */
export function normalizeHtml(raw) {
  return normalize(raw.replace(/<[^>]*>/g, ''));
}

/** Convert a normalized range back to a raw-text range [start, end) */
export function normToRawRange(map, raw, normStart, normEnd) {
  var rawStart = -1;
  var rawEnd = -1;
  for (var i = 0; i < raw.length; i++) {
    var produces = map[i + 1] > map[i];
    if (produces && rawStart === -1 && map[i] >= normStart) {
      rawStart = i;
    }
    if (produces && map[i + 1] <= normEnd) {
      rawEnd = i + 1;
    }
    if (map[i + 1] > normEnd) {
      break;
    }
  }
  return rawStart === -1 || rawEnd === -1 || rawEnd <= rawStart ? null : { start: rawStart, end: rawEnd };
}

/** Raw offset of a DOM point (node, offset) inside container, via range length */
function rawOffsetOf(container, node, offset) {
  var range = document.createRange();
  range.selectNodeContents(container);
  range.setEnd(node, offset);
  return range.toString().length;
}

/**
 * Current selection inside container -> { start, end, text } in normalized coords.
 * Trims whitespace edges. Returns null when empty/outside.
 *
 * A selection endpoint can legitimately land OUTSIDE `container` even when the
 * user's intent is "select this review's text" — e.g. triple-click ("select
 * paragraph") commonly extends the Range's end into the next sibling element
 * (a badge, a button) when there's no hard block boundary between them, and a
 * drag can overshoot past the container's edge the same way. Requiring BOTH
 * endpoints strictly inside `container` made those selections silently no-op
 * (no error, `openPopover` just never got called) — clamp to the container's
 * own bounds instead, matching what the user actually meant.
 */
export function selectionToOffsets(container, selection) {
  if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
    return null;
  }
  var range = selection.getRangeAt(0);
  if (!range.intersectsNode(container)) {
    return null; // selection doesn't touch this container at all
  }
  var raw = container.textContent || '';
  var map = buildOffsetMap(raw);
  var normText = normalize(raw);
  var startRaw = container.contains(range.startContainer)
    ? rawOffsetOf(container, range.startContainer, range.startOffset)
    : 0; // start landed before/outside the container -> clamp to its beginning
  var endRaw = container.contains(range.endContainer)
    ? rawOffsetOf(container, range.endContainer, range.endOffset)
    : raw.length; // end overshot past the container -> clamp to its end
  var start = map[Math.max(0, Math.min(startRaw, raw.length))];
  var end = map[Math.max(0, Math.min(endRaw, raw.length))];
  while (start < end && normText[start] === ' ') {
    start++;
  }
  while (end > start && normText[end - 1] === ' ') {
    end--;
  }
  if (end <= start) {
    return null;
  }
  return { start: start, end: end, text: normText.slice(start, end) };
}

/**
 * Selection within a <textarea> -> normalized offsets (no Range API available).
 * textarea.value is the raw comment_content, browser-decoded already.
 */
export function textareaSelectionToOffsets(textarea) {
  var raw = textarea.value || '';
  if (textarea.selectionStart === textarea.selectionEnd) {
    return null;
  }
  var map = buildOffsetMapForHtml(raw);
  var normText = normalizeHtml(raw);
  var start = map[Math.min(textarea.selectionStart, raw.length)];
  var end = map[Math.min(textarea.selectionEnd, raw.length)];
  while (start < end && normText[start] === ' ') {
    start++;
  }
  while (end > start && normText[end - 1] === ' ') {
    end--;
  }
  if (end <= start) {
    return null;
  }
  return { start: start, end: end, text: normText.slice(start, end) };
}

/** [aStart,aEnd) intersects [bStart,bEnd) */
export function intersects(aStart, aEnd, bStart, bEnd) {
  return aStart < bEnd && bStart < aEnd;
}
