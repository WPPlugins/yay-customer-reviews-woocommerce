/**
 * YayReviews Review Form Widget
 *
 * Handles AJAX submission, validation, popup management, and rating selection
 * for the review form widget.
 *
 * @package YayReviews
 */
(function() {
    'use strict';

    /**
     * Review Form Widget Controller
     */
    class ReviewFormWidget {
        constructor(container) {
            this.container = container;
            this.modalId = container.dataset.modalId || null;
            this.sidebarId = container.dataset.sidebarId || null;
            this.modal = null;
            this.sidebar = null;
            this.form = null;
            this.isSubmitting = false;
            this.previousActiveElement = null;
            this._escapeHandlerBound = false;

            // Parse config with error handling
            try {
                this.config = JSON.parse(container.dataset.config || '{}');
            } catch (e) {
                console.error('YayReviews: Invalid widget config:', e);
                this.config = {};
            }

            this.init();
        }

        /**
         * Initialize widget
         */
        init() {
            // For popup mode, move modal to body
            if (this.modalId) {
                this.initPopupMode();
            } else if (this.sidebarId) {
                this.initSidebarMode();
            } else {
                this.form = this.container.querySelector('.yayrev-review-form__form');
            }

            if (this.form) {
                // Step-by-step mode validates one step's fields at a time
                this.form.yayrevValidateWithin = (el) => this.validateForm(el);
                this.bindFormEvents();
                this.initRatingSelector();
                this.initPurchaseSelector();
                this.initCharCounters();
                this.initMediaUpload();
            }
        }

        /**
         * Initialize popup mode - move modal to body
         */
        initPopupMode() {
            const template = this.container.querySelector('.yayrev-popup-template');
            if (!template) return;

            // Clone template content and append to body
            const modalContent = template.content.cloneNode(true);
            document.body.appendChild(modalContent);

            // Get reference to modal
            this.modal = document.getElementById(this.modalId);
            if (!this.modal) return;

            this.form = this.modal.querySelector('.yayrev-review-form__form');

            // Bind popup events
            this.bindPopupEvents();
        }

        /**
         * Initialize sidebar mode - move panel to body
         */
        initSidebarMode() {
            const template = this.container.querySelector('.yayrev-sidebar-template');
            if (!template) return;

            const sidebarContent = template.content.cloneNode(true);
            document.body.appendChild(sidebarContent);

            this.sidebar = document.getElementById(this.sidebarId);
            if (!this.sidebar) return;

            this.form = this.sidebar.querySelector('.yayrev-review-form__form');
            this.bindSidebarEvents();
        }

        /**
         * Bind sidebar events
         */
        bindSidebarEvents() {
            const trigger = this.container.querySelector('.yayrev-sidebar-trigger');
            if (trigger) {
                trigger.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.openSidebar();
                });
            }

            if (!this.sidebar) return;

            const closeBtn = this.sidebar.querySelector('.yayrev-sidebar-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => this.closeSidebar());
            }

            // Click backdrop (outside panel) to close
            this.sidebar.addEventListener('click', (e) => {
                if (e.target === this.sidebar) {
                    this.closeSidebar();
                }
            });

            if (!this._escapeHandlerBound) {
                this._escapeHandler = (e) => {
                    if (e.key === 'Escape' && this.isSidebarOpen()) {
                        this.closeSidebar();
                    }
                };
                document.addEventListener('keydown', this._escapeHandler);
                this._escapeHandlerBound = true;
            }
        }

        /**
         * Open sidebar panel
         */
        openSidebar() {
            if (!this.sidebar) return;

            this.previousActiveElement = document.activeElement;

            const trigger = this.container.querySelector('.yayrev-sidebar-trigger');
            if (trigger) trigger.setAttribute('aria-expanded', 'true');

            this.sidebar.setAttribute('aria-hidden', 'false');
            this.sidebar.classList.add('yayrev-sidebar-overlay--open');
            document.body.classList.add('yayrev-sidebar-open');

            requestAnimationFrame(() => {
                const focusable = this.sidebar.querySelector(
                    'button, [href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])'
                );
                if (focusable) focusable.focus();
            });

            this.initMediaUpload();
            this.trapFocus(this.sidebar);
        }

        /**
         * Close sidebar panel
         */
        closeSidebar() {
            if (!this.sidebar) return;

            const trigger = this.container.querySelector('.yayrev-sidebar-trigger');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');

            this.sidebar.setAttribute('aria-hidden', 'true');
            this.sidebar.classList.remove('yayrev-sidebar-overlay--open');
            document.body.classList.remove('yayrev-sidebar-open');

            if (this._reloadOnClose) {
                if (this._newReviewId) {
                    history.replaceState(null, '', window.location.pathname + window.location.search + '#comment-' + this._newReviewId);
                }
                window.location.reload();
                return;
            }

            if (this.previousActiveElement) {
                this.previousActiveElement.focus();
            }

            this.releaseFocusTrap();
        }

        /**
         * Check if sidebar is open
         */
        isSidebarOpen() {
            return this.sidebar && this.sidebar.getAttribute('aria-hidden') === 'false';
        }

        /**
         * Bind popup events
         */
        bindPopupEvents() {
            // Open trigger
            const trigger = this.container.querySelector('.yayrev-popup-trigger');
            if (trigger) {
                trigger.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.openPopup();
                });
            }

            if (!this.modal) return;

            // Close button
            const closeBtn = this.modal.querySelector('.yayrev-popup-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => this.closePopup());
            }

            // Click overlay to close
            this.modal.addEventListener('click', (e) => {
                if (e.target === this.modal) {
                    this.closePopup();
                }
            });

            // Escape key to close (only bind once)
            if (!this._escapeHandlerBound) {
                this._escapeHandler = (e) => {
                    if (e.key === 'Escape' && this.isPopupOpen()) {
                        this.closePopup();
                    }
                };
                document.addEventListener('keydown', this._escapeHandler);
                this._escapeHandlerBound = true;
            }
        }

        /**
         * Open popup modal
         */
        openPopup() {
            if (!this.modal) return;

            this.previousActiveElement = document.activeElement;
            this.modal.setAttribute('aria-hidden', 'false');
            this.modal.classList.add('yayrev-popup-overlay--open');
            document.body.classList.add('yayrev-popup-open');

            // Focus first focusable element
            requestAnimationFrame(() => {
                const focusable = this.modal.querySelector(
                    'button, [href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])'
                );
                if (focusable) focusable.focus();
            });

            // Initialize media upload if needed (lazy init)
            this.initMediaUpload();

            // Trap focus
            this.trapFocus();
        }

        /**
         * Close popup modal
         */
        closePopup() {
            if (!this.modal) return;

            this.modal.setAttribute('aria-hidden', 'true');
            this.modal.classList.remove('yayrev-popup-overlay--open');
            document.body.classList.remove('yayrev-popup-open');

            if (this._reloadOnClose) {
                if (this._newReviewId) {
                    history.replaceState(null, '', window.location.pathname + window.location.search + '#comment-' + this._newReviewId);
                }
                window.location.reload();
                return;
            }

            // Restore focus
            if (this.previousActiveElement) {
                this.previousActiveElement.focus();
            }

            // Remove focus trap
            this.releaseFocusTrap();
        }

        /**
         * Check if popup is open
         */
        isPopupOpen() {
            return this.modal && this.modal.getAttribute('aria-hidden') === 'false';
        }

        /**
         * Trap focus within an element (modal or sidebar)
         */
        trapFocus(target) {
            const el = target || this.modal;
            if (!el) return;

            this._focusTrapHandler = (e) => {
                if (e.key !== 'Tab') return;

                const focusables = el.querySelectorAll(
                    'button:not([disabled]), [href], input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                );
                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            };

            document.addEventListener('keydown', this._focusTrapHandler);
        }

        /**
         * Release focus trap
         */
        releaseFocusTrap() {
            if (this._focusTrapHandler) {
                document.removeEventListener('keydown', this._focusTrapHandler);
                this._focusTrapHandler = null;
            }
        }

        /**
         * Bind form events
         */
        bindFormEvents() {
            if (!this.form) return;

            this.form.addEventListener('submit', (e) => {
                e.preventDefault();
                this.handleSubmit();
            });
        }

        /**
         * Initialize rating selector using shared YayRevRatingSelector component
         */
        initRatingSelector() {
            const root = this.form?.closest('.yayrev-widget, .yayrev-popup, .yayrev-sidebar');
            const container = root?.querySelector('.yayrev-rating-input');
            if (!container) return;

            // Check if YayRevRatingSelector is available
            if (typeof YayRevRatingSelector === 'undefined') {
                console.error('YayReviews: YayRevRatingSelector not loaded');
                return;
            }

            // Multiple-criteria rating type: one entry per criterion row, in type order.
            // Rating rows get a selector and post a level; scale rows are radios
            // that post an option id. getValue() returns '' when unanswered.
            const criteriaRows = root.querySelectorAll('.yayrev-criteria-input[data-criterion]');
            if (criteriaRows.length) {
                const clearError = () => {
                    const field = root.querySelector('.yayrev-form-field--rating');
                    if (field) {
                        this.clearFieldError(field);
                    }
                };

                this.criteriaRows = Array.from(criteriaRows).map((row) => {
                    const entry = {
                        id: row.dataset.criterion,
                        label: row.querySelector('.yayrev-criteria-input__label')?.textContent.trim() || '',
                    };

                    if (row.dataset.kind === 'scale') {
                        row.querySelectorAll('input[type="radio"]').forEach((radio) => radio.addEventListener('change', clearError));
                        entry.getValue = () => row.querySelector('input[type="radio"]:checked')?.value || '';
                        return entry;
                    }

                    const selector = new YayRevRatingSelector(row.querySelector('.yayrev-rating-input'));
                    selector.on('change', clearError);
                    entry.getValue = () => selector.getValue() || '';
                    return entry;
                });
                return;
            }

            // Initialize the shared rating component
            this.ratingSelector = new YayRevRatingSelector(container);

            // Listen for rating changes to clear errors
            this.ratingSelector.on('change', () => {
                const field = container.closest('.yayrev-form-field--rating');
                if (field) {
                    this.clearFieldError(field);
                }
            });
        }

        /**
         * Initialize purchase variation selector
         */
        initPurchaseSelector() {
            if (!this.form) return;

            const purchaseSelect = this.form.querySelector('select[name="yayrev_purchase_order_item_id"]');
            if (!purchaseSelect) return;

            const toggleReviewed = () => {
                const selected = purchaseSelect.options[purchaseSelect.selectedIndex];
                const reviewed = !!selected && selected.dataset.reviewed === '1';
                this.form.querySelectorAll('.yayrev-already-reviewed[data-order-item-id]').forEach((panel) => {
                    panel.hidden = !(reviewed && panel.dataset.orderItemId === purchaseSelect.value);
                });
                this.form.classList.toggle('yayrev-option-reviewed', reviewed);
            };
            purchaseSelect.addEventListener('change', toggleReviewed);
            toggleReviewed();

            const detailsEl = purchaseSelect.closest('.yayrev-purchase-variation')?.querySelector('.yayrev-variation-details');

            purchaseSelect.addEventListener('change', () => {
                // Clear field error on change
                const field = purchaseSelect.closest('.yayrev-purchase-variation-field');
                if (field) this.clearFieldError(field);

                // Update variation details preview
                if (!detailsEl) return;

                const selected = purchaseSelect.options[purchaseSelect.selectedIndex];
                const imageEl = detailsEl.querySelector('.yayrev-variation-details-image img');
                const nameEl = detailsEl.querySelector('.yayrev-variation-details-name');
                const attrsEl = detailsEl.querySelector('.yayrev-variation-details-attributes');

                if (purchaseSelect.value) {
                    const productName = selected.dataset.productName || '';
                    const attributesLabel = selected.dataset.attributesLabel || '';
                    const imageUrl = selected.dataset.imageUrl || '';

                    detailsEl.classList.remove('is-empty');
                    if (nameEl) nameEl.textContent = productName;

                    if (attrsEl) {
                        if (attributesLabel) {
                            attrsEl.textContent = attributesLabel;
                            attrsEl.style.display = '';
                        } else {
                            attrsEl.textContent = '';
                            attrsEl.style.display = 'none';
                        }
                    }

                    if (imageEl) {
                        if (imageUrl) {
                            imageEl.src = imageUrl;
                            imageEl.style.display = '';
                        } else {
                            imageEl.src = '';
                            imageEl.style.display = 'none';
                        }
                    }
                } else {
                    detailsEl.classList.add('is-empty');
                    if (nameEl) nameEl.textContent = '';
                    if (attrsEl) { attrsEl.textContent = ''; attrsEl.style.display = 'none'; }
                    if (imageEl) { imageEl.src = ''; imageEl.style.display = 'none'; }
                }
            });

            // Initialize as empty
            if (detailsEl) detailsEl.classList.add('is-empty');
        }

        /**
         * Initialize character counters
         */
        initCharCounters() {
            if (!this.form) return;

            // Title counter
            const titleInput = this.form.querySelector('.yayrev-title-input');
            if (titleInput) {
                titleInput.addEventListener('input', () => this.updateCharCount(titleInput));
            }

            // Content counter
            const contentInput = this.form.querySelector('.yayrev-content-input');
            if (contentInput) {
                contentInput.addEventListener('input', () => this.updateCharCount(contentInput));
            }
        }

        /**
         * Update character count display
         */
        updateCharCount(input) {
            const field = input.closest('.yayrev-form-field');
            const counter = field?.querySelector('.yayrev-current-count');
            if (!counter) return;

            const length = input.value.length;
            const maxLength = parseInt(input.dataset.maxLength, 10) || 0;

            counter.textContent = length;

            // Update styling
            const wrapper = counter.closest('.yayrev-char-count');
            if (wrapper && maxLength > 0) {
                wrapper.classList.remove('near-limit', 'at-limit');
                if (length >= maxLength) {
                    wrapper.classList.add('at-limit');
                } else if (length >= maxLength * 0.8) {
                    wrapper.classList.add('near-limit');
                }
            }
        }

        /**
         * Initialize media upload
         */
        initMediaUpload() {
            // Media upload is handled by media-upload.js
            // Trigger re-init if needed for dynamically added content
            const panel = this.sidebar || this.modal;
            if (panel && window.YayRevMediaUpload && typeof window.YayRevMediaUpload.reinit === 'function') {
                window.YayRevMediaUpload.reinit(panel);
            }
        }

        /**
         * Handle form submission
         */
        async handleSubmit() {
            if (this.isSubmitting) return;

            // Validate form
            if (!this.validateForm()) {
                return;
            }

            this.isSubmitting = true;
            this.setLoading(true);

            const formData = this.collectFormData();

            try {
                const request = {
                    method: 'POST',
                    // No Content-Type header: the browser sets multipart/form-data
                    // with the boundary itself.
                    headers: {
                        'X-WP-Nonce': this.config.nonce,
                    },
                    body: this.buildRequestBody(formData),
                };

                // media-upload.js shows the upload progress bar when files are attached
                const response = await (window.YayRevMediaUpload
                    ? window.YayRevMediaUpload.post(this.form, this.config.ajaxUrl, request)
                    : fetch(this.config.ajaxUrl, request));

                const data = await response.json();

                if (response.ok && data.success) {
                    this.handleSuccess(data);
                } else {
                    this.handleError(data.message || this.config.i18n?.error || 'Error submitting review.');
                }
            } catch (error) {
                console.error('Review submission error:', error);
                this.handleError(this.config.i18n?.error || 'Error submitting review. Please try again.');
            } finally {
                this.isSubmitting = false;
                this.setLoading(false);
            }
        }

        /**
         * Collect form data
         */
        collectFormData() {
            const data = {
                product_id: this.config.productId,
            };

            // Rating, or per-criterion answers (levels and scale option ids);
            // the server computes the overall from the rating criteria.
            if (this.criteriaRows) {
                data.criteria = {};
                this.criteriaRows.forEach(({ id, getValue }) => {
                    const value = getValue();
                    if (value) data.criteria[id] = value;
                });
            } else {
                const ratingInput = this.form.querySelector('input[name="rating"]');
                if (ratingInput) data.rating = parseInt(ratingInput.value, 10) || 0;
            }

            // Title
            const titleInput = this.form.querySelector('input[name="title"]');
            if (titleInput) data.title = titleInput.value.trim();

            // Content
            const contentInput = this.form.querySelector('textarea[name="content"]');
            if (contentInput) data.content = contentInput.value.trim();

            // Guest fields
            const nameInput = this.form.querySelector('input[name="author_name"]');
            if (nameInput) data.author_name = nameInput.value.trim();

            const emailInput = this.form.querySelector('input[name="author_email"]');
            if (emailInput) data.author_email = emailInput.value.trim();

            // GDPR consent
            const gdprInput = this.form.querySelector('input[name="gdpr_consent"]');
            if (gdprInput) data.gdpr_consent = gdprInput.checked;

            // Anonymous
            const anonymousInput = this.form.querySelector('input[name="anonymous"]');
            if (anonymousInput) data.anonymous = anonymousInput.checked;

            // Purchase variation
            const purchaseSelect = this.form.querySelector('select[name="yayrev_purchase_order_item_id"]');
            if (purchaseSelect && purchaseSelect.value) {
                data.order_item_id = parseInt(purchaseSelect.value, 10);
            }

            const linkParams = new URLSearchParams(window.location.search);
            const linkOrder = parseInt(linkParams.get('yayrev_order') || '', 10);
            const linkItem = parseInt(linkParams.get('yayrev_order_item_id') || '', 10);
            if (linkOrder > 0) data.link_order = linkOrder;
            if (linkItem > 0) data.link_item = linkItem;

            // Media IDs
            const mediaInput = this.form.querySelector('input[name="media_ids"]');
            if (mediaInput && mediaInput.value) {
                data.media_ids = mediaInput.value.split(',').map(id => parseInt(id.trim(), 10)).filter(Boolean);
            }

            // Review topics (shopper self-tagging)
            const topicInputs = this.form.querySelectorAll('input[name="topics[]"]:checked');
            if (topicInputs.length) {
                data.topics = Array.from(topicInputs).map(el => parseInt(el.value, 10)).filter(Boolean);
            }

            return data;
        }

        /**
         * Build the request body as multipart/form-data.
         *
         * The picked files live in the `yayrev_media[]` file input and can only
         * reach PHP as multipart, so the whole payload is sent that way. The REST
         * endpoint reads the scalars from $_POST, and MediaUploadHooks::handle_upload()
         * picks the files up from $_FILES['yayrev_media'] on comment_post - the same
         * upload pipeline the inline review form uses.
         */
        buildRequestBody(data) {
            const body = new FormData();

            Object.entries(data).forEach(([key, value]) => {
                if (Array.isArray(value)) {
                    value.forEach(item => body.append(`${key}[]`, item));
                    return;
                }

                if (value && typeof value === 'object') {
                    Object.entries(value).forEach(([subKey, item]) => body.append(`${key}[${subKey}]`, item));
                    return;
                }

                if (typeof value === 'boolean') {
                    body.append(key, value ? '1' : '0');
                    return;
                }

                body.append(key, value === null || value === undefined ? '' : value);
            });

            this.getSelectedFiles().forEach(file => body.append('yayrev_media[]', file));

            return body;
        }

        /**
         * Files currently staged in this form's media input
         */
        getSelectedFiles() {
            const input = this.form.querySelector('input[type="file"][name="yayrev_media[]"]');

            return input && input.files ? Array.from(input.files) : [];
        }

        /**
         * Validate form
         */
        validateForm(scope = null) {
            let isValid = true;
            const validation = this.config.validation || {};

            // Clear previous errors
            this.clearAllErrors();

            // Rating validation
            if (this.config.ratingRequired && this.criteriaRows) {
                const missing = this.criteriaRows.filter(({ getValue }) => !getValue()).map(({ label }) => label);
                if (missing.length) {
                    this.showFieldError(
                        this.form.querySelector('.yayrev-form-field--rating'),
                        (this.config.i18n?.criteriaRequired || 'Please rate %s.').replace('%s', missing.join(', '))
                    );
                    isValid = false;
                }
            } else if (this.config.ratingRequired) {
                const ratingInput = this.form.querySelector('input[name="rating"]');
                if (!ratingInput || !ratingInput.value || parseInt(ratingInput.value, 10) < 1) {
                    this.showFieldError(
                        this.form.querySelector('.yayrev-form-field--rating'),
                        this.config.i18n?.ratingRequired || 'Please select a rating.'
                    );
                    isValid = false;
                }
            }

            // Purchase variation validation
            const purchaseSelect = this.form.querySelector('select[name="yayrev_purchase_order_item_id"]');
            if (purchaseSelect) {
                const isRequired = purchaseSelect.hasAttribute('required') || purchaseSelect.dataset.required === 'true';
                if (isRequired && !purchaseSelect.value) {
                    this.showFieldError(
                        purchaseSelect.closest('.yayrev-purchase-variation-field'),
                        purchaseSelect.dataset.requiredMessage || 'Please select the purchased variation.'
                    );
                    isValid = false;
                }
            }

            // Guest name validation
            const nameInput = this.form.querySelector('input[name="author_name"]');
            if (nameInput && nameInput.hasAttribute('required') && !nameInput.value.trim()) {
                this.showFieldError(
                    nameInput.closest('.yayrev-form-field'),
                    'Please enter your name.'
                );
                isValid = false;
            }

            // Guest email validation
            const emailInput = this.form.querySelector('input[name="author_email"]');
            if (emailInput && emailInput.hasAttribute('required')) {
                const email = emailInput.value.trim();
                if (!email) {
                    this.showFieldError(
                        emailInput.closest('.yayrev-form-field'),
                        'Please enter your email.'
                    );
                    isValid = false;
                } else if (!this.isValidEmail(email)) {
                    this.showFieldError(
                        emailInput.closest('.yayrev-form-field'),
                        'Please enter a valid email address.'
                    );
                    isValid = false;
                }
            }

            // Title validation
            const titleInput = this.form.querySelector('input[name="title"]');
            if (titleInput && validation.title?.enabled) {
                const title = titleInput.value.trim();
                if (validation.title.required && !title) {
                    this.showFieldError(
                        titleInput.closest('.yayrev-form-field'),
                        'Please enter a review title.'
                    );
                    isValid = false;
                } else if (title && validation.title.maxLength > 0 && title.length > validation.title.maxLength) {
                    this.showFieldError(
                        titleInput.closest('.yayrev-form-field'),
                        `Title must be ${validation.title.maxLength} characters or less.`
                    );
                    isValid = false;
                }
            }

            // Content validation
            const contentInput = this.form.querySelector('textarea[name="content"]');
            if (contentInput && validation.content?.enabled) {
                const content = contentInput.value.trim();
                if (validation.content.required && !content) {
                    this.showFieldError(
                        contentInput.closest('.yayrev-form-field'),
                        'Please write a review.'
                    );
                    isValid = false;
                } else if (content) {
                    if (validation.content.minLength > 0 && content.length < validation.content.minLength) {
                        this.showFieldError(
                            contentInput.closest('.yayrev-form-field'),
                            `Review must be at least ${validation.content.minLength} characters.`
                        );
                        isValid = false;
                    }
                    if (validation.content.maxLength > 0 && content.length > validation.content.maxLength) {
                        this.showFieldError(
                            contentInput.closest('.yayrev-form-field'),
                            `Review must be ${validation.content.maxLength} characters or less.`
                        );
                        isValid = false;
                    }
                }
            }

            // GDPR validation
            const gdprInput = this.form.querySelector('input[name="gdpr_consent"]');
            if (gdprInput && validation.gdpr?.enabled && validation.gdpr.required && !gdprInput.checked) {
                this.showFieldError(
                    gdprInput.closest('.yayrev-form-field'),
                    'Please agree to the privacy policy.'
                );
                isValid = false;
            }

            // Step-by-step mode: only the current step's fields count
            if (scope) {
                this.form.querySelectorAll('.yayrev-form-field--error').forEach((field) => {
                    if (!scope.contains(field)) this.clearFieldError(field);
                });
                isValid = !scope.querySelector('.yayrev-form-field--error');
            }

            // Scroll to first error
            if (!isValid) {
                const firstError = (scope || this.form).querySelector('.yayrev-form-field--error');
                if (firstError) {
                    firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const input = firstError.querySelector('input, select, textarea, button');
                    if (input) input.focus();
                }
            }

            return isValid;
        }

        /**
         * Validate email format
         */
        isValidEmail(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        }

        /**
         * Show field error
         */
        showFieldError(field, message) {
            if (!field) return;

            field.classList.add('yayrev-form-field--error');
            const errorEl = field.querySelector('.yayrev-error-message');
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.style.display = 'block';
            }
        }

        /**
         * Clear field error
         */
        clearFieldError(field) {
            if (!field) return;

            field.classList.remove('yayrev-form-field--error');
            const errorEl = field.querySelector('.yayrev-error-message');
            if (errorEl) {
                errorEl.textContent = '';
                errorEl.style.display = 'none';
            }
        }

        /**
         * Clear all errors
         */
        clearAllErrors() {
            const fields = this.form.querySelectorAll('.yayrev-form-field--error');
            fields.forEach((field) => this.clearFieldError(field));

            const generalError = this.sidebar?.querySelector('.yayrev-review-form__error') ||
                                 this.modal?.querySelector('.yayrev-review-form__error') ||
                                 this.container.querySelector('.yayrev-review-form__error');
            if (generalError) {
                generalError.textContent = '';
                generalError.style.display = 'none';
            }
        }

        /**
         * Set loading state
         */
        setLoading(loading) {
            const wrapper = this.sidebar || this.modal || this.container;
            const loadingEl = wrapper.querySelector('.yayrev-review-form__loading');
            const bodyEl = wrapper.querySelector('.yayrev-review-form__body, .yayrev-popup__body, .yayrev-sidebar__body');
            const submitBtn = this.form?.querySelector('.yayrev-submit-button');

            if (loadingEl) {
                loadingEl.style.display = loading ? 'flex' : 'none';
            }

            if (bodyEl) {
                bodyEl.style.opacity = loading ? '0.5' : '1';
                bodyEl.style.pointerEvents = loading ? 'none' : 'auto';
            }

            if (submitBtn) {
                submitBtn.disabled = loading;
                submitBtn.textContent = loading
                    ? (this.config.i18n?.submitting || 'Submitting...')
                    : (this.config.i18n?.submit || 'Submit Review');
            }
        }

        /**
         * Handle successful submission
         */
        handleSuccess(data) {
            // Save guest info to cookies if consent given
            this.saveGuestCookies();

            const wrapper = this.sidebar || this.modal || this.container;
            const successEl = wrapper.querySelector('.yayrev-review-form__success');
            const bodyEl = wrapper.querySelector('.yayrev-review-form__body, .yayrev-popup__body, .yayrev-sidebar__body');
            const headerEl = wrapper.querySelector('.yayrev-review-form__header, .yayrev-popup__header, .yayrev-sidebar__header');

            const i18n = this.config.i18n || {};
            const isPending = (data.data?.status || data.status) === 'pending';

            // Title: the custom success message, else the thank-you line (the
            // pending state is told by the description, not the title).
            let successMessage = '';
            if (this.config.successMsg) {
                successMessage = this.config.successMsg;
            } else if (isPending) {
                successMessage = i18n.success || 'Thank you for your review!';
            } else if (data.message) {
                successMessage = data.message;
            }

            // Description: pending note, else the custom subtext (else the template's default)
            let successSubtext = '';
            if (isPending) {
                successSubtext = i18n.pendingText || "Your review will appear once it's approved.";
            } else if (this.config.successSubtext) {
                successSubtext = this.config.successSubtext;
            }

            // Shared success card classes first; the .yayrev-message__* ones keep
            // theme overrides of the old messages.php template working.
            const titleSelector = '.yayrev-success-state__title, .yayrev-message__text';
            const subtextSelector = '.yayrev-success-state__text, .yayrev-message__subtext';

            if (successMessage) {
                const msgEl = successEl?.querySelector(titleSelector);
                if (msgEl) msgEl.textContent = successMessage;
            }

            if (successSubtext) {
                const subtextEl = successEl?.querySelector(subtextSelector);
                if (subtextEl) subtextEl.textContent = successSubtext;
            }

            // Hide form, show success
            if (bodyEl) bodyEl.style.display = 'none';
            if (headerEl && this.modal) headerEl.style.display = 'none';
            // The sidebar's close button lives in its header: keep it, so the
            // thank-you panel can still be closed.
            if (headerEl && this.sidebar) {
                Array.from(headerEl.children).forEach((child) => {
                    if (!child.classList.contains('yayrev-sidebar-close')) child.style.display = 'none';
                });
                headerEl.classList.add('yayrev-sidebar__header--done');
            }
            if (successEl) {
                successEl.style.display = 'block';
                successEl.querySelector('.yayrev-success-state__title')?.focus();
            }

            // Redirect if configured
            if (this.config.redirect) {
                setTimeout(() => {
                    window.location.href = this.config.redirect;
                }, 2000);
            }

            // Store approved review ID so close can scroll to it after reload
            if (data.data?.review_id && data.data?.status === 'approved') {
                this._newReviewId = data.data.review_id;
            }

            // Mark that closing should trigger a reload to show the new review
            if ((this.modal || this.sidebar) && !this.config.redirect) {
                this._reloadOnClose = true;
            }
        }

        /**
         * Handle error
         */
        handleError(message) {
            const wrapper = this.sidebar || this.modal || this.container;
            const errorEl = wrapper.querySelector('.yayrev-review-form__error');

            if (errorEl) {
                errorEl.textContent = message;
                errorEl.style.display = 'block';
                errorEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        /**
         * Save guest name/email to cookies if consent checkbox is checked
         * Uses same cookies as WordPress core comment form for consistency
         */
        saveGuestCookies() {
            const guestFields = this.form.querySelector('.yayrev-review-form__guest-fields');
            if (!guestFields) return;

            const cookiesConsent = this.form.querySelector('input[name="wp-comment-cookies-consent"]');
            if (!cookiesConsent || !cookiesConsent.checked) return;

            const cookieHash = guestFields.dataset.cookieHash;
            if (!cookieHash) return;

            const nameInput = this.form.querySelector('input[name="author_name"]');
            const emailInput = this.form.querySelector('input[name="author_email"]');

            // Cookie expires in 1 year (same as WordPress core)
            const expires = new Date();
            expires.setFullYear(expires.getFullYear() + 1);
            const expiresStr = expires.toUTCString();

            // Get site path for cookie
            const path = window.location.pathname.split('/').slice(0, -1).join('/') || '/';

            if (nameInput && nameInput.value.trim()) {
                document.cookie = `comment_author_${cookieHash}=${encodeURIComponent(nameInput.value.trim())}; expires=${expiresStr}; path=${path}; SameSite=Lax`;
            }

            if (emailInput && emailInput.value.trim()) {
                document.cookie = `comment_author_email_${cookieHash}=${encodeURIComponent(emailInput.value.trim())}; expires=${expiresStr}; path=${path}; SameSite=Lax`;
            }
        }

        /**
         * Destroy widget (cleanup)
         */
        destroy() {
            // Release focus trap first
            this.releaseFocusTrap();

            // Close popup or sidebar if open
            if (this.isPopupOpen()) {
                this.closePopup();
            }
            if (this.isSidebarOpen()) {
                this.closeSidebar();
            }

            // Remove escape key handler
            if (this._escapeHandler) {
                document.removeEventListener('keydown', this._escapeHandler);
                this._escapeHandler = null;
            }

            // Remove modal from DOM
            if (this.modal) {
                this.modal.remove();
                this.modal = null;
            }

            // Remove sidebar from DOM
            if (this.sidebar) {
                this.sidebar.remove();
                this.sidebar = null;
            }

            // Clear widget reference
            if (this.container) {
                this.container.__reviewFormWidget = null;
            }
        }
    }

    /**
     * Initialize all widgets on page
     */
    function initWidgets() {
        const widgets = document.querySelectorAll('.yayrev-review-form-widget');
        widgets.forEach((container) => {
            if (!container.__reviewFormWidget) {
                container.__reviewFormWidget = new ReviewFormWidget(container);
            }
        });
    }

    // Init on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initWidgets);
    } else {
        initWidgets();
    }

    // Expose for external access
    window.YayRevReviewFormWidget = ReviewFormWidget;
    window.yayrevInitReviewFormWidgets = initWidgets;
})();
