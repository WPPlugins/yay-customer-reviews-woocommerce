/**
 * YayReviews - Review Form Validation
 */
(function($) {
    'use strict';

    // Ensure config exists
    if (typeof yayrevConfig === 'undefined') {
        console.warn('YayReviews: Config not found');
        return;
    }

    const config = yayrevConfig.validation || {};
    const messages = config.messages || {};

    /**
     * YayRev Review Form Handler
     */
    const YayRevForm = {
        $form: null,
        $titleInput: null,
        $contentTextarea: null,
        $gdprCheckbox: null,
        $submitBtn: null,

        /**
         * Initialize
         */
        init: function() {
            this.$form = $('#commentform');
            if (!this.$form.length) return;

            this.$titleInput = $('#yayrev_title');
            this.$contentTextarea = this.$form.find('textarea[name="comment"]');
            this.$gdprCheckbox = $('#yayrev_gdpr_consent');
            this.$submitBtn = this.$form.find('input[type="submit"], button[type="submit"]');
            this.$purchaseSelect = this.$form.find('.yayrev-purchase-variation-select');
            this.$variationDetails = this.$form.find('.yayrev-variation-details');

            // Remove required attribute from textarea if content is optional/disabled
            if (config.content && (config.content.enabled === false || config.content.required === false)) {
                this.$contentTextarea.removeAttr('required').removeAttr('aria-required');
            }

            this.bindEvents();
            this.initCharCounters();
            this.initPurchaseSelectionFromUrl();
            this.updateVariationDetails();
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            const self = this;

            // Title input events
            if (this.$titleInput.length && config.title && config.title.enabled) {
                this.$titleInput.on('input', function() {
                    self.validateTitle();
                    self.updateTitleCharCount();
                });

                this.$titleInput.on('blur', function() {
                    self.validateTitle(true);
                });
            }

            // Content textarea events
            if (this.$contentTextarea.length) {
                this.$contentTextarea.on('input', function() {
                    self.validateContent();
                    self.updateContentCharCount();
                });

                this.$contentTextarea.on('blur', function() {
                    self.validateContent(true);
                });
            }

            // GDPR checkbox events
            if (this.$gdprCheckbox.length && config.gdpr && config.gdpr.enabled) {
                this.$gdprCheckbox.on('change', function() {
                    self.validateGdpr();
                });
            }

            // Purchased variation dropdown events
            if (this.$purchaseSelect.length) {
                this.$purchaseSelect.on('change', function() {
                    self.updateVariationDetails();
                    self.validatePurchaseSelection(true);
                });
            }

            // Form submit
            this.$form.on('submit', function(e) {
                if (!self.validateAll()) {
                    e.preventDefault();
                    self.scrollToFirstError();
                    return false;
                }

                // yayrevNewReviewConfig is only localized by NewReviewPageHooks (the
                // /reviews/new page); a real product page never has it, so that
                // page's classic full-page POST behavior is completely unchanged.
                if (window.yayrevNewReviewConfig) {
                    e.preventDefault();
                    self.submitAjax();
                    return false;
                }

                self.showLoading();
            });
        },

        /**
         * Initialize character counters
         */
        initCharCounters: function() {
            // Title char count
            if (this.$titleInput.length && config.title && config.title.maxLength > 0) {
                this.updateTitleCharCount();
            }

            // Content char count
            if (this.$contentTextarea.length) {
                const minLength = config.content ? config.content.minLength : 0;
                const maxLength = config.content ? config.content.maxLength : 0;

                if (minLength > 0 || maxLength > 0) {
                    // Add char count element
                    if (!this.$form.find('.yayrev-content-char-count').length) {
                        this.$contentTextarea.after('<span class="yayrev-content-char-count"></span>');
                    }
                    this.updateContentCharCount();
                }
            }
        },

        /**
         * Validate title field
         */
        validateTitle: function(showError) {
            if (!config.title || !config.title.enabled) return true;

            const value = this.$titleInput.val().trim();
            const $field = this.$titleInput.closest('.yayrev-review-title-field');
            const $error = $field.find('.yayrev-error-message');
            let error = '';

            // Required check
            if (config.title.required && !value) {
                error = messages.titleRequired || 'Please enter a review title.';
            }
            // Max length check
            else if (config.title.maxLength > 0 && value.length > config.title.maxLength) {
                error = messages.titleTooLong || 'Review title is too long.';
            }

            // Show/hide error
            if (showError && error) {
                this.$titleInput.addClass('has-error');
                $field.addClass('yayrev-field-invalid').removeClass('yayrev-field-valid');
                $error.text(error).show();
            } else if (!error && value) {
                this.$titleInput.removeClass('has-error');
                $field.removeClass('yayrev-field-invalid').addClass('yayrev-field-valid');
                $error.hide();
            } else {
                this.$titleInput.removeClass('has-error');
                $field.removeClass('yayrev-field-invalid yayrev-field-valid');
                $error.hide();
            }

            return !error;
        },

        /**
         * Validate content
         */
        validateContent: function(showError) {
            if (!config.content) return true;

            // If content is disabled, skip validation
            if (config.content.enabled === false) return true;

            // If textarea doesn't exist (content disabled), skip
            if (!this.$contentTextarea.length || !this.$contentTextarea.is(':visible')) return true;

            const value = this.$contentTextarea.val().trim();
            const length = value.length;
            const minLength = config.content.minLength || 0;
            const maxLength = config.content.maxLength || 0;
            const isRequired = config.content.required === true; // Only required if explicitly true
            let error = '';

            // Required check
            if (isRequired && length === 0) {
                error = messages.contentRequired || 'Please write a review.';
            }
            // For optional mode with content provided, or required mode - check lengths
            else if (length > 0) {
                // Min length check
                if (minLength > 0 && length < minLength) {
                    error = (messages.contentTooShort || 'Review is too short.') + ' (' + length + '/' + minLength + ')';
                }
                // Max length check
                else if (maxLength > 0 && length > maxLength) {
                    error = (messages.contentTooLong || 'Review is too long.') + ' (' + length + '/' + maxLength + ')';
                }
            }

            // Show/hide error
            const $field = this.$contentTextarea.closest('.comment-form-comment');

            if (showError && error) {
                this.$contentTextarea.addClass('has-error');
                $field.addClass('yayrev-field-invalid').removeClass('yayrev-field-valid');
                this.showFieldError(this.$contentTextarea, error);
            } else if (!error && (value || !isRequired)) {
                this.$contentTextarea.removeClass('has-error');
                $field.removeClass('yayrev-field-invalid');
                if (value) {
                    $field.addClass('yayrev-field-valid');
                }
                this.hideFieldError(this.$contentTextarea);
            } else {
                this.$contentTextarea.removeClass('has-error');
                $field.removeClass('yayrev-field-invalid yayrev-field-valid');
                this.hideFieldError(this.$contentTextarea);
            }

            return !error;
        },

        /**
         * Validate GDPR checkbox
         */
        validateGdpr: function() {
            if (!config.gdpr || !config.gdpr.enabled || !config.gdpr.required) return true;

            const isChecked = this.$gdprCheckbox.is(':checked');
            const $field = this.$gdprCheckbox.closest('.yayrev-gdpr-consent-field');
            const $error = $field.find('.yayrev-error-message');

            if (!isChecked) {
                $field.addClass('yayrev-field-invalid');
                $error.text(messages.gdpr_required || 'Please agree to the privacy policy.').show();
                return false;
            }

            $field.removeClass('yayrev-field-invalid');
            $error.hide();
            return true;
        },

        /**
         * Validate purchased variation selection
         */
        validatePurchaseSelection: function(showError) {
            if (!this.$purchaseSelect || !this.$purchaseSelect.length) return true;

            var isRequired = this.$purchaseSelect.is('[data-required="true"]') ||
                this.$purchaseSelect.is('[required]');
            if (!isRequired) return true;

            var value = this.$purchaseSelect.val();
            var $field = this.$purchaseSelect.closest('.yayrev-purchase-variation-field');
            var $error = $field.find('.yayrev-error-message');
            var message = this.$purchaseSelect.data('required-message') ||
                'Please select the purchased variation.';

            if (!value) {
                if (showError) {
                    $field.addClass('yayrev-field-invalid').removeClass('yayrev-field-valid');
                    $error.text(message).show();
                }
                return false;
            }

            $field.removeClass('yayrev-field-invalid').addClass('yayrev-field-valid');
            $error.hide();
            return true;
        },

        /**
         * Initialize purchased variation selection from URL query param
         */
        initPurchaseSelectionFromUrl: function() {
            if (!this.$purchaseSelect || !this.$purchaseSelect.length) return;

            if (this.$purchaseSelect.val()) return;

            const params = new URLSearchParams(window.location.search);
            const orderItemId = parseInt(params.get('yayrev_order_item_id') || '', 10);


            if (!orderItemId || orderItemId <= 0) return;

            const $targetOption = this.$purchaseSelect.find('option[value="' + orderItemId + '"]');
            if (!$targetOption.length) return;

            this.$purchaseSelect.val(String(orderItemId)).trigger('change');
        },

        /**
         * Update variation details
         */
        updateVariationDetails: function() {
            if (!this.$variationDetails || !this.$variationDetails.length || !this.$purchaseSelect.length) {
                return;
            }

            var $selected = this.$purchaseSelect.find('option:selected');
            var $image = this.$variationDetails.find('.yayrev-variation-details-image img');
            var $name = this.$variationDetails.find('.yayrev-variation-details-name');
            var $attributes = this.$variationDetails.find('.yayrev-variation-details-attributes');

            if (this.$purchaseSelect.val()) {
                var productName = $selected.data('product-name') || '';
                var attributesLabel = $selected.data('attributes-label') || '';
                var imageUrl = $selected.data('image-url') || '';

                this.$variationDetails.removeClass('is-empty');
                $name.text(productName);

                if (attributesLabel) {
                    $attributes.text(attributesLabel).show();
                } else {
                    $attributes.text('').hide();
                }

                if (imageUrl) {
                    $image.attr('src', imageUrl).show();
                } else {
                    $image.attr('src', '').hide();
                }
            } else {
                this.$variationDetails.addClass('is-empty');
                $name.text('');
                $attributes.text('').hide();
                $image.attr('src', '').hide();
            }
        },

        /**
         * Validate all fields
         */
        validateAll: function() {
            let isValid = true;

            // Validate title
            if (config.title && config.title.enabled) {
                if (!this.validateTitle(true)) {
                    isValid = false;
                }
            }

            // Validate content (only if enabled and textarea exists)
            if (config.content && config.content.enabled !== false && this.$contentTextarea.length && this.$contentTextarea.is(':visible')) {
                if (!this.validateContent(true)) {
                    isValid = false;
                }
            }

            // Validate GDPR
            if (config.gdpr && config.gdpr.enabled && config.gdpr.required) {
                if (!this.validateGdpr()) {
                    isValid = false;
                }
            }

            // Validate purchased variation selection
            if (!this.validatePurchaseSelection(true)) {
                isValid = false;
            }

            return isValid;
        },

        /**
         * Update title character count
         */
        updateTitleCharCount: function() {
            if (!config.title || config.title.maxLength <= 0) return;

            const $counter = this.$titleInput.siblings('.yayrev-char-count').find('.yayrev-current-count');
            if (!$counter.length) return;

            const length = this.$titleInput.val().length;
            const maxLength = config.title.maxLength;
            const $wrapper = $counter.closest('.yayrev-char-count');

            $counter.text(length);

            // Add warning classes
            $wrapper.removeClass('near-limit at-limit');
            if (length >= maxLength) {
                $wrapper.addClass('at-limit');
            } else if (length >= maxLength * 0.8) {
                $wrapper.addClass('near-limit');
            }
        },

        /**
         * Update content character count
         */
        updateContentCharCount: function() {
            const $counter = this.$form.find('.yayrev-content-char-count');
            if (!$counter.length) return;

            const length = this.$contentTextarea.val().trim().length;
            const minLength = config.content ? config.content.minLength : 0;
            const maxLength = config.content ? config.content.maxLength : 0;

            let text = length.toString();
            if (maxLength > 0) {
                text += ' / ' + maxLength;
            }

            $counter.text(text);

            // Add warning classes
            $counter.removeClass('too-short near-limit at-limit');

            if (minLength > 0 && length < minLength) {
                $counter.addClass('too-short');
            } else if (maxLength > 0 && length >= maxLength) {
                $counter.addClass('at-limit');
            } else if (maxLength > 0 && length >= maxLength * 0.8) {
                $counter.addClass('near-limit');
            }
        },

        /**
         * Show field error
         */
        showFieldError: function($field, message) {
            let $error = $field.siblings('.yayrev-error-message');
            if (!$error.length) {
                $error = $('<span class="yayrev-error-message"></span>');
                $field.after($error);
            }
            $error.text(message).show();
        },

        /**
         * Hide field error
         */
        hideFieldError: function($field) {
            $field.siblings('.yayrev-error-message').hide();
        },

        /**
         * Replace submit button with loading state on form submit
         */
        showLoading: function() {
            var $btn = this.$submitBtn;
            if (!$btn.length) return;

            var $loadingBtn = $('<button>', {
                type: 'button',
                'class': $btn.attr('class') + ' yayrev-submit-loading',
                disabled: true,
            }).append('<span class="yayrev-loading-spinner"></span>')
              .append('<span>Submitting...</span>');

            $btn.hide().after($loadingBtn);
        },

        /**
         * Restore submit button from loading state
         */
        hideLoading: function() {
            if (!this.$form || !this.$form.length) return;
            this.$form.find('.yayrev-submit-loading').remove();
            this.$submitBtn.show();
        },

        /**
         * Submit via AJAX instead of a full-page POST - only reachable on the
         * /reviews/new page (see the yayrevNewReviewConfig check above). Posts to
         * NewReviewPageHooks::submit_review(), same validation/moderation
         * pipeline as a classic submission, just a JSON response instead of
         * a redirect.
         */
        submitAjax: function() {
            var self = this;
            this.clearServerErrors();
            this.showLoading();

            var formData = new FormData(this.$form[0]);
            var productIdInput = this.$form.find('input[name="comment_post_ID"]');
            var productId = productIdInput.length ? parseInt(productIdInput.val(), 10) : 0;
            var config = window.yayrevNewReviewConfig || {};
            var i18n = config.i18n || {};

            fetch(config.submitUrl, {
                method: 'POST',
                headers: { 'X-WP-Nonce': config.restNonce || '' },
                credentials: 'same-origin',
                body: formData,
            })
                .then(function(response) {
                    return response.json().then(function(payload) {
                        return { ok: response.ok, payload: payload };
                    });
                })
                .then(function(result) {
                    self.hideLoading();
                    var payload = result.payload || {};

                    if (result.ok && payload.success) {
                        document.dispatchEvent(new CustomEvent('yayrev:review-submitted', {
                            detail: {
                                success: true,
                                message: payload.message,
                                status: payload.data && payload.data.status,
                                productId: productId,
                                form: self.$form[0],
                            },
                        }));
                        return;
                    }

                    // The notice takes focus (new-review-page.js), so no
                    // scrollToFirstError() here - its .focus() would steal it back.
                    self.applyServerErrors(payload.errors);
                    document.dispatchEvent(new CustomEvent('yayrev:review-submitted', {
                        detail: {
                            success: false,
                            message: payload.message || i18n.genericError,
                            productId: productId,
                            form: self.$form[0],
                        },
                    }));
                })
                .catch(function() {
                    self.hideLoading();
                    document.dispatchEvent(new CustomEvent('yayrev:review-submitted', {
                        detail: {
                            success: false,
                            message: i18n.genericError,
                            productId: productId,
                            form: self.$form[0],
                        },
                    }));
                });
        },

        /**
         * Map server-reported error codes (see ReviewFormHooks::die_with_validation_error()
         * call sites) onto their form fields, reusing the same .yayrev-field-invalid /
         * showFieldError() convention client-side validation already uses.
         */
        applyServerErrors: function(errorsByCode) {
            if (!errorsByCode) return;

            var fieldMap = {
                title_required: { $input: this.$titleInput, wrapper: '.yayrev-review-title-field' },
                title_too_long: { $input: this.$titleInput, wrapper: '.yayrev-review-title-field' },
                content_required: { $input: this.$contentTextarea, wrapper: '.comment-form-comment' },
                content_too_short: { $input: this.$contentTextarea, wrapper: '.comment-form-comment' },
                content_too_long: { $input: this.$contentTextarea, wrapper: '.comment-form-comment' },
                gdpr_required: { $input: this.$gdprCheckbox, wrapper: '.yayrev-gdpr-consent-field' },
                // WP core's require_name_email/require_valid_email are deliberately
                // NOT mapped: they come back as a flat WP_Error with no field-level
                // detail, and never fire here anyway (that core option is neutralized
                // for product reviews).
                author_required: { $input: this.$form.find('#author'), wrapper: '.comment-form-author' },
                email_required: { $input: this.$form.find('#email'), wrapper: '.comment-form-email' },
                email_invalid: { $input: this.$form.find('#email'), wrapper: '.comment-form-email' },
                purchase_variation_required: { $input: this.$purchaseSelect, wrapper: '.yayrev-purchase-variation-field' },
            };

            var self = this;
            Object.keys(errorsByCode).forEach(function(code) {
                var target = fieldMap[code];
                if (!target || !target.$input || !target.$input.length) return;

                target.$input.closest(target.wrapper).addClass('yayrev-field-invalid').removeClass('yayrev-field-valid');
                self.showFieldError(target.$input, errorsByCode[code]);
            });
        },

        /** Clear any server-reported field errors from a previous submit attempt. */
        clearServerErrors: function() {
            this.$form.find('.yayrev-field-invalid').removeClass('yayrev-field-invalid');
            this.$form.find('.yayrev-error-message').hide();
        },

        /**
         * Scroll to first error
         */
        scrollToFirstError: function() {
            const $firstError = this.$form.find('.yayrev-field-invalid').first();
            if ($firstError.length) {
                $('html, body').animate({
                    scrollTop: $firstError.offset().top - 100
                }, 300);

                // Focus first invalid input
                $firstError.find('input, textarea').first().focus();
            }
        }
    };

    // Initialize on document ready
    $(function() {
        YayRevForm.init();
    });

    // Reset loading state when page is restored
    window.addEventListener('pageshow', function(e) {
        if (e.persisted) {
            YayRevForm.hideLoading();
        }
    });

    // Re-init hook: the /reviews/new page's product picker swaps a freshly
    // server-rendered #commentform into the DOM after the initial document.ready
    // has already fired - it needs a way to (re-)bind YayRevForm to the new
    // element. Safe to call repeatedly: init() re-queries #commentform fresh each
    // time, and the previous form node's listeners are discarded with it when
    // removed from the DOM.
    window.yayrevInitReviewForm = function() {
        YayRevForm.init();
    };

})(jQuery);
