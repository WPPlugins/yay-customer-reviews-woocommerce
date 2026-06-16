(function () {
    'use strict';

    var config = window.yayrevQnaConfig || {};
    var formRendered = false;

    // -------------------------------------------------------------------------
    // Modal
    // -------------------------------------------------------------------------

    function openModal() {
        var modal = document.getElementById('yayrev-qna-modal');
        if (!modal) return;
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        trapFocus(modal);
    }

    function closeModal() {
        var modal = document.getElementById('yayrev-qna-modal');
        if (!modal) return;
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        formRendered = false;
    }

    function trapFocus(modal) {
        var focusable = modal.querySelectorAll(
            'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
        );
        if (!focusable.length) return;
        var first = focusable[0];
        var last  = focusable[focusable.length - 1];
        first.focus();
        modal.addEventListener('keydown', function handler(e) {
            if (e.key !== 'Tab') return;
            if (e.shiftKey) {
                if (document.activeElement === first) { e.preventDefault(); last.focus(); }
            } else {
                if (document.activeElement === last)  { e.preventDefault(); first.focus(); }
            }
            if (modal.getAttribute('aria-hidden') === 'true') {
                modal.removeEventListener('keydown', handler);
            }
        });
    }

    // -------------------------------------------------------------------------
    // Form rendering
    // -------------------------------------------------------------------------

    function renderForm() {
        if (formRendered) return;
        formRendered = true;

        var guestFields = config.isGuest
            ? '<div class="yayrev-qna-field">' +
                  '<label class="yayrev-qna-label" for="yayrev-qna-author-name">' + esc(config.i18n.label_name || 'Your name') + ' <span class="required" aria-hidden="true">*</span></label>' +
                  '<input class="yayrev-qna-input" type="text" id="yayrev-qna-author-name" name="author_name" autocomplete="name" required>' +
                  '<span class="yayrev-qna-error" id="yayrev-qna-error-name"></span>' +
              '</div>' +
              '<div class="yayrev-qna-field">' +
                  '<label class="yayrev-qna-label" for="yayrev-qna-author-email">' + esc(config.i18n.label_email || 'Your email') + ' <span class="required" aria-hidden="true">*</span></label>' +
                  '<input class="yayrev-qna-input" type="email" id="yayrev-qna-author-email" name="author_email" autocomplete="email" required>' +
                  '<span class="yayrev-qna-error" id="yayrev-qna-error-email"></span>' +
              '</div>'
            : '';

        var html =
            '<form id="yayrev-qna-form" novalidate>' +
                '<div class="yayrev-qna-field">' +
                    '<label class="yayrev-qna-label" for="yayrev-qna-question-text">' + esc(config.i18n.label_question || 'Your question') + ' <span class="required" aria-hidden="true">*</span></label>' +
                    '<textarea class="yayrev-qna-textarea" id="yayrev-qna-question-text" name="question_text" rows="4" maxlength="1000" required></textarea>' +
                    '<span class="yayrev-qna-error" id="yayrev-qna-error-question"></span>' +
                '</div>' +
                guestFields +
                (config.emailCustomerWhenAnswered
                    ? '<div class="yayrev-qna-field yayrev-qna-field--checkbox">' +
                          '<label class="yayrev-qna-checkbox-label">' +
                              '<input type="checkbox" id="yayrev-qna-notify-me" name="notify_me" checked>' +
                              esc(config.i18n.label_notify || 'Notify me by email when my question is answered') +
                          '</label>' +
                      '</div>'
                    : '') +
                /* honeypot — visually hidden */
                '<div class="yayrev-qna-hp-field" aria-hidden="true">' +
                    '<input type="text" name="' + esc(config.hpFieldName || 'yayrev_hp') + '" tabindex="-1" autocomplete="off">' +
                '</div>' +
                '<div class="yayrev-qna-field">' +
                    '<span class="yayrev-qna-error" id="yayrev-qna-error-general"></span>' +
                '</div>' +
                '<div class="yayrev-qna-actions">' +
                    '<button type="submit" class="yayrev-btn yayrev-btn-primary" id="yayrev-qna-submit">' +
                        esc(config.i18n.btn_submit || 'Submit Question') +
                    '</button>' +
                '</div>' +
            '</form>';

        var wrapper = document.getElementById('yayrev-qna-form-wrapper');
        if (wrapper) {
            wrapper.innerHTML = html;
            document.getElementById('yayrev-qna-form').addEventListener('submit', handleSubmit);
        }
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
            errors.question_text = config.i18n.question_required;
        } else if (formData.question_text.length > 1000) {
            errors.question_text = config.i18n.question_too_long;
        }
        if (config.isGuest) {
            if (!formData.author_name.trim()) {
                errors.author_name = config.i18n.name_required;
            }
            if (!isValidEmail(formData.author_email)) {
                errors.author_email = config.i18n.email_invalid;
            }
        }
        return errors;
    }

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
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
            var elId = 'yayrev-qna-error-' + (map[key] || key);
            var el = document.getElementById(elId);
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
            ? (config.i18n.btn_submitting || 'Submitting…')
            : (config.i18n.btn_submit     || 'Submit Question');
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
                    showErrors({ general: data.message || config.i18n.generic_error });
                }
            })
            .catch(function () {
                showErrors({ general: config.i18n.generic_error });
            })
            .finally(function () {
                setSubmitting(false);
            });
    }

    // -------------------------------------------------------------------------
    // Success state
    // -------------------------------------------------------------------------

    function showSuccessState() {
        var wrapper = document.getElementById('yayrev-qna-form-wrapper');
        if (!wrapper) return;
        wrapper.innerHTML =
            '<div class="yayrev-qna-success">' +
                '<span class="yayrev-qna-success__icon" aria-hidden="true">&#10003;</span>' +
                '<h4>' + esc(config.i18n.success_title) + '</h4>' +
                '<p>' + esc(config.i18n.success_message) + '</p>' +
                '<button type="button" class="yayrev-btn" id="yayrev-qna-back-btn">' +
                    esc(config.i18n.back_to_product) +
                '</button>' +
            '</div>';
        var backBtn = document.getElementById('yayrev-qna-back-btn');
        if (backBtn) backBtn.addEventListener('click', closeModal);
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

    // -------------------------------------------------------------------------
    // Init
    // -------------------------------------------------------------------------

    function init() {
        var askBtn = document.getElementById('yayrev-ask-question-btn');
        if (askBtn) {
            askBtn.addEventListener('click', function () {
                if (!config.isGuestAllowed && config.isGuest) {
                    window.location.href = config.loginUrl;
                    return;
                }
                renderForm();
                openModal();
            });
        }

        var closeBtn = document.getElementById('yayrev-qna-modal-close');
        if (closeBtn) closeBtn.addEventListener('click', closeModal);

        var overlay = document.getElementById('yayrev-qna-modal-overlay');
        if (overlay) overlay.addEventListener('click', closeModal);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
