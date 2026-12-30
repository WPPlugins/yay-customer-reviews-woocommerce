/**
 * Review Anchor Button — deep-links to the review section or review form.
 *
 * State A (has reviews): switches to Reviews tab, scrolls to commentlist,
 *   and opens the gallery modal when a product media gallery is present.
 * State B (no reviews): detects active form layout and acts accordingly —
 *   popup  → clicks .yayrev-popup-trigger
 *   sidebar → clicks .yayrev-sidebar-trigger
 *   normal  → switches Reviews tab and scrolls to #review_form_wrapper
 */
(function ($) {
    'use strict';

    function switchToReviewsTab() {
        // WooCommerce registers the reviews tab as .reviews_tab; clicking the anchor
        // triggers the jQuery UI tabs handler which shows the panel.
        var $tabLink = $('.woocommerce-tabs .reviews_tab a, .wc-tabs .reviews_tab a');
        if ($tabLink.length) {
            $tabLink.first().trigger('click');
        }
    }

    function smoothScrollTo($el, offset) {
        if (!$el.length) return;
        var top = $el.offset().top - (offset || 80);
        $('html, body').animate({ scrollTop: top }, 400);
    }

    function openReviewForm() {
        switchToReviewsTab();

        setTimeout(function () {
            // Popup layout — trigger its own open button
            var $popupTrigger = $('.yayrev-popup-trigger').first();
            if ($popupTrigger.length) {
                $popupTrigger.trigger('click');
                return;
            }

            // Sidebar layout — trigger its own open button
            var $sidebarTrigger = $('.yayrev-sidebar-trigger').first();
            if ($sidebarTrigger.length) {
                $sidebarTrigger.trigger('click');
                return;
            }

            // Normal/inline layout — scroll to the form
            var $form = $('#review_form_wrapper');
            smoothScrollTo($form);
            $form.find('input, textarea').first().trigger('focus');
        }, 300);
    }

    function handleReviewAnchorClick() {
        var $btn = $(this);
        var hasReviews = String($btn.data('has-reviews')) === '1';

        if (hasReviews) {
            switchToReviewsTab();

            // Allow the tab panel to become visible before scrolling
            setTimeout(function () {
                var $list = $('ol.commentlist');
                smoothScrollTo($list);

                // Set focus on the list for accessibility
                if ($list.length) {
                    $list.attr('tabindex', '-1').trigger('focus');
                }

                // Open the gallery modal if the product has a media gallery section
                var $mediaSection = $('.yayrev-product-media');
                if ($mediaSection.length) {
                    $mediaSection.find('.yayrev-product-media-item').first().trigger('click');
                }
            }, 300);
        } else {
            openReviewForm();
        }
    }

    function initReviewAnchor() {
        var $btn = $('.yayrev-anchor-btn');
        if (!$btn.length) return;
        $btn.on('click', handleReviewAnchorClick);
    }

    $(document).ready(initReviewAnchor);
}(jQuery));
