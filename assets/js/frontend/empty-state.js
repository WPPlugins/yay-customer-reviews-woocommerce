/**
 * YayReviews - Shared frontend empty-state renderer.
 *
 * SINGLE JS MIRROR of PHP `templates/partials/empty-state.php` (echoed via
 * yayrev_empty_state()). Every client-rendered empty list (Q&A, related
 * reviews modal) is built here — do NOT reintroduce inline empty markup or art.
 *
 * IMPORTANT: if you change the markup here, keep it identical to the PHP
 * partial so server-rendered and client-rendered states stay the same.
 * Styles live in assets/css/frontend/empty-state.css.
 *
 * @param {object} opts
 * @param {string} [opts.icon]   Front-bubble glyph: star (default) | question | gift.
 * @param {string} [opts.title]  Heading text (escaped).
 * @param {string} [opts.text]   Description text (escaped).
 * @param {object} [opts.action] { label, className, href } — <a> when href is
 *                               set, otherwise <button type="button">.
 * @returns {string} HTML string (caller injects via innerHTML).
 *
 * @package YayReviews
 */
(function (root) {
    'use strict';

    var ART =
        '<svg class="yayrev-empty-state__art" width="96" height="76" viewBox="0 0 96 76" fill="none" aria-hidden="true">' +
            '<ellipse cx="50" cy="40" rx="30" ry="32" fill="currentColor" fill-opacity="0.08"></ellipse>' +
            '<rect x="14" y="14" width="38" height="30" rx="6" fill="#fff" stroke="currentColor" stroke-width="1.5"></rect>' +
            '<path d="M22 44v8l8-8" fill="#fff" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path>' +
            '{{GLYPH}}' +
            '<rect x="46" y="32" width="32" height="26" rx="6" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5"></rect>' +
            '<path d="M70 58v7l-7-7" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path>' +
            '<circle cx="56" cy="43" r="1.2" fill="currentColor"></circle>' +
            '<circle cx="68" cy="43" r="1.2" fill="currentColor"></circle>' +
            '<path d="M57 49c2.5 2.5 7.5 2.5 10 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>' +
            '<path d="M8 50h6M11 47v6M82 20h6M85 17v6" stroke="currentColor" stroke-opacity="0.45" stroke-width="1.2" stroke-linecap="round"></path>' +
            '<circle cx="74" cy="12" r="1.5" fill="currentColor" fill-opacity="0.45"></circle>' +
            '<circle cx="90" cy="34" r="1.5" fill="currentColor" fill-opacity="0.45"></circle>' +
        '</svg>';

    // Glyph in the front bubble: a star for review lists, a question mark for Q&A,
    // a gift for rewards.
    var GLYPHS = {
        star: '<path d="M33 21.6l2 5.2 5.6.3-4.4 3.6 1.5 5.4-4.7-3.1-4.7 3.1 1.5-5.4-4.4-3.6 5.6-.3z" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path>',
        question: '<path d="M29 24a4 4 0 1 1 5.5 3.7c-1 .4-1.5 1.2-1.5 2.3v1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>' +
            '<circle cx="33" cy="36" r="1" fill="currentColor"></circle>',
        gift: '<rect x="26" y="28" width="14" height="9" rx="1" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.5"></rect><rect x="25" y="24.5" width="16" height="3.5" rx="1" fill="#fff" stroke="currentColor" stroke-width="1.5"></rect><path d="M33 24.5V37M33 24.5c-1.5-3-5-3-4.5-.5.3 1.2 2.5.5 4.5.5zm0 0c1.5-3 5-3 4.5-.5-.3 1.2-2.5.5-4.5.5z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>'
    };

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function render(opts) {
        opts = opts || {};
        var glyph = GLYPHS[opts.icon] || GLYPHS.star;
        var html = '<div class="yayrev-empty-state">' + ART.replace('{{GLYPH}}', glyph);

        if (opts.title) {
            html += '<p class="yayrev-empty-state__title">' + esc(opts.title) + '</p>';
        }
        if (opts.text) {
            html += '<p class="yayrev-empty-state__text">' + esc(opts.text) + '</p>';
        }

        var action = opts.action;
        if (action && action.label) {
            var cls = esc(('yayrev-empty-state__action ' + (action.className || '')).trim());
            html += action.href
                ? '<a href="' + esc(action.href) + '" class="' + cls + '">' + esc(action.label) + '</a>'
                : '<button type="button" class="' + cls + '">' + esc(action.label) + '</button>';
        }

        return html + '</div>';
    }

    root.YayRevEmptyState = { render: render };
})(window);
