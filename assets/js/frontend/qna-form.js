(function () {
    'use strict';

    var config = window.yayrevQnaConfig || {};
    var i18n   = config.i18n || {};

    var SUCCESS_ICON =
        '<svg width="40" height="40" viewBox="0 0 40 40" fill="none" aria-hidden="true">' +
            '<path d="M6 16 20 6l14 10v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V16Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>' +
            '<path d="M11 19V10h18v9" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>' +
            '<path d="M15 14h10M15 17h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>' +
            '<path d="m6 16 14 10 14-10" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>' +
            '<circle cx="31" cy="30" r="6" fill="#fff" stroke="currentColor" stroke-width="1.5"/>' +
            '<path d="m28.5 30 1.8 1.8 3.4-3.6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>' +
        '</svg>';

    function wrapper() {
        return document.getElementById('yayrev-qna-form-wrapper');
    }

    // Hides the card's title while the thank-you state shows.
    function setDone(done) {
        var card = document.getElementById('yayrev-qna-ask');
        if (card) card.classList.toggle('is-done', done);
    }

    // -------------------------------------------------------------------------
    // Rendering
    // -------------------------------------------------------------------------

    function field(id, label, control, errorKey) {
        return '<div class="yayrev-qna-field">' +
            '<label class="yayrev-qna-label" for="' + id + '">' + esc(label) + ' <span class="required" aria-hidden="true">*</span></label>' +
            control +
            '<span class="yayrev-qna-error" id="yayrev-qna-error-' + errorKey + '"></span>' +
        '</div>';
    }

    function renderForm() {
        var el = wrapper();
        if (!el) return;
        setDone(false);

        // Guests may not ask: point them to the login page instead of a form.
        if (config.isGuest && !config.isGuestAllowed) {
            el.innerHTML =
                '<p class="yayrev-qna-hint">' + esc(i18n.login_required || 'Log in to ask a question.') + '</p>' +
                '<a class="yayrev-qna-submit" href="' + esc(config.loginUrl) + '">' + esc(i18n.btn_login || 'Log in') + '</a>';
            return;
        }

        var guestFields = config.isGuest
            ? field('yayrev-qna-author-name', i18n.label_name || 'Name',
                  '<input class="yayrev-qna-input" type="text" id="yayrev-qna-author-name" name="author_name" autocomplete="name" placeholder="' + esc(i18n.placeholder_name || 'Your name') + '" required>',
                  'name') +
              field('yayrev-qna-author-email', i18n.label_email || 'Email',
                  '<input class="yayrev-qna-input" type="email" id="yayrev-qna-author-email" name="author_email" autocomplete="email" placeholder="' + esc(i18n.placeholder_email || 'you@example.com') + '" required>',
                  'email') +
              '<p class="yayrev-qna-hint">' + esc(i18n.email_hint || 'Reply by email. Your email stays private.') + '</p>'
            : '';

        el.innerHTML =
            '<form id="yayrev-qna-form" novalidate>' +
                field('yayrev-qna-question-text', i18n.label_question || 'Your question',
                    '<textarea class="yayrev-qna-textarea" id="yayrev-qna-question-text" name="question_text" rows="4" maxlength="1000" placeholder="' + esc(i18n.placeholder_question || 'Type your question') + '" required></textarea>',
                    'question') +
                guestFields +
                (config.emailCustomerWhenAnswered
                    ? '<div class="yayrev-qna-field yayrev-qna-field--checkbox">' +
                          '<label class="yayrev-qna-checkbox-label">' +
                              '<input type="checkbox" id="yayrev-qna-notify-me" name="notify_me" checked>' +
                              esc(i18n.label_notify || 'Notify me by email when my question is answered') +
                          '</label>' +
                      '</div>'
                    : '') +
                /* honeypot — visually hidden */
                '<div class="yayrev-qna-hp-field" aria-hidden="true">' +
                    '<input type="text" name="' + esc(config.hpFieldName || 'yayrev_hp') + '" tabindex="-1" autocomplete="off">' +
                '</div>' +
                '<span class="yayrev-qna-error" id="yayrev-qna-error-general"></span>' +
                '<button type="submit" class="yayrev-qna-submit" id="yayrev-qna-submit">' +
                    esc(i18n.btn_submit || 'Submit question') +
                '</button>' +
            '</form>';

        document.getElementById('yayrev-qna-form').addEventListener('submit', handleSubmit);
    }

    function showSuccessState() {
        var el = wrapper();
        if (!el) return;
        setDone(true);
        el.innerHTML =
            '<div class="yayrev-qna-success">' +
                '<span class="yayrev-qna-success__icon">' + SUCCESS_ICON + '</span>' +
                '<h4 class="yayrev-qna-success__title">' + esc(i18n.success_title) + '</h4>' +
                '<p class="yayrev-qna-success__text">' + esc(i18n.success_message) + '</p>' +
                '<button type="button" class="yayrev-qna-again" id="yayrev-qna-again-btn">' +
                    esc(i18n.btn_ask_again || 'Submit another question') +
                '</button>' +
            '</div>';
        document.getElementById('yayrev-qna-again-btn').addEventListener('click', function () {
            renderForm();
            var textarea = document.getElementById('yayrev-qna-question-text');
            if (textarea) textarea.focus();
        });
    }

    // -------------------------------------------------------------------------
    // Validation
    // -------------------------------------------------------------------------

    function getFormData() {
        return {
            question_text: (document.getElementById('yayrev-qna-question-text') || {}).value || '',
            author_name:   (document.getElementById('yayrev-qna-author-name')   || {}).value || '',
            author_email:  (document.getElementById('yayrev-qna-author-email')  || {}).value || '',
            notify_me:     !!(document.getElementById('yayrev-qna-notify-me')   || {}).checked,
            hp_value:      (document.querySelector('[name="' + (config.hpFieldName || 'yayrev_hp') + '"]') || {}).value || '',
        };
    }

    function validateForm(formData) {
        var errors = {};
        if (!formData.question_text.trim()) {
            errors.question_text = i18n.question_required;
        } else if (formData.question_text.length > 1000) {
            errors.question_text = i18n.question_too_long;
        }
        if (config.isGuest) {
            if (!formData.author_name.trim()) {
                errors.author_name = i18n.name_required;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.author_email)) {
                errors.author_email = i18n.email_invalid;
            }
        }
        return errors;
    }

    // -------------------------------------------------------------------------
    // Error display
    // -------------------------------------------------------------------------

    function clearErrors() {
        ['question', 'name', 'email', 'general'].forEach(function (key) {
            var el = document.getElementById('yayrev-qna-error-' + key);
            if (el) { el.textContent = ''; el.style.display = 'none'; }
        });
    }

    function showErrors(errors) {
        clearErrors();
        var map = { question_text: 'question', author_name: 'name', author_email: 'email', general: 'general' };
        Object.keys(errors).forEach(function (key) {
            var el = document.getElementById('yayrev-qna-error-' + (map[key] || key));
            if (el) { el.textContent = errors[key]; el.style.display = 'block'; }
        });
    }

    // -------------------------------------------------------------------------
    // Submit
    // -------------------------------------------------------------------------

    function handleSubmit(e) {
        e.preventDefault();
        var formData = getFormData();
        var errors   = validateForm(formData);
        if (Object.keys(errors).length > 0) {
            showErrors(errors);
            return;
        }
        clearErrors();
        submitQuestion(formData);
    }

    function setSubmitting(state) {
        var btn = document.getElementById('yayrev-qna-submit');
        if (!btn) return;
        btn.disabled = state;
        btn.textContent = state
            ? (i18n.btn_submitting || 'Submitting…')
            : (i18n.btn_submit     || 'Submit question');
    }

    function submitQuestion(formData) {
        setSubmitting(true);

        var body = {
            product_id:    config.productId,
            question_text: formData.question_text,
            notify_me:     formData.notify_me,
        };
        body[config.hpFieldName || 'yayrev_hp'] = formData.hp_value;
        if (config.isGuest) {
            body.author_name  = formData.author_name;
            body.author_email = formData.author_email;
        }

        fetch(config.restUrl + '/qna/questions', {
            method:  'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce':   config.nonce,
            },
            body: JSON.stringify(body),
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    showSuccessState();
                } else {
                    showErrors({ general: data.message || i18n.generic_error });
                }
            })
            .catch(function () {
                showErrors({ general: i18n.generic_error });
            })
            .finally(function () {
                setSubmitting(false);
            });
    }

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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderForm);
    } else {
        renderForm();
    }
})();
