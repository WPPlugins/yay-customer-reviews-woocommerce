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
     * Persistent notice slot (success/error). quiet: announce politely, without taking focus or scrolling.
     */
    function showNotice(type, message, quiet) {
        var notice = getNoticeSlot();
        if (!notice || !message) return;

        notice.className = 'yayrev-new-review-page__notice yayrev-new-review-page__notice--' + type;
        notice.setAttribute('role', quiet && type !== 'error' ? 'status' : 'alert');
        notice.textContent = message;
        notice.hidden = false;

        if (quiet) return;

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
     * Replace the form with the shared success card (success-state.js). "Write
     * another review" re-fetches the form via loadForm(), so the server decides
     * again whether a fresh form or an already-reviewed gate comes back.
     */
    function showSuccess(container, detail) {
        var productId = detail.productId;
        var isPending = detail.status === 'pending';
        container.innerHTML = window.YayRevSuccessState.render({
            title: i18n.successTitle || detail.message,
            titleTag: 'h2',
            text: isPending ? i18n.pendingText : i18n.successText,
            action: productId
                ? { id: 'yayrev-new-review-again', label: i18n.writeAnother || 'Write another review' }
                : null,
        });
        container.hidden = false;

        var againBtn = document.getElementById('yayrev-new-review-again');
        if (againBtn) {
            againBtn.addEventListener('click', function () {
                loadForm(productId);
            });
        }

        var title = container.querySelector('.yayrev-success-state__title');
        if (title) {
            title.focus({ preventScroll: true });
        }
        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /**
     * Dispatched by review-form.js's AJAX submit branch (only active on this page).
     * Success: the form is replaced by the success card (showSuccess()), leaving
     * the picker's selected-product state alone.
     * Error: notice only - review-form.js already applied field-level errors and
     * left every typed value in place.
     */
    document.addEventListener('yayrev:review-submitted', function (e) {
        var detail = e.detail || {};

        if (detail.success) {
            clearNotice();
            var container = getFormContainer();
            if (container) {
                showSuccess(container, detail);
            }
            return;
        }

        showNotice('error', detail.message);
    });

    /**
     * Email star links (RatingLinkService). The page load never saves: email
     * security scanners fetch every link, and some run scripts. The rating is
     * saved once the page has been visible for a moment and a person touches,
     * moves the pointer, turns the wheel or presses a key (a scroll can come
     * from a script, so it doesn't count).
     */
    var ratingLink = config.ratingLink;
    var INTERACTION_EVENTS = ['pointermove', 'pointerdown', 'touchstart', 'wheel', 'keydown'];
    var VISIBLE_DELAY_MS = 1000;

    function setSubmitLabel(label) {
        var submit = document.querySelector('#yayrev-new-review-form #commentform [type="submit"]');
        if (submit && label) {
            if (submit.tagName === 'INPUT') {
                submit.value = label;
            } else {
                submit.textContent = label;
            }
        }
    }

    function selectLevel(level) {
        var input = document.querySelector('#yayrev-new-review-form .comment-form-rating .yayrev-rating-input');
        if (!input || !level) return;
        var option = input.querySelector('.yayrev-rating-input__option[data-value="' + level + '"], .yayrev-rating-input__dropdown-item[data-value="' + level + '"]');
        if (option) option.click();
    }

    function prefillReview(review) {
        var form = document.querySelector('#yayrev-new-review-form #commentform');
        if (!form) return;
        var comment = form.querySelector('textarea[name="comment"]');
        var title = form.querySelector('input[name="yayrev_title"]');
        if (comment && review.content) comment.value = review.content;
        if (title && review.title) title.value = review.title;
        selectLevel(review.level);
    }

    function linkBody() {
        var body = new FormData();
        Object.keys(ratingLink.args).forEach(function (key) {
            body.append(key, ratingLink.args[key]);
        });
        return body;
    }

    var savePromise = null;

    function saveRating() {
        if (savePromise) return savePromise;

        savePromise = fetch(ratingLink.saveUrl, {
            method: 'POST',
            headers: { 'X-WP-Nonce': config.restNonce || '' },
            credentials: 'same-origin',
            body: linkBody(),
        })
            .then(function (response) {
                return response.json().then(function (payload) {
                    if (!response.ok || !payload || !payload.success) {
                        throw payload;
                    }
                    return payload;
                });
            })
            .then(function (payload) {
                ratingLink.saved = true;
                var stars = (payload.data && payload.data.rating) || ratingLink.rating;
                showNotice('success', (i18n.ratingSaved || '').replace('%d', stars) + ' ' + (i18n.ratingAddMore || ''), true);
                setSubmitLabel(i18n.updateReview);
                return payload;
            })
            .catch(function (error) {
                savePromise = null;
                showNotice('error', i18n.ratingFailed, true);
                throw error;
            });

        return savePromise;
    }

    function saveOnFirstInteraction() {
        var armed = false;

        function onInteraction(e) {
            if (!armed || !e.isTrusted) return;
            INTERACTION_EVENTS.forEach(function (name) {
                window.removeEventListener(name, onInteraction, true);
            });
            saveRating().catch(function () {});
        }

        function arm() {
            setTimeout(function () {
                armed = true;
            }, VISIBLE_DELAY_MS);
        }

        INTERACTION_EVENTS.forEach(function (name) {
            window.addEventListener(name, onInteraction, { capture: true, passive: true });
        });

        if (document.visibilityState === 'visible') {
            arm();
        } else {
            document.addEventListener('visibilitychange', function onVisible() {
                if (document.visibilityState === 'visible') {
                    document.removeEventListener('visibilitychange', onVisible);
                    arm();
                }
            });
        }
    }

    function initRatingLink() {
        if (config.ratingLinkExpired) {
            showNotice('info', i18n.linkExpired, true);
        }
        if (!ratingLink) return;

        ratingLink.ensureSaved = function () {
            return ratingLink.saved ? Promise.resolve() : saveRating();
        };

        var review = ratingLink.review;
        if (review && review.hasText) {
            // A written review is updated through the form; an email star never changes it.
            ratingLink.saved = true;
            prefillReview(review);
            setSubmitLabel(i18n.updateReview);
            showNotice('info', i18n.alreadyReviewed, true);
            return;
        }

        if (ratingLink.addsNew) {
            // Submitting the form adds the review; saving the star alone would add one on every visit.
            ratingLink.saved = true;
            selectLevel(ratingLink.level);
            return;
        }

        if (!ratingLink.rating) {
            ratingLink.saved = true;
            if (review) {
                selectLevel(review.level);
                setSubmitLabel(i18n.updateReview);
            }
            return;
        }

        selectLevel(ratingLink.level);
        showNotice('info', i18n.ratingSaving, true);
        saveOnFirstInteraction();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRatingLink);
    } else {
        initRatingLink();
    }
})();
