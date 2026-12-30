/**
 * Review Slider - Navigation for slider layout on product page
 * Premium feature for YayReviews
 */
(function ($) {
  'use strict';

  const DEFAULT_SCROLL_AMOUNT = 336; // Fallback: card width (320px) + gap (16px)
  const GAP = 16;
  // #reviews only: the All Reviews widget also uses .yayrev-layout-slider.
  const CONTAINER = '.yayrev-reviews.yayrev-layout-slider';

  /**
   * Calculate scroll amount based on actual card width
   * @param {HTMLElement} slider The slider container
   * @returns {number} Scroll amount in pixels
   */
  function getScrollAmount(slider) {
    const card = slider.querySelector('.comment');
    return card ? card.offsetWidth + GAP : DEFAULT_SCROLL_AMOUNT;
  }

  /**
   * Initialize slider navigation.
   *
   * The arrows float over the two ends of the list, so the list is wrapped
   * once in .yayrev-slider-wrap (position: relative). The wrap survives AJAX
   * refreshes because only the list inside it is replaced.
   *
   * @param {HTMLElement} slider The slider container
   */
  function initSliderNav(slider) {
    if (!slider || slider.dataset.sliderInit) return;
    slider.dataset.sliderInit = 'true';

    let wrap = slider.parentNode;
    if (!wrap.classList.contains('yayrev-slider-wrap')) {
      wrap = document.createElement('div');
      wrap.className = 'yayrev-slider-wrap';
      slider.parentNode.insertBefore(wrap, slider);
      wrap.appendChild(slider);
    }

    // Create navigation
    const nav = document.createElement('div');
    nav.className = 'yayrev-slider-nav';
    nav.innerHTML = `
      <button type="button" class="yayrev-slider-prev" aria-label="Previous reviews">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="m15 18-6-6 6-6"/>
        </svg>
      </button>
      <button type="button" class="yayrev-slider-next" aria-label="Next reviews">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="m9 18 6-6-6-6"/>
        </svg>
      </button>
    `;

    wrap.insertBefore(nav, slider);

    const prevBtn = nav.querySelector('.yayrev-slider-prev');
    const nextBtn = nav.querySelector('.yayrev-slider-next');

    // Hide an arrow at its end, as the All Reviews widget does.
    function updateButtons() {
      const maxScroll = Math.round(slider.scrollWidth - slider.clientWidth);
      const left = Math.round(slider.scrollLeft);
      prevBtn.classList.toggle('is-hidden', left <= 0);
      nextBtn.classList.toggle('is-hidden', left >= maxScroll - 1);
    }

    // Navigation handlers
    prevBtn.addEventListener('click', function () {
      slider.scrollBy({ left: -getScrollAmount(slider), behavior: 'smooth' });
    });

    nextBtn.addEventListener('click', function () {
      slider.scrollBy({ left: getScrollAmount(slider), behavior: 'smooth' });
    });

    // Mouse drag on desktop (touch already swipes natively)
    if (window.YayRevSliderDrag) {
      window.YayRevSliderDrag.attach(slider);
    }

    // Initial state
    updateButtons();

    // On the wrap, which outlives the list, so reinit can detach it
    wrap._resizeHandler = updateButtons;
    slider.addEventListener('scroll', updateButtons, { passive: true });
    window.addEventListener('resize', updateButtons);

    // The list is 0px wide inside a closed Reviews tab, so recheck once it gets a size.
    if (window.ResizeObserver) {
      wrap._resizeObserver = new ResizeObserver(updateButtons);
      wrap._resizeObserver.observe(slider);
    }
  }

  /**
   * Initialize all sliders on page
   */
  function initAllSliders() {
    const sliders = document.querySelectorAll(CONTAINER + ' .commentlist');
    sliders.forEach(initSliderNav);
  }

  /**
   * Re-initialize slider after AJAX content refresh
   * Called when reviews content is replaced
   */
  function reinitSlider() {
    const container = document.querySelector(CONTAINER);
    if (!container) return;

    const existingNav = container.querySelector('.yayrev-slider-nav');
    if (existingNav) existingNav.remove();

    // The replaced list took its scroll listener with it, but not the window one.
    const wrap = container.querySelector('.yayrev-slider-wrap');
    if (wrap && wrap._resizeHandler) {
      window.removeEventListener('resize', wrap._resizeHandler);
      delete wrap._resizeHandler;
    }
    if (wrap && wrap._resizeObserver) {
      wrap._resizeObserver.disconnect();
      delete wrap._resizeObserver;
    }

    const slider = container.querySelector('.commentlist');
    if (!slider) return;

    // A new page starts from its first review, not where the last one was left.
    slider.scrollLeft = 0;

    delete slider.dataset.sliderInit;
    initSliderNav(slider);
  }

  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAllSliders);
  } else {
    initAllSliders();
  }

  // Expose for AJAX refresh
  window.YayRevReviewSlider = {
    init: initAllSliders,
    reinit: reinitSlider
  };
})(jQuery);
