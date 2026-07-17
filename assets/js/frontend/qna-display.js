/* assets/js/frontend/qna-display.js */
(function () {
    'use strict';

    const cfg    = window.yayrevQnaConfig || {};
    const apiUrl = cfg.restUrl;
    const nonce  = cfg.nonce;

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
    function init() {
        const tabContent = document.querySelector('.woocommerce-Tabs-panel--qna');
        if (!tabContent) return;

        document.addEventListener('wc_tab_click', (e) => {
            if (e.detail?.name === 'qna') fetchQuestions(true);
        });

        if (tabContent.style.display !== 'none') fetchQuestions(true);

        bindControls();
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
            const data = await res.json();

            state.items   = reset ? data.items : [...state.items, ...data.items];
            state.hasMore = state.page < data.pages;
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
            container.innerHTML = `<p class="yayrev-qna-empty">${cfg.i18n.noQuestions}</p>`;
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
                </div>
            </div>
        `;
    }

    function buildLoadMoreBtn() {
        const btn = document.createElement('button');
        btn.className = 'yayrev-qna-load-more';
        btn.textContent = cfg.i18n.loadMore;
        btn.addEventListener('click', () => fetchQuestions(false));
        return btn;
    }

    function renderLoadingState() {
        const container = document.querySelector('.yayrev-qna-display');
        if (container && state.items.length === 0) {
            container.innerHTML = `<p class="yayrev-qna-loading">${cfg.i18n.loading}</p>`;
        }
    }

    function renderError() {
        const container = document.querySelector('.yayrev-qna-display');
        if (container) {
            container.innerHTML = `<p class="yayrev-qna-error">${cfg.i18n.loadError}</p>`;
        }
    }

    function updateFilterCounts(counts) {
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
