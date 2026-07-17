/**
 * YayReviews time localizer.
 *
 * Progressive enhancement for storefront dates: the server renders every date
 * as <time datetime="ISO+offset" data-yayrev-format="..."> (yayrev_time_tag()
 * in includes/functions.php) whose text is the site-timezone fallback. This
 * script rewrites that text in the visitor's own timezone at view time, which
 * also un-freezes relative dates ("3 days ago") served from page caches.
 *
 * Formats: 'relative' uses translated templates passed from PHP (parity with
 * yayrev_format_date()'s ladder and the plugin's .pot strings); short / long /
 * default / datetime use Intl.DateTimeFormat in the SITE locale so dates stay
 * in the same language as the surrounding page.
 *
 * On any failure (invalid datetime, missing Intl support, absent i18n payload)
 * the server-rendered site-timezone text is left untouched.
 */
(function () {
    'use strict';

    var i18n = window.yayrevTimeI18n || {};
    var locale = i18n.locale || document.documentElement.lang || undefined;

    var ABSOLUTE_FORMATS = {
        // Mirrors PHP 'M j, Y'.
        short: { month: 'short', day: 'numeric', year: 'numeric' },
        // Mirrors PHP 'F j, Y'.
        long: { month: 'long', day: 'numeric', year: 'numeric' },
        // WP's arbitrary date_format string is not reproducible in Intl;
        // a medium date is the accepted approximation.
        default: { dateStyle: 'medium' },
        // Date + time surfaces (e.g. vendor dashboard).
        datetime: { dateStyle: 'medium', timeStyle: 'short' },
        // Store reviews 'absolute' setting renders Y-m-d; en-CA is the
        // locale whose numeric date format is exactly YYYY-MM-DD.
        ymd: { year: 'numeric', month: '2-digit', day: '2-digit' }
    };

    var formatterCache = {};

    function absoluteFormatter(format) {
        if (!formatterCache[format]) {
            var fmtLocale = format === 'ymd' ? 'en-CA' : locale;
            try {
                formatterCache[format] = new Intl.DateTimeFormat(fmtLocale, ABSOLUTE_FORMATS[format]);
            } catch (e) {
                // Invalid site locale — fall back to the browser default.
                formatterCache[format] = new Intl.DateTimeFormat(undefined, ABSOLUTE_FORMATS[format]);
            }
        }
        return formatterCache[format];
    }

    /**
     * Translated relative-time ladder. Units and thresholds are identical to
     * the PHP yayrev_format_date() 'relative' branch, so the rewrite never
     * contradicts the server-rendered fallback wording.
     */
    function formatRelative(date) {
        var diff = Math.round((Date.now() - date.getTime()) / 1000);

        // Under a minute — also guards clock skew / future timestamps.
        if (diff < 60) {
            return i18n.justNow;
        }

        var pick = function (n, singular, plural) {
            return (n === 1 ? singular : plural).replace('%d', n);
        };

        if (diff < 3600) {
            return pick(Math.round(diff / 60), i18n.minute, i18n.minutes);
        }
        if (diff < 86400) {
            return pick(Math.round(diff / 3600), i18n.hour, i18n.hours);
        }
        if (diff < 604800) {
            return pick(Math.round(diff / 86400), i18n.day, i18n.days);
        }
        if (diff < 2592000) {
            return pick(Math.round(diff / 604800), i18n.week, i18n.weeks);
        }
        if (diff < 31536000) {
            return pick(Math.round(diff / 2592000), i18n.month, i18n.months);
        }
        return pick(Math.round(diff / 31536000), i18n.year, i18n.years);
    }

    function localizeOne(el) {
        try {
            var date = new Date(el.getAttribute('datetime'));
            if (isNaN(date.getTime())) {
                return;
            }

            var format = el.getAttribute('data-yayrev-format');
            var text;

            if (format === 'relative') {
                if (!i18n.minutes) {
                    return; // i18n payload missing — keep the server text.
                }
                text = formatRelative(date);
            } else if (format === 'hybrid') {
                // Store reviews 'relative' setting: "x ago" under a day,
                // plain date after (mirrors StoreReviewDisplayService::format_date).
                if (!i18n.minutes) {
                    return;
                }
                text = Date.now() - date.getTime() < 86400000
                    ? formatRelative(date)
                    : absoluteFormatter('default').format(date);
            } else if (ABSOLUTE_FORMATS[format]) {
                text = absoluteFormatter(format).format(date);
            } else {
                return;
            }

            el.textContent = text;
            el.setAttribute('data-yayrev-localized', '1');
            // Full timestamp on hover — visible text is date-only or relative.
            el.title = date.toLocaleString(locale);
        } catch (e) {
            // Keep the server-rendered site-timezone fallback.
        }
    }

    var SELECTOR = 'time[data-yayrev-format]:not([data-yayrev-localized])';

    function localize(root) {
        var scope = root && root.querySelectorAll ? root : document;

        // The root itself may be the <time> tag (observer passes added nodes).
        if (scope !== document && scope.matches && scope.matches(SELECTOR)) {
            localizeOne(scope);
        }

        var nodes = scope.querySelectorAll(SELECTOR);
        for (var i = 0; i < nodes.length; i++) {
            localizeOne(nodes[i]);
        }
    }

    /**
     * Dates injected after load (AJAX load-more, sliders, lightboxes, Q&A)
     * are localized automatically — no per-widget wiring.
     */
    function observe() {
        if (!window.MutationObserver || !document.body) {
            return;
        }
        new MutationObserver(function (mutations) {
            for (var m = 0; m < mutations.length; m++) {
                var added = mutations[m].addedNodes;
                for (var n = 0; n < added.length; n++) {
                    if (added[n].nodeType === 1) {
                        localize(added[n]);
                    }
                }
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    // Escape hatch for edge cases (e.g. markup built in detached fragments
    // that never transits the observed document).
    window.yayrevLocalizeTimes = localize;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            localize(document);
            observe();
        });
    } else {
        localize(document);
        observe();
    }
})();
