/**
 * YayRev Survey — per-question rendering + interaction + validation.
 *
 * One instance per question (create()), so single_page mode can have several
 * live simultaneously. Each instance owns its own answer state and (if
 * allow_screenshot) its own upload widget instance.
 */
(function () {
    'use strict';

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    var THUMB_UP_SVG = '<svg viewBox="0 0 24 24"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>';
    var THUMB_DOWN_SVG = '<svg viewBox="0 0 24 24"><path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"/></svg>';
    // Outlined by default, filled via CSS once .is-active — the icon carries the
    // rated/unrated state instead of the emoji-opacity trick it replaces.
    var STAR_SVG = '<svg class="yayrev-survey-star__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5l2.9 5.88 6.5.95-4.7 4.58 1.11 6.47L12 17.32l-5.81 3.06 1.11-6.47-4.7-4.58 6.5-.95z"/></svg>';

    function fieldHtml(question, bodyHtml) {
        return (
            '<div class="yayrev-survey-field" data-question-id="' + esc(question.id) + '">' +
                '<label class="yayrev-survey-label">' +
                    esc(question.question_text) +
                    (question.is_required ? '<span class="required" aria-hidden="true">*</span>' : '') +
                '</label>' +
                bodyHtml +
                '<span class="yayrev-survey-error" style="display:none;"></span>' +
                (question.allow_screenshot ? '<div class="yayrev-survey-upload-mount"></div>' : '') +
            '</div>'
        );
    }

    function bodyFor(question, i18n) {
        switch (question.type) {
            case 'text':
                return '<textarea class="yayrev-survey-textarea" rows="2"></textarea>';

            case 'star_rating':

                var stars = '';
                for (var s = 1; s <= 5; s++) {
                    stars += '<button type="button" class="yayrev-survey-star" data-value="' + s + '" aria-label="Rate ' + s + ' out of 5">' +
                        STAR_SVG +
                        '</button>';
                }
                return '<div class="yayrev-survey-stars">' + stars + '</div>';

            case 'emoji':
                var faces = (question.options || []).map(function (opt, index) {
                    return '<button type="button" class="yayrev-survey-emoji" data-value="' + (index + 1) + '">' +
                        '<span aria-hidden="true">' + esc(opt.value) + '</span>' +
                        '<span class="yayrev-survey-emoji__label">' + esc(opt.label) + '</span>' +
                        '</button>';
                }).join('');
                return '<div class="yayrev-survey-emoji-row">' + faces + '</div>';

            case 'nps':
                var scores = '';
                for (var n = 1; n <= 10; n++) {
                    scores += '<button type="button" class="yayrev-survey-nps-btn" data-value="' + n + '">' + n + '</button>';
                }
                return '<div class="yayrev-survey-nps">' + scores + '</div>' +
                    '<div class="yayrev-survey-nps-scale-labels"><span>' + esc(i18n.npsNotLikely || 'Not likely') + '</span><span>' + esc(i18n.npsVeryLikely || 'Very likely') + '</span></div>';

            case 'thumbs':
                return '<div class="yayrev-survey-choice-row">' +
                    '<button type="button" class="yayrev-survey-choice-btn yayrev-survey-choice-btn--icon-only" data-value="up" aria-label="' + esc(i18n.thumbsUp || 'Thumbs up') + '">' + THUMB_UP_SVG + '</button>' +
                    '<button type="button" class="yayrev-survey-choice-btn yayrev-survey-choice-btn--icon-only" data-value="down" aria-label="' + esc(i18n.thumbsDown || 'Thumbs down') + '">' + THUMB_DOWN_SVG + '</button>' +
                    '</div>';

            case 'yes_no':
                return '<div class="yayrev-survey-choice-row">' +
                    '<button type="button" class="yayrev-survey-choice-btn" data-value="yes">' + esc(i18n.yes || 'Yes') + '</button>' +
                    '<button type="button" class="yayrev-survey-choice-btn" data-value="no">' + esc(i18n.no || 'No') + '</button>' +
                    '</div>';

            case 'single_choice':
                return '<div class="yayrev-survey-options">' + (question.options || []).map(function (opt) {
                    return '<label class="yayrev-survey-option"><input type="radio" name="q_' + esc(question.id) + '" value="' + esc(opt.value) + '"><span>' + esc(opt.label) + '</span></label>';
                }).join('') + '</div>';

            case 'multiple_choice':
                return '<div class="yayrev-survey-options">' + (question.options || []).map(function (opt) {
                    return '<label class="yayrev-survey-option"><input type="checkbox" value="' + esc(opt.value) + '"><span>' + esc(opt.label) + '</span></label>';
                }).join('') + '</div>';

            default:
                return '';
        }
    }

    /**
     * @param {HTMLElement} container Element to render this question into.
     * @param {Object} question
     * @param {Object} i18n Labels (required, screenshotRequired, attachScreenshot, removeFile, invalidType, fileTooLarge, npsNotLikely, npsVeryLikely, thumbsUp, thumbsDown, yes, no).
     * @param {*} [initialValue] Previously given answer to restore (e.g. when returning to review after a submit error), matching getValue()'s shape per type.
     * @param {File[]} [initialFiles] Previously attached photos/videos to restore into the upload widget.
     */
    function create(container, question, i18n, initialValue, initialFiles) {
        var value = question.type === 'multiple_choice' ? [] : null;
        var uploadWidget = null;

        container.innerHTML = fieldHtml(question, bodyFor(question, i18n));
        var errorEl = container.querySelector('.yayrev-survey-error');

        function select(el, siblingSelector) {
            container.querySelectorAll(siblingSelector).forEach(function (n) { n.classList.remove('is-selected', 'is-active'); });
            el.classList.add('is-selected', 'is-active');
        }

        if (question.type === 'text') {
            container.querySelector('textarea').addEventListener('input', function (e) {
                value = e.target.value;
            });
        } else if (question.type === 'star_rating') {
            container.querySelectorAll('.yayrev-survey-star').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    value = Number(btn.getAttribute('data-value'));
                    container.querySelectorAll('.yayrev-survey-star').forEach(function (s) {
                        s.classList.toggle('is-active', Number(s.getAttribute('data-value')) <= value);
                    });
                });
            });
        } else if (question.type === 'emoji') {
            container.querySelectorAll('.yayrev-survey-emoji').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    value = Number(btn.getAttribute('data-value'));
                    select(btn, '.yayrev-survey-emoji');
                });
            });
        } else if (question.type === 'nps') {
            container.querySelectorAll('.yayrev-survey-nps-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    value = Number(btn.getAttribute('data-value'));
                    select(btn, '.yayrev-survey-nps-btn');
                });
            });
        } else if (question.type === 'thumbs' || question.type === 'yes_no') {
            container.querySelectorAll('.yayrev-survey-choice-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    value = btn.getAttribute('data-value');
                    select(btn, '.yayrev-survey-choice-btn');
                });
            });
        } else if (question.type === 'single_choice') {
            container.querySelectorAll('input[type="radio"]').forEach(function (input) {
                input.addEventListener('change', function () {
                    value = input.value;
                    container.querySelectorAll('.yayrev-survey-option').forEach(function (opt) {
                        opt.classList.toggle('is-selected', opt.contains(input) && input.checked);
                    });
                });
            });
        } else if (question.type === 'multiple_choice') {
            container.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
                input.addEventListener('change', function () {
                    value = Array.prototype.slice.call(container.querySelectorAll('input[type="checkbox"]:checked')).map(function (i) { return i.value; });
                    input.closest('.yayrev-survey-option').classList.toggle('is-selected', input.checked);
                });
            });
        }

        if (question.allow_screenshot && window.YayRevSurveyMediaUpload) {
            var mount = container.querySelector('.yayrev-survey-upload-mount');
            uploadWidget = window.YayRevSurveyMediaUpload.create(mount, i18n);
            if (initialFiles && initialFiles.length) {
                uploadWidget.restoreFiles(initialFiles);
            }
        }

        if (initialValue !== undefined && initialValue !== null) {
            restoreValue(initialValue);
        }

        function restoreValue(v) {
            value = v;
            if (question.type === 'text') {
                container.querySelector('textarea').value = v;
            } else if (question.type === 'star_rating') {
                container.querySelectorAll('.yayrev-survey-star').forEach(function (s) {
                    s.classList.toggle('is-active', Number(s.getAttribute('data-value')) <= v);
                });
            } else if (question.type === 'emoji') {
                container.querySelectorAll('.yayrev-survey-emoji').forEach(function (btn) {
                    if (Number(btn.getAttribute('data-value')) === v) select(btn, '.yayrev-survey-emoji');
                });
            } else if (question.type === 'nps') {
                container.querySelectorAll('.yayrev-survey-nps-btn').forEach(function (btn) {
                    if (Number(btn.getAttribute('data-value')) === v) select(btn, '.yayrev-survey-nps-btn');
                });
            } else if (question.type === 'thumbs' || question.type === 'yes_no') {
                container.querySelectorAll('.yayrev-survey-choice-btn').forEach(function (btn) {
                    if (btn.getAttribute('data-value') === v) select(btn, '.yayrev-survey-choice-btn');
                });
            } else if (question.type === 'single_choice') {
                container.querySelectorAll('input[type="radio"]').forEach(function (input) {
                    if (input.value === v) {
                        input.checked = true;
                        input.closest('.yayrev-survey-option').classList.add('is-selected');
                    }
                });
            } else if (question.type === 'multiple_choice') {
                var selected = Array.isArray(v) ? v : [v];
                container.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
                    if (selected.indexOf(input.value) !== -1) {
                        input.checked = true;
                        input.closest('.yayrev-survey-option').classList.add('is-selected');
                    }
                });
            }
        }

        function isEmpty() {
            return value === null || value === '' || (Array.isArray(value) && value.length === 0);
        }

        function validate() {
            var errors = [];
            if (question.is_required) {
                if (isEmpty()) {
                    errors.push(i18n.required || 'This question is required.');
                }
                if (question.allow_screenshot && !(uploadWidget && uploadWidget.getFiles().length > 0)) {
                    errors.push(i18n.screenshotRequired || 'Please attach a photo or video.');
                }
            }
            errorEl.textContent = errors.join(' ');
            errorEl.style.display = errors.length ? 'block' : 'none';
            return errors;
        }

        return {
            question: question,
            getValue: function () { return value; },
            getScreenshotFiles: function () { return uploadWidget ? uploadWidget.getFiles() : []; },
            validate: validate,
        };
    }

    window.YayRevSurveyRender = { create: create };
})();
