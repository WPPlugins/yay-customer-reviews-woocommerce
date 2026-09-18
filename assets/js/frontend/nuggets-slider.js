/**
 * Nuggets slider — minimal vanilla slider (translate track, chevron nav).
 * Attaches to every layout the template marks with data-slider (slider,
 * editorial, spotlight — NuggetsShortcode::SLIDER_LAYOUTS). The legacy
 * `--slider` class is kept as a selector so a theme-overridden copy of the
 * template from before data-slider existed keeps sliding.
 */
(function () {
  'use strict';

  function initSlider(root) {
    var track = root.querySelector('.yayrev-nuggets__track');
    var items = root.querySelectorAll('.yayrev-nuggets__item');
    var prev = root.querySelector('.yayrev-nuggets__nav-btn--prev');
    var next = root.querySelector('.yayrev-nuggets__nav-btn--next');
    if (!track || items.length < 2 || !prev || !next) {
      return;
    }

    var index = 0;

    function goTo(i) {
      index = (i + items.length) % items.length;
      track.style.transform = 'translateX(-' + index * 100 + '%)';
    }

    prev.addEventListener('click', function () {
      goTo(index - 1);
    });
    next.addEventListener('click', function () {
      goTo(index + 1);
    });
  }

  function init() {
    document.querySelectorAll('.yayrev-nuggets[data-slider], .yayrev-nuggets--slider').forEach(initSlider);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
