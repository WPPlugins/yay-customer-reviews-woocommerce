/**
 * Review Form Layout - Popup & Sidebar for native WooCommerce review form
 *
 * Handles open/close behavior when form_layout is set to popup or sidebar.
 * The native comment_form() is rendered inside the overlay and submitted normally.
 *
 * @package YayReviews
 */
(function () {
    'use strict';

    function initFormLayout() {
        const wrapper = document.getElementById('yayrev-form-layout-wrapper');
        if (!wrapper) return;

        const layout = wrapper.dataset.layout;

        if (layout === 'popup') {
            initPopupLayout(wrapper);
        } else if (layout === 'sidebar') {
            initSidebarLayout(wrapper);
        }
    }

    function initPopupLayout(wrapper) {
        const modalId = wrapper.dataset.modalId;
        const overlay = document.getElementById(modalId);
        if (!overlay) return;

        // Move overlay to body for proper stacking context
        document.body.appendChild(overlay);

        let previousFocus = null;

        function openPopup() {
            previousFocus = document.activeElement;
            overlay.setAttribute('aria-hidden', 'false');
            overlay.classList.add('yayrev-popup-overlay--open');
            document.body.classList.add('yayrev-popup-open');

            requestAnimationFrame(() => {
                const focusable = overlay.querySelector(
                    'button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])'
                );
                if (focusable) focusable.focus();
            });

            trapFocus(overlay);
        }

        function closePopup() {
            overlay.setAttribute('aria-hidden', 'true');
            overlay.classList.remove('yayrev-popup-overlay--open');
            document.body.classList.remove('yayrev-popup-open');
            releaseFocusTrap();
            if (previousFocus) previousFocus.focus();
        }

        const trigger = wrapper.querySelector('.yayrev-popup-trigger');
        if (trigger) {
            trigger.addEventListener('click', openPopup);
        }

        const closeBtn = overlay.querySelector('.yayrev-popup-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', closePopup);
        }

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closePopup();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && overlay.getAttribute('aria-hidden') === 'false') {
                closePopup();
            }
        });
    }

    function initSidebarLayout(wrapper) {
        const sidebarId = wrapper.dataset.sidebarId;
        const overlay = document.getElementById(sidebarId);
        if (!overlay) return;

        // Move to body for proper stacking context
        document.body.appendChild(overlay);

        const trigger = wrapper.querySelector('.yayrev-sidebar-trigger');
        let previousFocus = null;

        function openSidebar() {
            previousFocus = document.activeElement;
            if (trigger) trigger.setAttribute('aria-expanded', 'true');
            overlay.setAttribute('aria-hidden', 'false');
            overlay.classList.add('yayrev-sidebar-overlay--open');
            document.body.classList.add('yayrev-sidebar-open');

            requestAnimationFrame(() => {
                const focusable = overlay.querySelector(
                    'button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])'
                );
                if (focusable) focusable.focus();
            });

            trapFocus(overlay);
        }

        function closeSidebar() {
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            overlay.setAttribute('aria-hidden', 'true');
            overlay.classList.remove('yayrev-sidebar-overlay--open');
            document.body.classList.remove('yayrev-sidebar-open');
            releaseFocusTrap();
            if (previousFocus) previousFocus.focus();
        }

        if (trigger) {
            trigger.addEventListener('click', openSidebar);
        }

        const closeBtn = overlay.querySelector('.yayrev-sidebar-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', closeSidebar);
        }

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeSidebar();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && overlay.getAttribute('aria-hidden') === 'false') {
                closeSidebar();
            }
        });
    }

    let _focusTrapHandler = null;

    function trapFocus(el) {
        releaseFocusTrap();

        _focusTrapHandler = (e) => {
            if (e.key !== 'Tab') return;

            const focusables = el.querySelectorAll(
                'button:not([disabled]), [href], input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
            );
            const first = focusables[0];
            const last = focusables[focusables.length - 1];

            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        };

        document.addEventListener('keydown', _focusTrapHandler);
    }

    function releaseFocusTrap() {
        if (_focusTrapHandler) {
            document.removeEventListener('keydown', _focusTrapHandler);
            _focusTrapHandler = null;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFormLayout);
    } else {
        initFormLayout();
    }
})();
