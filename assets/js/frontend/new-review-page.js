/**
 * YayReviews - New Review Page Controller
 *
 * Wires the product picker (review-product-picker.js) to the same native
 * WooCommerce review form used on the product page. On selection, fetches
 * server-rendered form HTML for that product - eligibility (rating type,
 * already-reviewed, verified-buyer, reviews-disabled) is resolved server-side
 * by NewReviewPageHooks::render_review_form_html(), not duplicated here.
 *
 * @package YayReviews
 */
(function () {
    'use strict';

    var config = window.yayrevNewReviewConfig || {};
    var i18n = config.i18n || {};

    function getFormContainer() {
        return document.getElementById('yayrev-new-review-form');
    }

    function getNoticeSlot() {
        return document.getElementById('yayrev-new-review-notice');
    }

    /**
     * Persistent notice slot (success/error)
     */
    function showNotice(type, message) {
        var notice = getNoticeSlot();
        if (!notice || !message) return;

        notice.className = 'yayrev-new-review-page__notice yayrev-new-review-page__notice--' + type;
        notice.textContent = message;
        notice.hidden = false;

        if (!notice.hasAttribute('tabindex')) {
            notice.setAttribute('tabindex', '-1');
        }
        notice.focus({ preventScroll: true });
        notice.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function clearNotice() {
        var notice = getNoticeSlot();
        if (!notice) return;
        notice.hidden = true;
        notice.textContent = '';
        notice.className = 'yayrev-new-review-page__notice';
    }

    /**
     * innerHTML assignment does not execute embedded <script> tags (the rating
     * selector's inline injector script, the media-upload enctype script) -
     * recreate each one so the browser actually runs it, same as a normal page
     * load would.
     */
    function executeScripts(container) {
        var scripts = container.querySelectorAll('script');
        scripts.forEach(function (oldScript) {
            var newScript = document.createElement('script');
            for (var i = 0; i < oldScript.attributes.length; i++) {
                var attr = oldScript.attributes[i];
                newScript.setAttribute(attr.name, attr.value);
            }
            newScript.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    }

    function showSkeleton(container) {
        container.hidden = false;
        container.innerHTML = '';

        var skeleton = document.createElement('div');
        skeleton.className = 'yayrev-new-review-page__skeleton';
        skeleton.setAttribute('role', 'status');
        skeleton.setAttribute('aria-live', 'polite');
        skeleton.textContent = i18n.loadingForm || 'Loading review form...';
        container.appendChild(skeleton);
    }

    function showFormError(container, message, canRetry, productId) {
        container.hidden = false;
        container.innerHTML = '';

        var box = document.createElement('div');
        box.className = 'yayrev-new-review-page__error';
        box.setAttribute('role', 'alert');

        var text = document.createElement('p');
        text.textContent = message;
        box.appendChild(text);

        var actions = document.createElement('div');
        actions.className = 'yayrev-new-review-page__error-actions';

        if (canRetry) {
            var retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.className = 'yayrev-new-review-page__btn';
            retryBtn.textContent = i18n.retry || 'Retry';
            retryBtn.addEventListener('click', function () {
                loadForm(productId);
            });
            actions.appendChild(retryBtn);
        }

        var chooseAnotherBtn = document.createElement('button');
        chooseAnotherBtn.type = 'button';
        chooseAnotherBtn.className = 'button-link yayrev-new-review-page__choose-another';
        chooseAnotherBtn.textContent = i18n.chooseAnother || 'Choose another product';
        chooseAnotherBtn.addEventListener('click', function () {
            document.dispatchEvent(new CustomEvent('yayrev:product-cleared'));
        });
        actions.appendChild(chooseAnotherBtn);

        box.appendChild(actions);
        container.appendChild(box);
    }

    function focusForm(container) {
        var focusTarget = container.querySelector('#reply-title, h2, h3, [tabindex]');
        if (!focusTarget) {
            focusTarget = container;
            focusTarget.setAttribute('tabindex', '-1');
        } else if (!focusTarget.hasAttribute('tabindex')) {
            focusTarget.setAttribute('tabindex', '-1');
        }
        focusTarget.focus();
        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function initSwappedForm(container) {
        executeScripts(container);

        if (typeof window.yayrevInitReviewForm === 'function') {
            window.yayrevInitReviewForm();
        }

        if (window.YayRevMediaUpload && typeof window.YayRevMediaUpload.reinit === 'function') {
            window.YayRevMediaUpload.reinit(container);
        }
    }

    function loadForm(productId, skipFocus) {
        var container = getFormContainer();
        if (!container || !config.renderUrl) {
            return;
        }

        showSkeleton(container);

        // Same separator handling as review-product-picker.js: rest_url() may already contain a '?'.
        var url = config.renderUrl + (config.renderUrl.indexOf('?') === -1 ? '?' : '&') + 'product_id=' + encodeURIComponent(productId);

        fetch(url, {
            headers: { 'X-WP-Nonce': config.restNonce || '' },
            credentials: 'same-origin',
        })
            .then(function (response) {
                return response.json().then(function (payload) {
                    return { ok: response.ok, payload: payload };
                });
            })
            .then(function (result) {
                if (!result.ok || !result.payload || !result.payload.success) {
                    var code = result.payload && result.payload.code;
                    var message = i18n.formError || "Couldn't load the review form for this product.";
                    if (code === 'rate_limited') {
                        message = i18n.rateLimited || message;
                    }
                    // An unavailable/deleted product can't be retried as-is; only offer
                    // "choose another product" for that case.
                    showFormError(container, message, code !== 'invalid_product', productId);
                    return;
                }

                container.innerHTML = result.payload.data.html;
                container.hidden = false;

                initSwappedForm(container);
                if (!skipFocus) {
                    focusForm(container);
                }
            })
            .catch(function () {
                showFormError(container, i18n.formError || "Couldn't load the review form for this product.", true, productId);
            });
    }

    function clearForm() {
        var container = getFormContainer();
        if (!container) {
            return;
        }
        container.innerHTML = '';
        container.hidden = true;
    }

    document.addEventListener('yayrev:product-selected', function (e) {
        clearNotice();
        if (e.detail && e.detail.productId) {
            loadForm(e.detail.productId);
        }
    });

    document.addEventListener('yayrev:product-cleared', function () {
        clearNotice();
        clearForm();
    });

    /**
     * Dispatched by review-form.js's AJAX submit branch (only active on this page).
     * Success: notice + re-fetch a fresh empty form via loadForm() - resets every
     * field (including the rating widget/media previews a plain reset() wouldn't
     * sync) while leaving the picker's selected-product state alone.
     * Error: notice only - review-form.js already applied field-level errors and
     * left every typed value in place.
     */
    document.addEventListener('yayrev:review-submitted', function (e) {
        var detail = e.detail || {};

        if (detail.success) {
            showNotice('success', detail.message);
            if (detail.productId) {
                loadForm(detail.productId, true);
            }
            return;
        }

        showNotice('error', detail.message);
    });
})();
