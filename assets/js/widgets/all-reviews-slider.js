/**
 * All Reviews Widget - Slider Navigation
 * Premium feature for YayReviews
 *
 * @package YayReviews
 */
(function () {
  'use strict';

  const DEFAULT_SCROLL_AMOUNT = 336; // Fallback: card width (320px) + gap (16px)
  const GAP = 16;

  /**
   * Calculate scroll amount based on actual card width
   * @param {HTMLElement} slider The slider container
   * @returns {number} Scroll amount in pixels
   */
  function getScrollAmount(slider) {
    const card = slider.querySelector('.yayrev-widget-review');
    return card ? card.offsetWidth + GAP : DEFAULT_SCROLL_AMOUNT;
  }

  /**
   * Initialize slider navigation for a widget
   * @param {HTMLElement} slider The slider container element
   */
  function initSliderNav(slider) {
    if (!slider || slider.dataset.sliderInit) return;
    slider.dataset.sliderInit = 'true';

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

    // Insert before slider
    slider.parentNode.insertBefore(nav, slider);

    const prevBtn = nav.querySelector('.yayrev-slider-prev');
    const nextBtn = nav.querySelector('.yayrev-slider-next');

    // Update button disabled states
    function updateButtons() {
      const maxScroll = slider.scrollWidth - slider.clientWidth;
      prevBtn.disabled = Math.round(slider.scrollLeft) <= 0;
      nextBtn.disabled = Math.round(slider.scrollLeft) >= Math.round(maxScroll);
    }

    // Navigation click handlers
    prevBtn.addEventListener('click', function () {
      slider.scrollBy({ left: -getScrollAmount(slider), behavior: 'smooth' });
    });

    nextBtn.addEventListener('click', function () {
      slider.scrollBy({ left: getScrollAmount(slider), behavior: 'smooth' });
    });

    // Update on scroll
    slider.addEventListener('scroll', updateButtons);

    // Initial state
    updateButtons();

    // Store resize handler for cleanup
    slider._resizeHandler = updateButtons;
    window.addEventListener('resize', slider._resizeHandler);
  }

  /**
   * Initialize all sliders on page
   */
  function initAllSliders() {
    const sliders = document.querySelectorAll('.yayrev-widget__reviews.yayrev-layout-slider');
    sliders.forEach(initSliderNav);
  }

  /**
   * Re-initialize slider after AJAX content refresh
   * Called when widget content is replaced
   * @param {HTMLElement} container The widget container element
   */
  function reinitSlider(container) {
    const slider = container.querySelector('.yayrev-widget__reviews.yayrev-layout-slider');

    // Clean up old slider if exists
    const oldSlider = container.querySelector('[data-slider-init="true"]');
    if (oldSlider && oldSlider._resizeHandler) {
      window.removeEventListener('resize', oldSlider._resizeHandler);
    }

    if (slider) {
      // Remove existing nav if present
      const existingNav = container.querySelector('.yayrev-slider-nav');
      if (existingNav) existingNav.remove();

      // Reset init flag and reinitialize
      delete slider.dataset.sliderInit;
      initSliderNav(slider);
    }
  }

  // Initialize on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAllSliders);
  } else {
    initAllSliders();
  }

  // Expose reinit for AJAX refresh
  window.YayRevWidgetSlider = {
    init: initAllSliders,
    reinit: reinitSlider
  };
})();
