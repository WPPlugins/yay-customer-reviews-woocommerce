/**
 * YayRev Rating Selector Component
 *
 * Reusable rating input with progressive, single, and dropdown display modes.
 * Progressive: fill icons 1→N on hover/select
 * Single: show only selected option after click
 * Dropdown: native <select> synced to hidden input
 *
 * @package YayReviews
 */

/**
 * @typedef {Object} RatingChangeDetail
 * @property {number} value - The selected rating value (1-N)
 * @property {string} label - The label associated with the rating value
 */

/**
 * Rating selector component for interactive rating input
 * @class
 */
class YayRevRatingSelector {
    /**
     * Create a rating selector instance
     * @param {HTMLElement} container - The .yayrev-rating-input container element
     */
    constructor(container) {
        this.container = container;
        this.displayMode = container.dataset.displayMode || 'progressive';
        this.showLabel = container.dataset.showLabel === 'true';
        this.hiddenInput = container.querySelector('input[type="hidden"]');
        this.labelEl = container.nextElementSibling?.classList.contains('yayrev-rating-input__selected-label')
            ? container.nextElementSibling : null;
        this.changeBtn = container.querySelector('.yayrev-rating-input__change');
        this.options = container.querySelectorAll('.yayrev-rating-input__option');
        this.selectedValue = 0;
        this._listeners = [];

        this._init();
    }

    _init() {
        if (this.displayMode === 'dropdown') {
            this._initDropdown();
            return;
        }

        this.options.forEach(btn => {
            btn.addEventListener('click', () => this._select(btn));
            btn.addEventListener('keydown', (e) => this._handleKeydown(e, btn));
            if (this.displayMode === 'progressive') {
                btn.addEventListener('mouseenter', () => this._hover(btn));
            }
        });

        if (this.displayMode === 'progressive') {
            this.container.addEventListener('mouseleave', () => this._resetHover());
        }

        if (this.changeBtn) {
            this.changeBtn.addEventListener('click', () => this._showAllOptions());
        }
    }

    _initDropdown() {
        this._trigger = this.container.querySelector('.yayrev-rating-input__trigger');
        this._optionsList = this.container.querySelector('.yayrev-rating-input__options');
        this._dropdownItems = this.container.querySelectorAll('.yayrev-rating-input__dropdown-item');

        if (!this._trigger || !this._optionsList) return;

        this._trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            this._toggleDropdown();
        });

        this._trigger.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this._toggleDropdown();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                this._openDropdown();
                this._dropdownItems[0]?.focus();
            } else if (e.key === 'Escape') {
                this._closeDropdown();
            }
        });

        this._dropdownItems.forEach((item, idx) => {
            item.addEventListener('click', () => this._selectDropdownItem(item));
            item.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this._selectDropdownItem(item);
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    this._dropdownItems[idx + 1]?.focus();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (idx > 0) this._dropdownItems[idx - 1]?.focus();
                    else this._trigger?.focus();
                } else if (e.key === 'Escape') {
                    this._closeDropdown();
                    this._trigger?.focus();
                }
            });
        });

        // Close on outside click
        this._outsideClickHandler = (e) => {
            if (!this.container.contains(e.target)) this._closeDropdown();
        };
        document.addEventListener('click', this._outsideClickHandler);
    }

    _toggleDropdown() {
        this._trigger.getAttribute('aria-expanded') === 'true'
            ? this._closeDropdown()
            : this._openDropdown();
    }

    _openDropdown() {
        this._trigger.setAttribute('aria-expanded', 'true');
        this._optionsList.setAttribute('aria-expanded', 'true');
    }

    _closeDropdown() {
        this._trigger?.setAttribute('aria-expanded', 'false');
        this._optionsList?.setAttribute('aria-expanded', 'false');
    }

    _selectDropdownItem(item) {
        const value = parseInt(item.dataset.value, 10) || 0;
        if (!value) return;

        this.selectedValue = value;
        if (this.hiddenInput) this.hiddenInput.value = value;

        // Update aria-selected
        this._dropdownItems.forEach(i => i.setAttribute('aria-selected', i === item ? 'true' : 'false'));

        // Mirror selected option content into trigger
        const triggerValue = this._trigger.querySelector('.yayrev-rating-input__trigger-value');
        if (triggerValue) {
            triggerValue.innerHTML = item.innerHTML;
        }

        this._closeDropdown();
        this._trigger?.focus();

        const label = item.querySelector('.yayrev-rating-input__option-label')?.textContent?.trim()
            || item.getAttribute('aria-label') || '';
        this._emit('change', { value, label });
    }

    _select(btn) {
        const value = parseInt(btn.dataset.value, 10);
        this.selectedValue = value;
        this.hiddenInput.value = value;

        this.options.forEach(b => {
            b.setAttribute('aria-checked', b === btn ? 'true' : 'false');
            b.setAttribute('tabindex', b === btn ? '0' : '-1');
        });

        if (this.displayMode === 'single') {
            this.container.classList.add('yayrev-rating-input--has-selection');
            if (this.changeBtn) this.changeBtn.style.display = '';
        } else {
            this._updateProgressiveFill(value);
        }

        this._updateLabel(btn);
        this._emit('change', { value, label: btn.dataset.label });
    }

    _hover(btn) {
        if (this.displayMode !== 'progressive') return;
        this._updateProgressiveFill(parseInt(btn.dataset.value, 10));
    }

    _resetHover() {
        if (this.displayMode !== 'progressive') return;
        this._updateProgressiveFill(this.selectedValue);
    }

    _updateProgressiveFill(upTo) {
        this.options.forEach(b => {
            const v = parseInt(b.dataset.value, 10);
            b.classList.toggle('yayrev-rating-input__option--filled', v <= upTo);
        });
    }

    _updateLabel(btn) {
        if (this.labelEl && this.showLabel) {
            this.labelEl.textContent = btn.dataset.label || '';
        }
    }

    _showAllOptions() {
        this.container.classList.remove('yayrev-rating-input--has-selection');
        if (this.changeBtn) this.changeBtn.style.display = 'none';
    }

    _handleKeydown(e, btn) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            this._select(btn);
        } else if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
            e.preventDefault();
            this._focusNext(btn, 1);
        } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
            e.preventDefault();
            this._focusNext(btn, -1);
        }
    }

    _focusNext(current, direction) {
        const idx = Array.from(this.options).indexOf(current);
        const nextIdx = (idx + direction + this.options.length) % this.options.length;
        this.options[nextIdx].focus();
    }

    _emit(event, detail) {
        this.container.dispatchEvent(new CustomEvent(`rating:${event}`, { detail, bubbles: true }));
        this._listeners.filter(l => l.event === event).forEach(l => l.fn(detail));
    }

    // Public API

    /**
     * Get the currently selected rating value
     * @returns {number} The selected value (0 if none selected)
     */
    getValue() {
        return this.selectedValue;
    }

    /**
     * Programmatically set the rating value
     * @param {number} value - The rating value to select (1-N)
     */
    setValue(value) {
        if (this.displayMode === 'dropdown') {
            const item = this.container.querySelector(`.yayrev-rating-input__dropdown-item[data-value="${value}"]`);
            if (item) this._selectDropdownItem(item);
            return;
        }
        const btn = this.container.querySelector(`[data-value="${value}"]`);
        if (btn) this._select(btn);
    }

    /**
     * Subscribe to rating events
     * @param {string} event - Event name ('change')
     * @param {function(RatingChangeDetail): void} fn - Callback function
     * @returns {function(): void} Unsubscribe function
     * @example
     * const unsubscribe = selector.on('change', ({ value, label }) => {
     *     console.log(`Selected: ${value} - ${label}`);
     * });
     * // Later: unsubscribe();
     */
    on(event, fn) {
        this._listeners.push({ event, fn });
        return () => { this._listeners = this._listeners.filter(l => l.fn !== fn); };
    }

    /**
     * Clean up the component (removes event listener references)
     */
    destroy() {
        this._listeners = [];
        if (this._outsideClickHandler) {
            document.removeEventListener('click', this._outsideClickHandler);
        }
    }
}

// Export for module systems or attach to window
if (typeof module !== 'undefined' && module.exports) {
    module.exports = YayRevRatingSelector;
} else if (typeof window !== 'undefined') {
    window.YayRevRatingSelector = YayRevRatingSelector;
}
