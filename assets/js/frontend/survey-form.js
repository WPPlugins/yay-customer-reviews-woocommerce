/**
 * YayRev Survey — storefront shortcode orchestrator.
 *
 * Fetches the form (GET .../forms/{shortcodeId}), renders it in either
 * 'step' (one question per screen + conditional navigation) or 'form'
 * (flat list, no conditions — see Part 2/3 design decision) display mode,
 * and submits the whole response in one call.
 *
 * One instance per [yayrev_survey] mount on the page — createSurveyInstance()
 * gives each its own private state/content closure (keyed by that mount's own
 * data-shortcode-id), since a page can embed the shortcode more than once and
 * yayrevSurveyConfig itself only carries the shared, instance-agnostic bits
 * (restUrl/nonce/i18n). Login state specifically is NOT one of those — it's
 * per-visitor and would get frozen into a full-page cache if localized like
 * the rest, so it's read fresh from the GET /forms/{shortcodeId} response instead.
 */
(function () {
    'use strict';

    var config = window.yayrevSurveyConfig || {};
    var i18n = config.i18n || {};

    function createSurveyInstance(mount) {
        var shortcodeId = mount.getAttribute('data-shortcode-id');

        // Points at mount itself until renderForm() splits off a title header;
        // from then on, every render targets this sub-container so the title
        // stays visible across steps/submit/retry.
        var content = mount;

        // Set from the REST response in init() — per-visitor, so it can't come
        // from the (potentially page-cached) localized config.
        var isLoggedIn = false;

        var state = {
            form: null,
            questions: [],
            displayType: 'form',
            currentQuestionId: null,
            atGuestStep: false,
            path: [], // ordered list of question ids actually shown (step mode)
            renderers: {}, // questionId -> renderer instance (form mode: all live at once)
            answers: {}, // questionId -> value, persisted as questions are left/submitted
            screenshotFiles: {}, // questionId -> File[]
            guestName: '',
            guestEmail: '',
            submitting: false,
        };

        // -------------------------------------------------------------------------
        // Fetch + entry states
        // -------------------------------------------------------------------------

        function init() {
            fetch(config.restUrl + '/forms/' + shortcodeId, {
                headers: { 'X-WP-Nonce': config.nonce },
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) {
                        renderState('error', i18n.loadError);
                        return;
                    }
                    state.form = res.data;
                    state.questions = (res.data.questions || []).slice().sort(function (a, b) { return a.sort_order - b.sort_order; });
                    state.displayType = (res.data.settings && res.data.settings.display_type) || 'form';
                    isLoggedIn = !!res.data.is_logged_in;

                    if (res.data.already_responded) {
                        renderState('success', i18n.alreadyResponded);
                        return;
                    }
                    if (res.data.require_login && !isLoggedIn) {
                        renderState('error', i18n.loginRequired);
                        return;
                    }
                    renderForm();
                })
                .catch(function () { renderState('error', i18n.loadError); });
        }

        function stateIconHtml() {
            return '<div class="yayrev-survey-state__icon">' + CROSS_SVG + '</div>';
        }

        // Success uses the shared success card (success-state.js); the message
        // may be the admin-authored HTML success message.
        function renderState(kind, message) {
            if (kind === 'success') {
                content.innerHTML =
                    '<div class="yayrev-survey-state">' +
                        window.YayRevSuccessState.render({ textHtml: message }) +
                    '</div>';
                return;
            }
            content.innerHTML =
                '<div class="yayrev-survey-state' + (kind === 'error' ? ' yayrev-survey-state--error' : '') + '">' +
                    stateIconHtml() +
                    '<div class="yayrev-survey-state__content">' + message + '</div>' +
                '</div>';
        }

        // -------------------------------------------------------------------------
        // Guest fields — always required, not a yayrev_survey_questions row
        // -------------------------------------------------------------------------

        function guestFieldsHtml() {
            return (
                '<div class="yayrev-survey-guest-fields">' +
                    '<div class="yayrev-survey-field">' +
                        '<label class="yayrev-survey-label">' + esc(i18n.nameLabel) + '<span class="required">*</span></label>' +
                        '<input type="text" class="yayrev-survey-input" id="yayrev-survey-guest-name">' +
                        '<span class="yayrev-survey-error" id="yayrev-survey-guest-name-error" style="display:none;"></span>' +
                    '</div>' +
                    '<div class="yayrev-survey-field">' +
                        '<label class="yayrev-survey-label">' + esc(i18n.emailLabel) + '<span class="required">*</span></label>' +
                        '<input type="email" class="yayrev-survey-input" id="yayrev-survey-guest-email">' +
                        '<span class="yayrev-survey-error" id="yayrev-survey-guest-email-error" style="display:none;"></span>' +
                    '</div>' +
                '</div>'
            );
        }

        function isValidEmail(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        }

        function readGuestFields() {
            state.guestName = (content.querySelector('#yayrev-survey-guest-name') || {}).value || '';
            state.guestEmail = (content.querySelector('#yayrev-survey-guest-email') || {}).value || '';
        }

        function validateGuestFields() {
            readGuestFields();
            var nameErr = content.querySelector('#yayrev-survey-guest-name-error');
            var emailErr = content.querySelector('#yayrev-survey-guest-email-error');
            var ok = true;

            if (!state.guestName.trim()) {
                nameErr.textContent = i18n.nameRequired;
                nameErr.style.display = 'block';
                ok = false;
            } else {
                nameErr.style.display = 'none';
            }

            if (!isValidEmail(state.guestEmail)) {
                emailErr.textContent = i18n.emailInvalid;
                emailErr.style.display = 'block';
                ok = false;
            } else {
                emailErr.style.display = 'none';
            }

            return ok;
        }

        /** guest early-duplicate check. Resolves true if the flow should stop. */
        function checkGuestDuplicate() {
            return fetch(config.restUrl + '/forms/' + shortcodeId + '/check-duplicate?email=' + encodeURIComponent(state.guestEmail), {
                headers: { 'X-WP-Nonce': config.nonce },
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res.success && res.data && res.data.exists) {
                        renderState('success', i18n.alreadyResponded);
                        return true;
                    }
                    return false;
                })
                .catch(function () { return false; });
        }

        // -------------------------------------------------------------------------
        // Render: dispatch to display mode
        // -------------------------------------------------------------------------

        function renderForm() {
            if (!state.questions.length) {
                renderState('error', i18n.loadError);
                return;
            }

            var titleHtml = state.form.title
                ? '<div class="yayrev-survey__header"><h2 class="yayrev-survey-title">' + esc(state.form.title) + '</h2></div>'
                : '';
            mount.innerHTML = titleHtml + '<div class="yayrev-survey-content"></div>';
            content = mount.querySelector('.yayrev-survey-content');

            if (state.displayType === 'step') {
                renderStepMode(true);
            } else {
                renderFormMode();
            }
        }

        // -------------------------------------------------------------------------
        // Step mode
        // -------------------------------------------------------------------------

        function renderStepMode(isFirst) {
            if (!isLoggedIn && isFirst) {
                state.atGuestStep = true;
                content.innerHTML = guestFieldsHtml() +
                    '<div class="yayrev-survey-actions"><span></span><button type="button" class="yayrev-survey-btn" id="yayrev-survey-next">' + esc(i18n.next) + '</button></div>';
                content.querySelector('#yayrev-survey-next').addEventListener('click', function () {
                    if (!validateGuestFields()) return;
                    checkGuestDuplicate().then(function (stopped) {
                        if (stopped) return;
                        state.atGuestStep = false;
                        showStepQuestion(state.questions[0].id);
                    });
                });
                return;
            }

            showStepQuestion(state.questions[0].id);
        }

        function showStepQuestion(questionId) {
            state.currentQuestionId = questionId;
            if (state.path.indexOf(questionId) === -1) {
                state.path.push(questionId);
            }
            var question = state.questions.filter(function (q) { return q.id === questionId; })[0];

            content.innerHTML = progressHtml(questionId) + '<div class="yayrev-survey-question-mount"></div><div class="yayrev-survey-actions"></div>';
            var qMount = content.querySelector('.yayrev-survey-question-mount');
            var renderer = window.YayRevSurveyRender.create(qMount, question, i18n, state.answers[questionId], state.screenshotFiles[questionId]);
            state.renderers[questionId] = renderer;

            var actions = content.querySelector('.yayrev-survey-actions');
            var isStructurallyLast = state.questions[state.questions.length - 1].id === questionId && !question.conditions;
            var backBtn = state.path.length > 1 || !isLoggedIn
                ? '<button type="button" class="yayrev-survey-btn yayrev-survey-btn--secondary" id="yayrev-survey-back">' + esc(i18n.back) + '</button>'
                : '<span></span>';
            actions.innerHTML = backBtn + '<button type="button" class="yayrev-survey-btn" id="yayrev-survey-next">' + esc(isStructurallyLast ? i18n.submit : i18n.next) + '</button>';

            var backEl = actions.querySelector('#yayrev-survey-back');
            if (backEl) backEl.addEventListener('click', goBack);
            actions.querySelector('#yayrev-survey-next').addEventListener('click', function () { advanceFrom(questionId, renderer); });
        }

        function progressHtml(questionId) {
            var fullIndex = state.questions.findIndex ? state.questions.findIndex(function (q) { return q.id === questionId; }) : indexOfById(state.questions, questionId);
            var pathSoFar = state.path.length;
            var estimatedTotal = pathSoFar + (state.questions.length - 1 - fullIndex);
            var pct = Math.min(100, Math.round((pathSoFar / estimatedTotal) * 100));
            var text = (i18n.progress || 'Question %1$d').replace('%1$d', pathSoFar);
            return '<div class="yayrev-survey-progress"><div class="yayrev-survey-progress__bar"><div class="yayrev-survey-progress__fill" style="width:' + pct + '%"></div></div><span class="yayrev-survey-progress__text">' + esc(text) + '</span></div>';
        }

        function indexOfById(list, id) {
            for (var i = 0; i < list.length; i++) {
                if (list[i].id === id) return i;
            }
            return -1;
        }

        function advanceFrom(questionId, renderer) {
            if (renderer.validate().length > 0) return;

            var question = renderer.question;
            state.answers[questionId] = renderer.getValue();
            var files = renderer.getScreenshotFiles();
            if (files.length) state.screenshotFiles[questionId] = files;

            var result = window.YayRevSurveyConditions.resolveNext(question, state.answers[questionId], state.questions);

            if (result.action === 'end_survey') {
                submitSurvey();
                return;
            }

            showStepQuestion(result.targetQuestionId);
        }

        function goBack() {
            if (state.path.length <= 1) {
                if (!isLoggedIn) {
                    state.path = [];
                    renderStepMode(true);
                }
                return;
            }
            state.path.pop();
            var previousId = state.path.pop(); // will be re-pushed by showStepQuestion
            showStepQuestion(previousId);
        }

        // -------------------------------------------------------------------------
        // Form mode — flat list, no conditions
        // -------------------------------------------------------------------------

        function renderFormMode() {
            var html = '';
            if (!isLoggedIn) {
                html += guestFieldsHtml();
            }
            html += '<div class="yayrev-survey-question-list"></div>';
            html += '<div class="yayrev-survey-actions"><span></span><button type="button" class="yayrev-survey-btn" id="yayrev-survey-submit">' + esc(i18n.submit) + '</button></div>';
            html += '<div class="yayrev-survey-submit-error" id="yayrev-survey-submit-error" style="display:none;"></div>';
            content.innerHTML = html;

            var list = content.querySelector('.yayrev-survey-question-list');
            state.questions.forEach(function (question) {
                var qMount = document.createElement('div');
                list.appendChild(qMount);
                state.renderers[question.id] = window.YayRevSurveyRender.create(qMount, question, i18n, state.answers[question.id], state.screenshotFiles[question.id]);
            });

            if (!isLoggedIn) {
                var nameInput = content.querySelector('#yayrev-survey-guest-name');
                var emailInput = content.querySelector('#yayrev-survey-guest-email');
                if (state.guestName) nameInput.value = state.guestName;
                if (state.guestEmail) emailInput.value = state.guestEmail;
                emailInput.addEventListener('blur', function () {
                    readGuestFields();
                    if (isValidEmail(state.guestEmail)) checkGuestDuplicate();
                });
            }

            content.querySelector('#yayrev-survey-submit').addEventListener('click', function () {
                if (!isLoggedIn && !validateGuestFields()) return;

                // Walk in on-screen (sort_order) order, not Object.keys(state.renderers) —
                // numeric-id object keys iterate in ascending id order in JS, which won't
                // generally match the visual top-to-bottom order the user sees.
                var firstInvalidId = null;
                state.questions.forEach(function (question) {
                    var renderer = state.renderers[question.id];
                    if (renderer && renderer.validate().length > 0 && firstInvalidId === null) {
                        firstInvalidId = question.id;
                    }
                });
                if (firstInvalidId !== null) {
                    focusQuestionField(firstInvalidId);
                    return;
                }

                Object.keys(state.renderers).forEach(function (qid) {
                    state.answers[qid] = state.renderers[qid].getValue();
                    var files = state.renderers[qid].getScreenshotFiles();
                    if (files.length) state.screenshotFiles[qid] = files;
                });

                submitSurvey();
            });
        }

        /** All questions render at once in form mode, so unlike step mode nothing keeps
         *  the user looking at whichever one is still unanswered — scroll/focus it into
         *  view when Submit is blocked. */
        function focusQuestionField(questionId) {
            var field = content.querySelector('.yayrev-survey-field[data-question-id="' + questionId + '"]');
            if (!field) return;
            if (field.scrollIntoView) field.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var focusable = field.querySelector('input, textarea, button');
            if (focusable) focusable.focus();
        }

        // -------------------------------------------------------------------------
        // Submit + retry-on-failure
        // -------------------------------------------------------------------------

        function buildFormData() {
            var fd = new FormData();
            fd.append('shortcode_id', shortcodeId);
            if (!isLoggedIn) {
                fd.append('customer_name', state.guestName);
                fd.append('customer_email', state.guestEmail);
            }
            fd.append(config.hpFieldName || 'yayrev_hp', '');

            // Only submit questions actually visible to the customer in the FINAL
            // state of the survey — required or not, answered or left blank.
            var visibleQuestionIds = state.displayType === 'step'
                ? state.path
                : state.questions.map(function (q) { return q.id; });

            var answersPayload = visibleQuestionIds
                .filter(function (qid) { return state.answers[qid] !== undefined; })
                .map(function (qid) { return { question_id: Number(qid), value: state.answers[qid] }; });
            fd.append('answers', JSON.stringify(answersPayload));

            visibleQuestionIds.forEach(function (qid) {
                (state.screenshotFiles[qid] || []).forEach(function (file) {
                    fd.append('screenshot_' + qid + '[]', file);
                });
            });

            return fd;
        }

        function submitSurvey() {
            if (state.submitting) return;
            state.submitting = true;

            content.innerHTML =
                '<div class="yayrev-survey-state">' +
                    '<div class="yayrev-survey-state__content">' + esc(i18n.submitting) + '</div>' +
                '</div>';

            var request = {
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                body: buildFormData(),
            };

            // Screenshots attached: show upload progress under "Submitting…"
            (window.YayRevUploadProgress
                ? window.YayRevUploadProgress.post(config.restUrl + '/responses', request, content.querySelector('.yayrev-survey-state'))
                : fetch(config.restUrl + '/responses', request))
                .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (result) {
                    state.submitting = false;
                    if (result.ok && result.data.success) {
                        renderState('success', state.form.success_message || i18n.defaultSuccessMessage);
                    } else {
                        // TEMP DEBUG — remove once submit failures are confirmed fixed in production.
                        console.error('[YayRev Survey] Submit rejected by server:', result.data);
                        showSubmitError(result.data.message || i18n.submitError);
                    }
                })
                .catch(function (err) {
                    state.submitting = false;
                    // TEMP DEBUG — remove once submit failures are confirmed fixed in production.
                    console.error('[YayRev Survey] Submit request failed:', err);
                    showSubmitError(i18n.submitError);
                });
        }

        /** Preserves all in-progress state — only the retry UI is shown, nothing is discarded. */
        function showSubmitError(message) {
            content.innerHTML =
                '<div class="yayrev-survey-state yayrev-survey-state--error">' +
                    stateIconHtml() +
                    '<div class="yayrev-survey-state__content">' + esc(message) + '</div>' +
                    '<div class="yayrev-survey-actions">' +
                        '<button type="button" class="yayrev-survey-btn yayrev-survey-btn--secondary" id="yayrev-survey-back-review">' + esc(i18n.back) + '</button>' +
                        '<button type="button" class="yayrev-survey-btn yayrev-survey-btn--retry" id="yayrev-survey-retry">' + esc(i18n.retry) + '</button>' +
                    '</div>' +
                '</div>';
            content.querySelector('#yayrev-survey-back-review').addEventListener('click', reviewAnswers);
            content.querySelector('#yayrev-survey-retry').addEventListener('click', submitSurvey);
        }

        /** Returns from the submit-error screen to the last step/form so the customer can check their answers, restoring previously entered values/files. */
        function reviewAnswers() {
            if (state.displayType === 'step') {
                showStepQuestion(state.currentQuestionId);
            } else {
                renderFormMode();
            }
        }

        init();
    }

    var CROSS_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function bootAll() {
        document.querySelectorAll('.yayrev-survey[data-shortcode-id]').forEach(function (mount) {
            createSurveyInstance(mount);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootAll);
    } else {
        bootAll();
    }
})();
