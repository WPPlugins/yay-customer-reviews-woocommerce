/**
 * YayRev Rating Selector Component
 *
 * Reusable rating input with progressive/single display modes.
 * Progressive: fill icons 1→N on hover/select
 * Single: show only selected option after click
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
    }
}

// Export for module systems or attach to window
if (typeof module !== 'undefined' && module.exports) {
    module.exports = YayRevRatingSelector;
} else if (typeof window !== 'undefined') {
    window.YayRevRatingSelector = YayRevRatingSelector;
}
