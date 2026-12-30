/**
 * YayReviews Happy Customers Widget
 * AJAX filtering for the combined product + store reviews widget:
 * type tabs, distribution-bar rating filter, expandable search, sort.
 *
 * @package YayReviews
 */
(function () {
  'use strict';

  if (typeof window.yayrevHappyCustomersConfig === 'undefined') {
    return;
  }

  const config = window.yayrevHappyCustomersConfig;
  const API_URL = config.ajaxUrl;
  const NONCE = config.nonce;
  const i18n = config.i18n;

  class HappyCustomersWidget {
    constructor(container) {
      this.container = container;
      this.widgetConfig = JSON.parse(container.dataset.config || '{}');
      // No merged view: widgets allowing both types default to the Product tab
      this.defaultType = this.widgetConfig.review_types === 'all' || !this.widgetConfig.review_types
        ? 'product'
        : this.widgetConfig.review_types;
      this.currentPage = config.initialState?.page || 1;
      this.currentType = config.initialState?.type || this.defaultType;
      this.currentRating = config.initialState?.rating || 0;
      this.requestSeq = 0;
      this.abortController = null;

      this.elements = {
        content: container.querySelector('.yayrev-widget__content'),
        reviews: container.querySelector('.yayrev-widget__reviews'),
        loading: container.querySelector('.yayrev-widget__loading'),
        count: container.querySelector('.yayrev-widget__count'),
        search: container.querySelector('.yayrev-hc__search-input'),
        searchWrap: container.querySelector('.yayrev-hc__search'),
        searchToggle: container.querySelector('.yayrev-hc__search-toggle'),
        sort: container.querySelector('.yayrev-hc__sort select'),
        tabs: Array.from(container.querySelectorAll('.yayrev-hc__tab')),
      };

      this.init();
    }

    init() {
      this.bindEvents();
      this.syncBarState();
    }

    bindEvents() {
      if (this.elements.search) {
        this.elements.search.addEventListener('input', this.debounce(() => this.onFilterChange(), 300));
        this.elements.search.addEventListener('keydown', (e) => {
          if (e.key === 'Escape') {
            this.closeSearch(true);
          }
        });
      }

      if (this.elements.searchToggle) {
        this.elements.searchToggle.addEventListener('click', () => this.toggleSearch());
      }

      if (this.elements.sort) {
        this.elements.sort.addEventListener('change', () => this.onFilterChange());
      }

      this.elements.tabs.forEach((tab) => {
        tab.addEventListener('click', () => this.onTabClick(tab));
      });

      this.container.addEventListener('click', (e) => {
        // Bars live inside the summary, which is replaced per tab switch — delegate
        const bar = e.target.closest('.yayrev-hc__bar');
        if (bar) {
          this.onBarClick(bar);
          return;
        }

        const btn = e.target.closest('.yayrev-widget__page-btn');
        if (btn && !btn.disabled) {
          const page = parseInt(btn.dataset.page, 10);
          if (!isNaN(page)) {
            this.currentPage = page;
            this.fetchReviews();
            this.updateURL();
            this.scrollToTop();
          }
        }

        const clearBtn = e.target.closest('.yayrev-widget__clear-filters');
        if (clearBtn) {
          this.clearFilters();
        }
      });
    }

    onTabClick(tab) {
      const type = tab.dataset.type || this.defaultType;
      if (type === this.currentType) return;

      this.currentType = type;
      this.elements.tabs.forEach((t) => {
        const active = t === tab;
        t.classList.toggle('yayrev-hc__tab--active', active);
        t.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      this.onFilterChange();
    }

    onBarClick(bar) {
      // An exact-rating widget shows one rating; its bars are static.
      if (this.widgetConfig.rating_mode === 'exact') return;
      const rating = parseInt(bar.dataset.rating, 10) || 0;
      // Clicking the active bar clears the rating filter
      this.currentRating = rating === this.currentRating ? 0 : rating;
      this.syncBarState();
      this.onFilterChange();
    }

    syncBarState() {
      this.container.querySelectorAll('.yayrev-hc__bar').forEach((bar) => {
        const active = parseInt(bar.dataset.rating, 10) === this.currentRating;
        // Shared active style lives on .yayrev-rating-bar--active (rating-bars.css).
        bar.classList.toggle('yayrev-rating-bar--active', active);
        bar.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
    }

    toggleSearch() {
      const wrap = this.elements.searchWrap;
      if (!wrap) return;
      if (wrap.classList.contains('yayrev-hc__search--open')) {
        this.closeSearch(true);
      } else {
        wrap.classList.add('yayrev-hc__search--open');
        this.elements.searchToggle?.setAttribute('aria-expanded', 'true');
        this.elements.search?.focus();
      }
    }

    closeSearch(clear) {
      const wrap = this.elements.searchWrap;
      if (!wrap) return;
      wrap.classList.remove('yayrev-hc__search--open');
      this.elements.searchToggle?.setAttribute('aria-expanded', 'false');
      if (clear && this.elements.search && this.elements.search.value !== '') {
        this.elements.search.value = '';
        this.onFilterChange();
      }
    }

    onFilterChange() {
      this.currentPage = 1;
      this.fetchReviews();
      this.updateURL();
    }

    getFilterState() {
      return {
        page: this.currentPage,
        per_page: this.widgetConfig.per_page || 10,
        type: this.currentType,
        min_rating: this.widgetConfig.min_rating || 0,
        rating_mode: this.widgetConfig.rating_mode || 'min',
        rating: this.currentRating,
        search: this.elements.search?.value || '',
        sort: this.elements.sort?.value || this.widgetConfig.sort_default || 'date',
        show_author: this.widgetConfig.show_author !== false,
        show_date: this.widgetConfig.show_date !== false,
        show_verified: this.widgetConfig.show_verified !== false,
        show_badges: this.widgetConfig.show_badges !== false,
        show_media: this.widgetConfig.show_media !== false,
        show_votes: this.widgetConfig.show_votes !== false,
        show_topics: this.widgetConfig.show_topics !== false,
        // Related reviews button - re-sent so load more / filters keep it
        // Resolved server-side (config.related) - never the raw attribute strings
        show_related: this.widgetConfig.related?.show === true,
        related_count: this.widgetConfig.related?.count ?? '',
        related_signals: this.widgetConfig.related?.signals ?? '',
        show_replies: !!this.widgetConfig.show_replies,
      };
    }

    async fetchReviews() {
      if (this.abortController) this.abortController.abort();

      // Generation token: only the latest request may render or clear the spinner
      const seq = ++this.requestSeq;
      this.abortController = new AbortController();
      this.showLoading();

      const state = this.getFilterState();

      try {
        const response = await fetch(API_URL, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': NONCE },
          body: JSON.stringify(state),
          signal: this.abortController.signal,
        });

        if (seq !== this.requestSeq) return;
        if (!response.ok) throw new Error('Network error');
        const data = await response.json();
        if (seq !== this.requestSeq) return;

        if (data.success) {
          this.renderReviews(data.data);
        } else {
          this.showError();
        }
      } catch (err) {
        if (err.name !== 'AbortError' && seq === this.requestSeq) this.showError();
      } finally {
        if (seq === this.requestSeq) this.hideLoading();
      }
    }

    renderReviews(data) {
      const reviewsEl = this.elements.reviews;
      const countEl = this.elements.count;

      if (reviewsEl) reviewsEl.innerHTML = data.html || '';
      if (countEl) {
        const n = data.total || 0;
        countEl.textContent = String(n);
      }

      this.updateTabCounts(data.type_counts);

      // Replace pagination
      const existingPagination = this.container.querySelector('.yayrev-widget__pagination');
      if (existingPagination) existingPagination.remove();

      if (data.pagination_html) {
        const tmp = document.createElement('div');
        tmp.innerHTML = data.pagination_html;
        this.elements.content?.appendChild(tmp.firstElementChild);
      }

      // Notify vote/lightbox scripts that review DOM was replaced
      document.dispatchEvent(new CustomEvent('yayrev:reviews_updated'));
      document.dispatchEvent(new CustomEvent('yayrev:store_reviews_updated'));
    }

    updateTabCounts(counts) {
      if (!counts) return;
      this.elements.tabs.forEach((tab) => {
        const countEl = tab.querySelector('.yayrev-hc__tab-count');
        const value = counts[tab.dataset.type];
        if (countEl && typeof value === 'number') {
          countEl.textContent = `(${value})`;
          countEl.hidden = false;
        }
      });
    }

    showLoading() {
      if (this.elements.loading) this.elements.loading.style.display = 'flex';
      if (this.elements.reviews) this.elements.reviews.style.opacity = '0.4';
    }

    hideLoading() {
      if (this.elements.loading) this.elements.loading.style.display = 'none';
      if (this.elements.reviews) this.elements.reviews.style.opacity = '1';
    }

    showError() {
      if (this.elements.reviews) {
        this.elements.reviews.innerHTML = `<div class="yayrev-widget__error"><p>${i18n.error}</p><button class="yayrev-widget__retry">${i18n.retry}</button></div>`;
        this.elements.reviews.querySelector('.yayrev-widget__retry')?.addEventListener('click', () => this.fetchReviews());
      }
    }

    clearFilters() {
      if (this.elements.search) this.elements.search.value = '';
      if (this.elements.sort) this.elements.sort.value = this.widgetConfig.sort_default || 'date';
      this.currentType = this.defaultType;
      this.currentRating = 0;
      this.currentPage = 1;
      this.elements.tabs.forEach((t) => {
        const active = t.dataset.type === this.currentType;
        t.classList.toggle('yayrev-hc__tab--active', active);
        t.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      this.syncBarState();
      this.closeSearch(false);
      this.fetchReviews();
      this.updateURL();
    }

    updateURL() {
      const state = this.getFilterState();
      const url = new URL(window.location.href);
      const paramMap = { type: 'yayrev_type', rating: 'yayrev_stars', search: 'yayrev_search', sort: 'yayrev_sort' };

      Object.entries(paramMap).forEach(([key, param]) => {
        const val = state[key];
        const isDefault = key === 'type' ? val === this.defaultType : (!val || val === '0' || val === 0 || val === 'date' || val === '');
        if (isDefault) {
          url.searchParams.delete(param);
        } else {
          url.searchParams.set(param, String(val));
        }
      });

      if (this.currentPage > 1) {
        url.searchParams.set('yayrev_page', String(this.currentPage));
      } else {
        url.searchParams.delete('yayrev_page');
      }

      window.history.replaceState(null, '', url.toString());
    }

    scrollToTop() {
      this.container.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    debounce(fn, delay) {
      let timer;
      return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), delay);
      };
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.yayrev-happy-customers-widget').forEach((el) => new HappyCustomersWidget(el));
  });
})();
