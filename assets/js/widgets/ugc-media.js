/**
 * UGC Media Grid — hover video play/pause + Shop Now / Buy Now actions
 */
(function () {
    'use strict';

    var data = window.yayrevUgcData || {};

    // ── Grid initialisation ────────────────────────────────────────────────────

    function initGrids() {
        document.querySelectorAll('.yayrev-ugc-media').forEach(initGrid);
    }

    function initGrid(grid) {
        grid.querySelectorAll('.yayrev-ugc-media__item').forEach(function (item) {
            var video = item.querySelector('video.yayrev-ugc-media__thumb');

            if (video) {
                item.addEventListener('mouseenter', function () {
                    video.play().catch(function () {});
                });
                item.addEventListener('mouseleave', function () {
                    video.pause();
                });
            }
        });

        // Buy Now — event delegation so it works after DOM updates
        grid.addEventListener('click', function (e) {
            var btn = e.target.closest('.yayrev-ugc-media__btn--buy');
            if (!btn) return;

            var item = btn.closest('.yayrev-ugc-media__item');
            var itemData = parseItemData(item);
            if (!itemData || !itemData.product_id) return;

            handleBuyNow(btn, itemData.product_id);
        });
    }

    function parseItemData(item) {
        try {
            return JSON.parse((item && item.dataset.item) || '{}');
        } catch (e) {
            return null;
        }
    }

    // ── Buy Now ────────────────────────────────────────────────────────────────

    function handleBuyNow(btn, productId) {
        if (btn.disabled) return;

        var i18n      = data.i18n || {};
        var origLabel = btn.textContent;

        btn.disabled    = true;
        btn.textContent = i18n.buying || 'Buying…';

        var body = new URLSearchParams({
            action:     'yayrev_buy_now',
            product_id: productId,
            nonce:      data.nonce || '',
        });

        fetch(data.ajaxUrl || '/wp-admin/admin-ajax.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    body.toString(),
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.success && res.data && res.data.checkout_url) {
                    window.location.href = res.data.checkout_url;
                } else {
                    resetBtn(btn, i18n.unavailable || 'Unavailable');
                }
            })
            .catch(function () {
                resetBtn(btn, origLabel);
            });
    }

    function resetBtn(btn, label) {
        btn.disabled    = false;
        btn.textContent = label;
    }

    // ── Boot ───────────────────────────────────────────────────────────────────

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGrids);
    } else {
        initGrids();
    }
})();
