/**
 * YayReviews All Reviews Widget
 *
 * @package YayReviews
 */
(function () {
  'use strict';

  // Check for config
  if (typeof window.yayrevWidgetConfig === 'undefined') {
    console.warn('YayReviews: Widget config not found');
    return;
  }

  const config = window.yayrevWidgetConfig;
  const API_URL = config.ajaxUrl;
  const NONCE = config.nonce;
  const i18n = config.i18n;

  /**
   * Widget Controller Class
   */
  class AllReviewsWidget {
    constructor(container) {
      this.container = container;
      this.config = JSON.parse(container.dataset.config || '{}');
      // Use server-rendered initial state for current page (no AJAX needed on load)
      this.currentPage = config.initialState?.page || 1;
      this.isLoading = false;
      this.abortController = null;

      this.elements = {
        content: container.querySelector('.yayrev-widget__content'),
        reviews: container.querySelector('.yayrev-widget__reviews'),
        pagination: container.querySelector('.yayrev-widget__pagination'),
        loading: container.querySelector('.yayrev-widget__loading'),
        count: container.querySelector('.yayrev-widget__count'),
        search: container.querySelector('#yayrev-search'),
        product: container.querySelector('#yayrev-product'),
        rating: container.querySelector('#yayrev-rating'),
        verified: container.querySelector('#yayrev-verified'),
        media: container.querySelector('#yayrev-media'),
        sort: container.querySelector('#yayrev-sort'),
      };

      this.init();
    }

    init() {
      this.bindEvents();
      this.initProductSearch();
      this.restoreFromURL();
    }

    bindEvents() {
      // Search input (debounced)
      if (this.elements.search) {
        this.elements.search.addEventListener(
          'input',
          this.debounce(() => this.onFilterChange(), 300)
        );
      }

      // Select filters
      ['product', 'rating', 'sort'].forEach((key) => {
        if (this.elements[key]) {
          this.elements[key].addEventListener('change', () =>
            this.onFilterChange()
          );
        }
      });

      // Checkbox filters
      ['verified', 'media'].forEach((key) => {
        if (this.elements[key]) {
          this.elements[key].addEventListener('change', () =>
            this.onFilterChange()
          );
        }
      });

      // Pagination (delegated)
      this.container.addEventListener('click', (e) => {
        const pageBtn = e.target.closest('[data-page]');
        if (pageBtn && !pageBtn.disabled) {
          e.preventDefault();
          this.goToPage(parseInt(pageBtn.dataset.page, 10));
        }
      });

      // Clear filters button
      this.container.addEventListener('click', (e) => {
        if (e.target.closest('.yayrev-widget__clear-filters')) {
          this.clearFilters();
        }
      });
    }

    /**
     * Initialize product search dropdown
     */
    initProductSearch() {
      const select = this.elements.product;
      if (!select) return;

      // Create search wrapper
      const wrapper = document.createElement('div');
      wrapper.className = 'yayrev-product-search';

      // Create search input
      const input = document.createElement('input');
      input.type = 'text';
      input.className = 'yayrev-product-search__input';
      input.placeholder = select.dataset.placeholder || i18n.searchProducts || 'Search products...';

      // Create dropdown list
      const dropdown = document.createElement('div');
      dropdown.className = 'yayrev-product-search__dropdown';

      // Create selected display
      const selected = document.createElement('div');
      selected.className = 'yayrev-product-search__selected';
      selected.style.display = 'none';

      wrapper.appendChild(input);
      wrapper.appendChild(selected);
      wrapper.appendChild(dropdown);

      // Replace select with search wrapper
      select.style.display = 'none';
      select.parentNode.insertBefore(wrapper, select.nextSibling);

      // Store references
      this.productSearch = { input, dropdown, selected, wrapper };

      // Track if initial products loaded
      this.initialProductsLoaded = false;

      // Bind events
      input.addEventListener(
        'input',
        this.debounce(() => this.searchProducts(input.value), 300)
      );

      input.addEventListener('focus', () => {
        // Load initial products on first focus
        if (!this.initialProductsLoaded && input.value.length === 0) {
          this.loadInitialProducts();
        } else if (input.value.length >= 2 || dropdown.children.length > 0) {
          dropdown.classList.add('yayrev-product-search__dropdown--open');
        }
      });

      // Close dropdown on outside click
      document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
          dropdown.classList.remove('yayrev-product-search__dropdown--open');
        }
      });

      // Handle selected clear
      selected.addEventListener('click', () => {
        this.clearProductSelection();
      });
    }

    /**
     * Load initial products on first focus
     */
    async loadInitialProducts() {
      const { dropdown } = this.productSearch;

      dropdown.innerHTML = `<div class="yayrev-product-search__loading">${i18n.loading || 'Loading...'}</div>`;
      dropdown.classList.add('yayrev-product-search__dropdown--open');

      try {
        const productsUrl = API_URL.replace('/all-reviews/filter', '/products/search');
        const response = await fetch(`${productsUrl}?term=&limit=10`, {
          headers: { 'X-WP-Nonce': NONCE },
        });

        const data = await response.json();

        if (data.success && data.data && data.data.length > 0) {
          dropdown.innerHTML = '';
          data.data.forEach((product) => {
            const item = document.createElement('div');
            item.className = 'yayrev-product-search__item';
            item.dataset.id = product.id;
            item.innerHTML = `
              ${product.image ? `<img src="${product.image}" alt="" class="yayrev-product-search__item-img">` : ''}
              <span class="yayrev-product-search__item-name">${this.escapeHtml(product.name)}</span>
            `;
            item.addEventListener('click', () => this.selectProduct(product));
            dropdown.appendChild(item);
          });

          // Add hint to search for more
          const hint = document.createElement('div');
          hint.className = 'yayrev-product-search__hint';
          hint.textContent = i18n.typeToSearch || 'Type to search more...';
          dropdown.appendChild(hint);
        } else {
          dropdown.innerHTML = `<div class="yayrev-product-search__hint">${i18n.typeToSearch || 'Type to search products...'}</div>`;
        }

        this.initialProductsLoaded = true;
      } catch (error) {
        console.error('Initial products load error:', error);
        dropdown.innerHTML = `<div class="yayrev-product-search__hint">${i18n.typeToSearch || 'Type to search products...'}</div>`;
      }
    }

    /**
     * Search products via API
     */
    async searchProducts(term) {
      const { dropdown } = this.productSearch;

      // If empty, reload initial products
      if (term.length === 0) {
        this.initialProductsLoaded = false;
        this.loadInitialProducts();
        return;
      }

      if (term.length < 2) {
        dropdown.innerHTML = `<div class="yayrev-product-search__hint">${i18n.typeToSearch || 'Type at least 2 characters...'}</div>`;
        dropdown.classList.add('yayrev-product-search__dropdown--open');
        return;
      }

      dropdown.innerHTML = `<div class="yayrev-product-search__loading">${i18n.searching || 'Searching...'}</div>`;
      dropdown.classList.add('yayrev-product-search__dropdown--open');

      try {
        const productsUrl = API_URL.replace('/all-reviews/filter', '/products/search');
        const response = await fetch(
          `${productsUrl}?term=${encodeURIComponent(term)}&limit=20`,
          {
            headers: { 'X-WP-Nonce': NONCE },
          }
        );

        const data = await response.json();

        if (data.success && data.data && data.data.length > 0) {
          dropdown.innerHTML = '';
          data.data.forEach((product) => {
            const item = document.createElement('div');
            item.className = 'yayrev-product-search__item';
            item.dataset.id = product.id;
            item.innerHTML = `
              ${product.image ? `<img src="${product.image}" alt="" class="yayrev-product-search__item-img">` : ''}
              <span class="yayrev-product-search__item-name">${this.escapeHtml(product.name)}</span>
            `;
            item.addEventListener('click', () => this.selectProduct(product));
            dropdown.appendChild(item);
          });
        } else {
          dropdown.innerHTML = `<div class="yayrev-product-search__empty">${i18n.noProducts || 'No products found'}</div>`;
        }
      } catch (error) {
        console.error('Product search error:', error);
        dropdown.innerHTML = `<div class="yayrev-product-search__error">${i18n.searchError || 'Search failed'}</div>`;
      }
    }

    /**
     * Select a product from search results
     */
    selectProduct(product) {
      const { input, dropdown, selected } = this.productSearch;
      const select = this.elements.product;

      // Update hidden select
      select.innerHTML = `<option value="">${select.dataset.placeholder || 'All products'}</option>`;
      const option = document.createElement('option');
      option.value = product.id;
      option.textContent = product.name;
      option.selected = true;
      select.appendChild(option);

      // Update UI
      input.style.display = 'none';
      selected.innerHTML = `
        <span class="yayrev-product-search__selected-name">${this.escapeHtml(product.name)}</span>
        <span class="yayrev-product-search__selected-clear">&times;</span>
      `;
      selected.style.display = 'flex';
      dropdown.classList.remove('yayrev-product-search__dropdown--open');

      // Trigger filter
      this.onFilterChange();
    }

    /**
     * Clear product selection
     */
    clearProductSelection() {
      const { input, dropdown, selected } = this.productSearch;
      const select = this.elements.product;

      // Reset select
      select.innerHTML = `<option value="">${select.dataset.placeholder || 'All products'}</option>`;
      select.value = '';

      // Reset UI
      input.value = '';
      input.style.display = 'block';
      selected.style.display = 'none';
      dropdown.innerHTML = '';

      // Trigger filter
      this.onFilterChange();
    }

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }

    /**
     * Handle filter changes
     */
    onFilterChange() {
      this.currentPage = 1;
      this.fetchReviews();
      this.updateURL();
    }

    /**
     * Go to specific page
     */
    goToPage(page) {
      if (page === this.currentPage || this.isLoading) return;

      this.currentPage = page;
      this.fetchReviews();
      this.updateURL();

      // Scroll to top of widget
      this.container.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /**
     * Get current filter values
     */
    getFilters() {
      return {
        page: this.currentPage,
        per_page: this.config.per_page || 10,
        min_rating: parseInt(
          this.elements.rating?.value || this.config.min_rating || 0,
          10
        ),
        product_id: this.elements.product?.value
          ? parseInt(this.elements.product.value, 10)
          : null,
        verified: this.elements.verified?.checked || null,
        has_media: this.elements.media?.checked || null,
        search: this.elements.search?.value?.trim() || '',
        sort: this.elements.sort?.value || this.config.sort_default || 'date',
        // Display control attributes from shortcode config
        show_product: this.config.show_product ?? true,
        show_author: this.config.show_author ?? true,
        show_date: this.config.show_date ?? true,
        show_verified: this.config.show_verified ?? true,
        show_badges: this.config.show_badges ?? true,
        show_media: this.config.show_media ?? true,
        show_topics: this.config.show_topics ?? true,
        // Related reviews button (Pro) - re-sent so load more / filters keep it
        // Resolved server-side (config.related) - never the raw attribute strings
        show_related: this.config.related?.show === true,
        related_count: this.config.related?.count ?? '',
        related_signals: this.config.related?.signals ?? '',
      };
    }

    /**
     * Fetch reviews from API
     */
    async fetchReviews() {
      // Cancel pending request
      if (this.abortController) {
        this.abortController.abort();
      }

      this.abortController = new AbortController();
      this.setLoading(true);

      const filters = this.getFilters();

      try {
        const response = await fetch(API_URL, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': NONCE,
          },
          body: JSON.stringify(filters),
          signal: this.abortController.signal,
        });

        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }

        const data = await response.json();

        if (data.success) {
          this.renderReviews(data.data);
        } else {
          this.showError(data.message || i18n.error);
        }
      } catch (error) {
        if (error.name !== 'AbortError') {
          console.error('Fetch error:', error);
          this.showError(i18n.error);
        }
      } finally {
        this.setLoading(false);
        this.abortController = null;
      }
    }

    /**
     * Render reviews response
     */
    renderReviews(data) {
      // Update reviews
      if (this.elements.reviews) {
        this.elements.reviews.innerHTML = data.html;

        // Reinitialize slider if present (premium feature)
        if (window.YayRevWidgetSlider && this.elements.reviews.classList.contains('yayrev-layout-slider')) {
          window.YayRevWidgetSlider.reinit(this.container);
        }
      }

      // Update pagination
      const existingPagination = this.container.querySelector(
        '.yayrev-widget__pagination'
      );
      if (data.pagination_html) {
        if (existingPagination) {
          existingPagination.outerHTML = data.pagination_html;
        } else if (this.elements.content) {
          this.elements.content.insertAdjacentHTML(
            'beforeend',
            data.pagination_html
          );
        }
      } else if (existingPagination) {
        existingPagination.remove();
      }

      // Update count
      if (this.elements.count) {
        const reviewWord = data.total === 1 ? 'review' : 'reviews';
        this.elements.count.innerHTML = `<strong>${data.total}</strong> ${reviewWord}`;
      }

      this.currentPage = data.current_page;

      // Notify other widgets (vote buttons, etc.) that DOM was replaced
      document.dispatchEvent(new CustomEvent('yayrev:reviews_updated'));
    }

    /**
     * Show loading state
     */
    setLoading(loading) {
      this.isLoading = loading;

      if (this.elements.loading) {
        this.elements.loading.style.display = loading ? 'flex' : 'none';
      }

      if (this.elements.reviews) {
        this.elements.reviews.style.opacity = loading ? '0.5' : '1';
        this.elements.reviews.style.pointerEvents = loading ? 'none' : 'auto';
      }

      // Disable filter inputs during loading (exclude pagination buttons - they get replaced by AJAX)
      const inputs = this.container.querySelectorAll('select, button:not(.yayrev-widget__page-btn)');
      inputs.forEach((input) => {
        if (!input.closest('.yayrev-widget__loading')) {
          input.disabled = loading;
        }
      });
    }

    /**
     * Show error message
     */
    showError(message) {
      if (this.elements.reviews) {
        // Use safe DOM manipulation to prevent XSS
        const errorDiv = document.createElement('div');
        errorDiv.className = 'yayrev-widget__error';

        const messageP = document.createElement('p');
        messageP.textContent = message; // textContent is XSS-safe

        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'yayrev-widget__retry';
        retryBtn.textContent = i18n.retry || 'Retry';
        retryBtn.addEventListener('click', () => this.fetchReviews());

        errorDiv.appendChild(messageP);
        errorDiv.appendChild(retryBtn);

        this.elements.reviews.innerHTML = '';
        this.elements.reviews.appendChild(errorDiv);
      }
    }

    /**
     * Clear all filters
     */
    clearFilters() {
      if (this.elements.search) this.elements.search.value = '';
      if (this.elements.product) this.elements.product.value = '';
      if (this.elements.rating) this.elements.rating.value = this.config.min_rating || '0';
      if (this.elements.verified) this.elements.verified.checked = false;
      if (this.elements.media) this.elements.media.checked = false;
      if (this.elements.sort)
        this.elements.sort.value = this.config.sort_default || 'date';

      // Clear product search UI
      if (this.productSearch) {
        this.productSearch.input.value = '';
        this.productSearch.input.style.display = 'block';
        this.productSearch.selected.style.display = 'none';
        this.productSearch.dropdown.innerHTML = '';
      }

      this.currentPage = 1;
      this.fetchReviews();
      this.updateURL();
    }

    /**
     * Update URL with current filters
     */
    updateURL() {
      const filters = this.getFilters();
      // Keep the page's own query params (plain permalinks: ?page_id=123) and
      // replace only this widget's keys - pathname alone would drop them.
      const params = new URLSearchParams(window.location.search);
      ['yayrev_page', 'yayrev_rating', 'yayrev_product', 'yayrev_verified', 'yayrev_media', 'yayrev_search', 'yayrev_sort']
        .forEach((key) => params.delete(key));

      if (filters.page > 1) params.set('yayrev_page', filters.page);
      if (filters.min_rating > 0)
        params.set('yayrev_rating', filters.min_rating);
      if (filters.product_id) params.set('yayrev_product', filters.product_id);
      if (filters.verified) params.set('yayrev_verified', '1');
      if (filters.has_media) params.set('yayrev_media', '1');
      if (filters.search) params.set('yayrev_search', filters.search);
      if (filters.sort !== 'date') params.set('yayrev_sort', filters.sort);

      const newURL = params.toString()
        ? `${window.location.pathname}?${params.toString()}`
        : window.location.pathname;

      window.history.replaceState({}, '', newURL);
    }

    /**
     * Restore filters from URL
     *
     * Note: Server already renders filtered content based on URL params.
     * This method only syncs UI elements that need JS initialization (e.g., product search).
     * No AJAX fetch needed on initial load.
     */
    restoreFromURL() {
      const params = new URLSearchParams(window.location.search);
      const product = params.get('yayrev_product');

      // Only product filter needs JS initialization (custom search dropdown)
      // Other filters (search, rating, verified, media, sort) are pre-populated by PHP
      if (product && this.elements.product && this.productSearch) {
        // Load product name for the custom search dropdown display
        this.loadProductForFilter(parseInt(product, 10));
      }
    }

    /**
     * Load product info for filter display
     *
     * @param {number} productId Product ID from URL
     */
    async loadProductForFilter(productId) {
      if (!productId || !this.productSearch) return;

      try {
        const productsUrl = API_URL.replace('/all-reviews/filter', '/products/search');
        const response = await fetch(`${productsUrl}?term=&product_id=${productId}`, {
          headers: { 'X-WP-Nonce': NONCE },
        });

        const data = await response.json();

        if (data.success && data.data && data.data.length > 0) {
          const product = data.data.find((p) => p.id === productId) || data.data[0];
          if (product) {
            // Update hidden select
            this.elements.product.value = product.id;

            // Update custom search UI
            const { input, selected } = this.productSearch;
            input.style.display = 'none';
            selected.innerHTML = `
              <span class="yayrev-product-search__selected-name">${this.escapeHtml(product.name)}</span>
              <span class="yayrev-product-search__selected-clear">&times;</span>
            `;
            selected.style.display = 'flex';
          }
        }
      } catch (error) {
        console.error('Failed to load product for filter:', error);
      }
    }

    /**
     * Debounce helper
     */
    debounce(func, wait) {
      let timeout;
      return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
      };
    }
  }

  /**
   * Initialize all widgets on page
   */
  function initWidgets() {
    const widgets = document.querySelectorAll('.yayrev-all-reviews-widget');
    widgets.forEach((container) => {
      if (!container.__widget) {
        container.__widget = new AllReviewsWidget(container);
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
  window.YayRevAllReviewsWidget = AllReviewsWidget;
})();
