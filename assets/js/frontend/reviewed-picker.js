/**
 * Shows the "You already reviewed" panel of the review picked in its dropdown.
 * Delegated, because /reviews/new swaps the panel in after page load.
 */
(function () {
    'use strict';

    document.addEventListener('change', function (e) {
        if (!e.target.matches || !e.target.matches('.yayrev-reviewed-picker__select')) return;

        e.target.closest('.yayrev-reviewed-picker').querySelectorAll('.yayrev-reviewed-picker__panel').forEach(function (panel) {
            panel.hidden = panel.dataset.reviewId !== e.target.value;
        });
    });
})();
