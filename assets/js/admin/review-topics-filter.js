/**
 * Admin "Filter by topic" dropdown - Products > Reviews screen
 *
 * Vanilla JS toggle for the button + checkbox panel (no select2/jQuery
 * dependency - the checkboxes are plain form inputs, native GET submit
 * via the existing "Filter" button handles the rest).
 *
 * @package YayReviews
 */
(function () {
    'use strict';

    function initTopicFilter(root) {
        var button = root.querySelector('.yayrev-topic-filter__button');
        var label = root.querySelector('.yayrev-topic-filter__label');
        var panel = root.querySelector('.yayrev-topic-filter__panel');
        var checkboxes = root.querySelectorAll('input[type="checkbox"]');
        var defaultLabel = label.textContent;

        if (!button || !panel) {
            return;
        }

        function updateLabel() {
            var checked = root.querySelectorAll('input[type="checkbox"]:checked');

            if (checked.length === 0) {
                label.textContent = defaultLabel;
            } else if (checked.length === 1) {
                label.textContent = checked[0].closest('.yayrev-topic-filter__option').textContent.trim();
            } else {
                label.textContent = checked.length + ' topics';
            }
        }

        function closePanel() {
            panel.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        }

        function togglePanel(event) {
            event.stopPropagation();
            var isOpen = !panel.hidden;
            panel.hidden = isOpen;
            button.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        }

        button.addEventListener('click', togglePanel);

        checkboxes.forEach(function (checkbox) {
            checkbox.addEventListener('change', updateLabel);
        });

        document.addEventListener('click', function (event) {
            if (!root.contains(event.target)) {
                closePanel();
            }
        });

        // Esc closes the panel without losing focus context.
        root.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closePanel();
                button.focus();
            }
        });

        updateLabel();
    }

    function init() {
        document.querySelectorAll('.yayrev-topic-filter').forEach(initTopicFilter);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
