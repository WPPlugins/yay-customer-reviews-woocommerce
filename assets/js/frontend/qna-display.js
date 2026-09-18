/* assets/js/frontend/qna-display.js */
(function () {
    'use strict';

    const cfg    = window.yayrevQnaConfig || {};
    const apiUrl = cfg.restUrl;
    const nonce  = cfg.nonce;

    // Fallback copy so the container never degrades to an empty box if the
    // localized i18n payload is missing (e.g. another plugin deregistered the
    // yayrev-qna-form handle this string set is attached to).
    const i18n = cfg.i18n || {};
    const TXT  = {
        noQuestions: i18n.noQuestions || 'No questions yet. Be the first to ask!',
        loading:     i18n.loading     || 'Loading questions…',
        loadError:   i18n.loadError   || 'Failed to load questions. Please refresh.',
        loadMore:    i18n.loadMore    || 'Load more questions',
    };

    let hasLoaded = false;

    let state = {
        productId: cfg.productId,
        page: 1,
        filter: 'all',
        search: '',
        orderby: 'created_at',
        order: 'desc',
        loading: false,
        hasMore: true,
        items: [],
    };

    // ── Initialise when tab becomes active ──────────────────────────────────

    // Fetch the first page exactly once, whichever activation path fires first.
    function loadOnce() {
        if (hasLoaded) return;
        hasLoaded = true;
        fetchQuestions(true);
    }

    function isVisible(el) {
        return !!el && !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function init() {
        // The render target is all we actually need. Keying off it (instead of
        // WooCommerce core's `.woocommerce-Tabs-panel--qna`) keeps us working
        // under themes that override tabs.php with their own panel markup.
        const container = document.querySelector('.yayrev-qna-display');
        if (!container) return;

        bindControls();

        // The WC tab panel that wraps us when rendered as a product tab. Absent
        // when the block is printed directly (shortcode/widget) — load now.
        const panel =
            container.closest('.woocommerce-Tabs-panel--qna, #tab-qna') ||
            document.getElementById('tab-qna') ||
            container.closest('.wc-tab, .woocommerce-tabs .panel');

        if (!panel || isVisible(panel)) {
            loadOnce();
            return;
        }

        // Otherwise load lazily the first time the tab opens. WooCommerce core
        // toggles the panel with an inline `display` style and fires no DOM
        // event we can hook, and our script's execution order relative to
        // wc-single-product is not guaranteed (defer/delay-JS optimisation
        // plugins routinely reshuffle it), so the original
        // `panel.style.display !== 'none'` check silently lost the race on some
        // sites. Cover every activation path instead:
        //   1. a click on the Q&A tab link,
        //   2. a `wc_tab_click` event (emitted by some themes / integrations),
        //   3. the panel actually becoming visible (accordion themes, etc.).
        document.addEventListener('click', (e) => {
            if (e.target.closest('a[href="#tab-qna"], .qna_tab a, [data-tab="qna"]')) {
                loadOnce();
            }
        });

        document.addEventListener('wc_tab_click', (e) => {
            if (!e.detail || e.detail.name === 'qna') loadOnce();
        });

        if (typeof MutationObserver !== 'undefined') {
            const mo = new MutationObserver(() => {
                if (isVisible(panel)) {
                    mo.disconnect();
                    loadOnce();
                }
            });
            mo.observe(panel, {
                attributes: true,
                attributeFilter: ['style', 'class', 'hidden', 'aria-hidden'],
            });
        }
    }

    // ── Fetch ────────────────────────────────────────────────────────────────
    async function fetchQuestions(reset = false) {
        if (state.loading) return;
        if (reset) { state.page = 1; state.items = []; state.hasMore = true; }
        if (!state.hasMore) return;

        state.loading = true;
        renderLoadingState();

        const params = new URLSearchParams({
            product_id: state.productId,
            page:       state.page,
            per_page:   10,
            filter:     state.filter,
            search:     state.search,
            orderby:    state.orderby,
            order:      state.order,
        });

        // Append the route path to the REST base, then add params with the
        // correct separator — `rest_url()` returns `index.php?rest_route=…`
        // when permalinks are plain, so a hardcoded `?` would break params.
        const url = `${apiUrl}/qna/public/questions`;
        const sep = url.includes('?') ? '&' : '?';

        try {
            const res  = await fetch(`${url}${sep}${params}`, {
                headers: { 'X-WP-Nonce': nonce },
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();

            const batch   = Array.isArray(data.items) ? data.items : [];
            state.items   = reset ? batch : [...state.items, ...batch];
            state.hasMore = !!data.pages && state.page < data.pages;
            state.page++;

            renderList(data.counts);
        } catch (err) {
            renderError();
        } finally {
            state.loading = false;
        }
    }

    // ── Render ───────────────────────────────────────────────────────────────
    function renderList(counts) {
        const container = document.querySelector('.yayrev-qna-display');
        if (!container) return;

        container.innerHTML = '';

        if (state.items.length === 0) {
            container.innerHTML = `<p class="yayrev-qna-empty">${TXT.noQuestions}</p>`;
            updateFilterCounts(counts);
            return;
        }

        state.items.forEach((q) => {
            container.appendChild(buildQuestionCard(q));
        });

        if (state.hasMore) {
            container.appendChild(buildLoadMoreBtn());
        }

        updateFilterCounts(counts);
    }

    function buildQuestionCard(q) {
        const el = document.createElement('div');
        el.className = 'yayrev-qna-card';
        el.dataset.id = q.id;

        const verifiedBadge = q.is_verified_owner
            ? `<span class="yayrev-qna-badge yayrev-qna-badge--verified">${cfg.i18n.verifiedOwner}</span>`
            : '';
        const rejectedBadge = q.status === 'rejected'
            ? `<span class="yayrev-qna-badge yayrev-qna-badge--rejected">${cfg.i18n.rejectedQuestion}</span>`
            : '';

        const answers        = Array.isArray(q.answers) ? q.answers : [];
        const hasAnyAnswer   = answers.length > 0;

        let answersHtml;
        if (hasAnyAnswer) {
            answersHtml = `<div class="yayrev-qna-answers">${answers.map(buildAnswerHtml).join('')}</div>`;
        } else if (q.has_private_answer) {
            answersHtml = `<p class="yayrev-qna-answered-privately">${cfg.i18n.answeredPrivately}</p>`;
        } else {
            answersHtml = `<p class="yayrev-qna-unanswered">${cfg.i18n.awaitingAnswer}</p>`;
        }

        el.innerHTML = `
            <div class="yayrev-qna-question">
                <div class="yayrev-qna-author-row">
                    ${buildAvatarHtml(q.avatar, 36)}
                    <span class="yayrev-qna-author">${escHtml(q.author_name)}</span>
                    ${verifiedBadge}
                    ${rejectedBadge}
                </div>
                <p class="yayrev-qna-text">${escHtml(q.question_text)}</p>
                <span class="yayrev-qna-date">${buildDateHtml(q.created_at)}</span>
                ${buildVoteControls('question', q.id, q.vote)}
            </div>
            ${answersHtml}
        `;

        return el;
    }

    function buildAnswerHtml(answer) {
        const officialBadge = answer.is_official
            ? `<span class="yayrev-qna-badge yayrev-qna-badge--official">${cfg.i18n.officialAnswer}</span>`
            : '';
        const privateBadge = answer.is_private
            ? `<span class="yayrev-qna-badge yayrev-qna-badge--private">${cfg.i18n.privateAnswer}</span>`
            : '';
        const answerDate = buildDateHtml(answer.published_at || answer.created_at);

        return `
            <div class="yayrev-qna-answer">
                <div class="yayrev-qna-answer-inner">
                    <div class="yayrev-qna-answer-header">
                        ${buildAvatarHtml(answer.avatar, 32)}
                        <div class="yayrev-qna-answer-badges">
                            ${officialBadge}${privateBadge}
                        </div>
                    </div>
                    <div class="yayrev-qna-answer-text">${answer.answer_text}</div>
                    <span class="yayrev-qna-date">${answerDate}</span>
                    ${buildVoteControls('answer', answer.id, answer.vote)}
                </div>
            </div>
        `;
    }

    // ── Vote controls ────────────────────────────────────────────────────────
    const VOTE_ICON_YES = '<svg class="yayrev-qna-vote__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path></svg>';
    const VOTE_ICON_NO  = '<svg class="yayrev-qna-vote__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"></path></svg>';

    function buildVoteControls(entityType, entityId, vote) {
        const vc = window.yayrevQnaVote;
        if (!vc || !vc.enabled || !vote || !vote.enabled) return '';

        const yes = (vote.counts && vote.counts.yes) || 0;
        const userVote = vote.user_vote; // 'yes' | 'no' | null

        // Read-only summary for the entity's own author / ineligible voters
        if (vote.can_vote === false) {
            return yes > 0
                ? `<div class="yayrev-qna-vote yayrev-qna-vote--readonly">
                        ${VOTE_ICON_YES}
                        <span class="yayrev-qna-vote__summary">${summaryText(yes, userVote)}</span>
                   </div>`
                : '';
        }

        const showDown = !!(vc.showDownvote && vote.show_downvote);

        return `
            <div class="yayrev-qna-vote" data-entity-type="${entityType}" data-entity-id="${entityId}">
                <span class="yayrev-qna-vote__label">${vc.i18n.prompt}</span>
                <div class="yayrev-qna-vote__buttons">
                    <button
                        type="button"
                        class="yayrev-qna-vote__btn yayrev-qna-vote__btn--yes${userVote === 'yes' ? ' yayrev-qna-vote__btn--voted' : ''}"
                        data-type="yes"
                        aria-pressed="${userVote === 'yes' ? 'true' : 'false'}"
                    >
                        ${VOTE_ICON_YES}
                        <span class="yayrev-qna-vote__text">${vc.i18n.yes}</span>
                    </button>
                    ${showDown ? `
                    <button
                        type="button"
                        class="yayrev-qna-vote__btn yayrev-qna-vote__btn--no${userVote === 'no' ? ' yayrev-qna-vote__btn--voted' : ''}"
                        data-type="no"
                        aria-pressed="${userVote === 'no' ? 'true' : 'false'}"
                    >
                        ${VOTE_ICON_NO}
                        <span class="yayrev-qna-vote__text">${vc.i18n.no}</span>
                    </button>` : ''}
                </div>
                <span class="yayrev-qna-vote__summary${yes > 0 ? '' : ' yayrev-qna-vote__summary--hidden'}" data-yes="${yes}" aria-live="polite">${yes > 0 ? summaryText(yes, userVote) : ''}</span>
            </div>
        `;
    }

    /**
     * Format the helpful-vote summary text - personalized when the current
     * user voted yes (mirrors qna-vote.js's formatSummary(), which takes over
     * once the widget re-renders after a click).
     */
    function summaryText(count, userVote) {
        const i18n = (window.yayrevQnaVote && window.yayrevQnaVote.i18n) || {};

        if (userVote === 'yes') {
            const others = count - 1;

            if (others <= 0) {
                return i18n.helpfulYou || 'You found this helpful';
            }

            const youTemplate = others === 1
                ? (i18n.helpfulYouAndOne || 'You and %d person found this helpful')
                : (i18n.helpfulYouAndOthers || 'You and %d people found this helpful');
            return youTemplate.replace('%d', others);
        }

        const template = count === 1
            ? (i18n.helpful || '%d person found this helpful')
            : (i18n.helpfulPlural || '%d people found this helpful');
        return template.replace('%d', count);
    }

    function buildLoadMoreBtn() {
        const btn = document.createElement('button');
        btn.className = 'yayrev-qna-load-more';
        btn.textContent = TXT.loadMore;
        btn.addEventListener('click', () => fetchQuestions(false));
        return btn;
    }

    function renderLoadingState() {
        const container = document.querySelector('.yayrev-qna-display');
        if (container && state.items.length === 0) {
            container.innerHTML = `<p class="yayrev-qna-loading">${TXT.loading}</p>`;
        }
    }

    function renderError() {
        const container = document.querySelector('.yayrev-qna-display');
        if (container) {
            container.innerHTML = `<p class="yayrev-qna-error">${TXT.loadError}</p>`;
        }
    }

    function updateFilterCounts(counts) {
        if (!counts) return;
        document.querySelectorAll('.yayrev-qna-filter-btn').forEach((btn) => {
            const key = btn.dataset.filter;
            const countEl = btn.querySelector('.yayrev-qna-filter-count');
            if (countEl && counts[key] !== undefined) {
                countEl.textContent = counts[key];
            }
        });
    }

    // ── Controls ─────────────────────────────────────────────────────────────
    function bindControls() {
        // Filter tabs
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('.yayrev-qna-filter-btn');
            if (btn) {
                state.filter = btn.dataset.filter;
                document.querySelectorAll('.yayrev-qna-filter-btn').forEach((b) => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                fetchQuestions(true);
            }
        });

        // Search (debounce)
        let searchTimer;
        document.addEventListener('input', (e) => {
            if (!e.target.matches('.yayrev-qna-search')) return;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                state.search = e.target.value;
                fetchQuestions(true);
            }, 300);
        });

        // Sort
        document.addEventListener('change', (e) => {
            if (!e.target.matches('.yayrev-qna-sort')) return;
            const [orderby, order] = e.target.value.split(':');
            state.orderby = orderby;
            state.order   = order;
            fetchQuestions(true);
        });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    function buildAvatarHtml(avatar, size) {
        return window.YayRevAvatarRender
            ? window.YayRevAvatarRender.render(avatar, size, 'yayrev-qna-avatar')
            : '';
    }

    function escHtml(str) {
        return String(str).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    /**
     * Build localizable <time> markup for a Q&A date. The API emits
     * offset-ISO strings (yayrev_iso8601), so parsing is Safari-safe and the
     * shared time-localizer rewrites the tag browser-local after injection.
     * Returns '' for empty/invalid input (e.g. answers without published_at).
     */
    function buildDateHtml(dateStr) {
        if (!dateStr) {
            return '';
        }
        const date = new Date(dateStr);
        if (isNaN(date.getTime())) {
            return '';
        }
        const lang = document.documentElement.lang || undefined;
        return `<time datetime="${escHtml(dateStr)}" data-yayrev-format="default">${escHtml(date.toLocaleDateString(lang))}</time>`;
    }

    // Boot
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
