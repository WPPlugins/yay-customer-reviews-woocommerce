/**
 * YayReviews - Review Product Picker
 *
 * Debounced, keyboard-accessible product search for the standalone
 * /reviews/new page. Stays a dumb, testable component: it only searches and
 * lets the shopper pick a product, then broadcasts the choice as a DOM
 * CustomEvent. The AJAX form re-render lives in new-review-page.js.
 *
 * @package YayReviews
 */
(function () {
    'use strict';

    var config = window.yayrevNewReviewConfig || {};
    var i18n = config.i18n || {};
    var MIN_CHARS = config.minChars || 2;
    var DEBOUNCE_MS = config.debounceMs || 300;

    /** Trailing-edge debounce - only vanilla dependency this file needs. */
    function debounce(fn, wait) {
        var timer = null;
        return function () {
            var context = this;
            var args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () {
                fn.apply(context, args);
            }, wait);
        };
    }

    function ProductPicker(root) {
        this.root = root;
        this.field = root.querySelector('.yayrev-product-picker__field');
        this.input = root.querySelector('.yayrev-product-picker__input');
        this.list = root.querySelector('.yayrev-product-picker__list');
        this.status = root.querySelector('.yayrev-product-picker__status');
        this.selectedBox = root.querySelector('.yayrev-product-picker__selected');

        if (!this.input || !this.list) {
            return;
        }

        this.results = [];
        this.activeIndex = -1;
        this.abortController = null;
        this.requestSeq = 0;

        this.debouncedSearch = debounce(this.search.bind(this), DEBOUNCE_MS);
        this.bindEvents();
        this.setStatus(i18n.hint || '');
    }

    ProductPicker.prototype.bindEvents = function () {
        this.input.addEventListener('input', this.onInput.bind(this));
        this.input.addEventListener('keydown', this.onKeydown.bind(this));
        this.input.addEventListener('blur', this.onBlur.bind(this));
        document.addEventListener('click', this.onDocumentClick.bind(this));

        // Also fired by new-review-page.js on a stale/failed product - single
        // reset path for both that and our own clearSelection() below.
        document.addEventListener('yayrev:product-cleared', this.resetUI.bind(this));
    };

    ProductPicker.prototype.onInput = function () {
        var term = this.input.value.trim();

        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }

        if (term.length < MIN_CHARS) {
            this.closeList();
            this.setStatus(i18n.hint || '');
            return;
        }

        this.setStatus(i18n.searching || '');
        this.debouncedSearch(term);
    };

    ProductPicker.prototype.search = function (term) {
        if (!config.searchUrl) {
            return;
        }

        var hasAbort = typeof AbortController !== 'undefined';
        this.abortController = hasAbort ? new AbortController() : null;

        this.requestSeq += 1;
        var requestId = this.requestSeq;

        // rest_url() already carries '?rest_route=' on plain-permalink sites, so
        // append with the right separator instead of assuming a bare path.
        var url = config.searchUrl + (config.searchUrl.indexOf('?') === -1 ? '?' : '&') + 'term=' + encodeURIComponent(term) + '&limit=20';
        var self = this;

        fetch(url, hasAbort ? { signal: this.abortController.signal } : {})
            .then(function (response) {
                if (response.status === 429) {
                    return { rateLimited: true };
                }
                if (!response.ok) {
                    throw new Error('yayrev product search failed: ' + response.status);
                }
                return response.json();
            })
            .then(function (payload) {
                // Guard against stale responses even on browsers without AbortController.
                if (requestId !== self.requestSeq) {
                    return;
                }
                if (payload && payload.rateLimited) {
                    self.showError(i18n.rateLimited || i18n.error);
                    return;
                }
                self.renderResults((payload && payload.data) || []);
            })
            .catch(function (error) {
                if (requestId !== self.requestSeq) {
                    return;
                }
                if (error && error.name === 'AbortError') {
                    return;
                }
                self.showError(i18n.error);
            });
    };

    ProductPicker.prototype.renderResults = function (products) {
        this.results = products;
        this.activeIndex = -1;
        this.list.innerHTML = '';

        if (!products.length) {
            this.closeList();
            this.setStatus(i18n.noResults || '');
            return;
        }

        var self = this;
        products.forEach(function (product, index) {
            var item = document.createElement('li');
            item.id = 'yayrev-product-option-' + index;
            item.className = 'yayrev-product-picker__option';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');

            if (product.image) {
                var thumb = document.createElement('img');
                thumb.src = product.image;
                thumb.alt = '';
                thumb.className = 'yayrev-product-picker__thumb';
                item.appendChild(thumb);
            }

            var name = document.createElement('span');
            name.className = 'yayrev-product-picker__name';
            name.textContent = product.name || '';
            item.appendChild(name);

            // mousedown (not click) fires before the input's blur handler closes the list.
            item.addEventListener('mousedown', function (e) {
                e.preventDefault();
                self.select(product);
            });

            self.list.appendChild(item);
        });

        this.openList();
        this.setStatus(products.length + ' ' + (i18n.selectProduct || ''));
    };

    ProductPicker.prototype.showError = function (message) {
        this.list.innerHTML = '';
        this.closeList();
        this.setStatus(message || i18n.error || '');
    };

    ProductPicker.prototype.openList = function () {
        this.list.hidden = false;
        if (this.field) {
            this.field.setAttribute('aria-expanded', 'true');
        }
    };

    ProductPicker.prototype.closeList = function () {
        this.list.hidden = true;
        this.activeIndex = -1;
        this.input.removeAttribute('aria-activedescendant');
        if (this.field) {
            this.field.setAttribute('aria-expanded', 'false');
        }
    };

    ProductPicker.prototype.onKeydown = function (e) {
        if (this.list.hidden && e.key !== 'Enter') {
            return;
        }

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                this.moveActive(1);
                break;
            case 'ArrowUp':
                e.preventDefault();
                this.moveActive(-1);
                break;
            case 'Enter':
                if (this.activeIndex >= 0 && this.results[this.activeIndex]) {
                    e.preventDefault();
                    this.select(this.results[this.activeIndex]);
                }
                break;
            case 'Escape':
                this.closeList();
                break;
            default:
                break;
        }
    };

    ProductPicker.prototype.moveActive = function (delta) {
        if (!this.results.length) {
            return;
        }

        var next = this.activeIndex + delta;
        if (next < 0) {
            next = this.results.length - 1;
        }
        if (next >= this.results.length) {
            next = 0;
        }
        this.activeIndex = next;

        var items = this.list.querySelectorAll('.yayrev-product-picker__option');
        items.forEach(function (item, index) {
            item.classList.toggle('is-active', index === next);
            item.setAttribute('aria-selected', index === next ? 'true' : 'false');
        });

        this.input.setAttribute('aria-activedescendant', 'yayrev-product-option-' + next);
    };

    ProductPicker.prototype.onBlur = function () {
        // Delay so a mousedown-selected option (which already called preventDefault) still fires.
        var self = this;
        setTimeout(function () {
            self.closeList();
        }, 150);
    };

    ProductPicker.prototype.onDocumentClick = function (e) {
        if (!this.root.contains(e.target)) {
            this.closeList();
        }
    };

    ProductPicker.prototype.select = function (product) {
        this.closeList();
        this.input.value = '';
        this.showSelected(product);

        document.dispatchEvent(new CustomEvent('yayrev:product-selected', {
            detail: { productId: product.id, name: product.name },
        }));
    };

    ProductPicker.prototype.showSelected = function (product) {
        if (!this.selectedBox) {
            return;
        }

        this.selectedBox.innerHTML = '';
        this.selectedBox.hidden = false;
        this.root.classList.add('is-selected');

        var name = document.createElement('span');
        name.className = 'yayrev-product-picker__selected-name';
        name.textContent = product.name || '';

        var changeBtn = document.createElement('button');
        changeBtn.type = 'button';
        changeBtn.className = 'yayrev-product-picker__change';
        changeBtn.textContent = i18n.changeProduct || 'Change product';

        var self = this;
        changeBtn.addEventListener('click', function () {
            self.clearSelection();
        });

        this.selectedBox.appendChild(name);
        this.selectedBox.appendChild(changeBtn);
    };

    /** DOM-only reset, no event dispatch - safe to call from the 'yayrev:product-cleared'
     *  listener itself without recursing back into clearSelection(). */
    ProductPicker.prototype.resetUI = function () {
        if (this.selectedBox) {
            this.selectedBox.hidden = true;
            this.selectedBox.innerHTML = '';
        }
        this.root.classList.remove('is-selected');
        this.input.value = '';
        this.closeList();
        this.setStatus(i18n.hint || '');
        this.input.focus();
    };

    /** User-initiated clear ("Change product"). Dispatches rather than calling
     *  resetUI() directly, so new-review-page.js also drops the rendered form. */
    ProductPicker.prototype.clearSelection = function () {
        document.dispatchEvent(new CustomEvent('yayrev:product-cleared'));
    };

    ProductPicker.prototype.setStatus = function (message) {
        if (this.status) {
            this.status.textContent = message || '';
        }
    };

    function initPickers() {
        var mounts = document.querySelectorAll('[data-yayrev-product-picker]');
        mounts.forEach(function (mount) {
            if (!mount.__productPicker) {
                mount.__productPicker = new ProductPicker(mount);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPickers);
    } else {
        initPickers();
    }

    window.YayRevProductPicker = ProductPicker;
})();
