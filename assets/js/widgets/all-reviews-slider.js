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
   * Initialize slider navigation for a widget.
   *
   * The arrows float over the two ends of the list, so the slider is wrapped
   * once in .yayrev-slider-wrap (position: relative). The wrap survives AJAX
   * refreshes because only the slider's innerHTML is replaced.
   *
   * @param {HTMLElement} slider The slider container element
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

    // Hide an arrow at its end. A class, not `disabled`: the widget's
    // setLoading(false) re-enables every button after each AJAX refresh.
    function updateButtons() {
      const maxScroll = Math.round(slider.scrollWidth - slider.clientWidth);
      const left = Math.round(slider.scrollLeft);
      prevBtn.classList.toggle('is-hidden', left <= 0);
      nextBtn.classList.toggle('is-hidden', left >= maxScroll - 1);
    }

    // Navigation click handlers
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

    // Stored so reinit can detach them: the slider element outlives each nav
    slider._updateButtons = updateButtons;
    slider.addEventListener('scroll', updateButtons, { passive: true });
    window.addEventListener('resize', updateButtons);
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
    if (!slider) return;

    if (slider._updateButtons) {
      slider.removeEventListener('scroll', slider._updateButtons);
      window.removeEventListener('resize', slider._updateButtons);
      delete slider._updateButtons;
    }

    const existingNav = container.querySelector('.yayrev-slider-nav');
    if (existingNav) existingNav.remove();

    // Only the slider's innerHTML was swapped, so it kept its old scroll
    // position: a new page would open at the end. Start from the first review.
    slider.scrollLeft = 0;

    delete slider.dataset.sliderInit;
    initSliderNav(slider);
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
