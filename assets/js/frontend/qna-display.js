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
        loading:       i18n.loading       || 'Loading questions…',
        loadError:     i18n.loadError     || 'Failed to load questions. Please refresh.',
        loadMore:      i18n.loadMore      || 'Load more questions',
        emptyTitle:    i18n.emptyTitle    || 'No questions yet',
        emptyText:     i18n.emptyText     || 'Be the first to ask using the question form.',
        noMatchTitle:  i18n.noMatchTitle  || 'No matching questions',
        noMatchText:   i18n.noMatchText   || 'Try another keyword or use the question form.',
        awaiting:      i18n.awaitingAnswer || 'We\'ll share an answer here as soon as it\'s available.',
        showMore:      i18n.showMore      || 'Show %d more answers',
        showMoreOne:   i18n.showMoreOne   || 'Show 1 more answer',
        showFewer:     i18n.showFewer     || 'Show fewer answers',
        showing:       i18n.showing       || 'Showing %1$d of %2$d questions',
        verified:      i18n.verifiedOwner || 'Verified buyer',
        storeName:     cfg.storeName      || 'The store',
        askQuestion:   i18n.askQuestion   || 'Ask a question',
    };

    const PER_PAGE = 5;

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
        total: 0,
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
            per_page:   PER_PAGE,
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
            state.total   = parseInt(data.total, 10) || state.items.length;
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

        updateFilterCounts(counts);
        container.innerHTML = '';

        if (state.items.length === 0) {
            container.innerHTML = buildEmptyHtml();
            return;
        }

        state.items.forEach((q) => {
            container.appendChild(buildQuestionCard(q));
        });

        const footer = document.createElement('div');
        footer.className = 'yayrev-qna-footer';
        footer.innerHTML = `<p class="yayrev-qna-showing">${escHtml(
            TXT.showing.replace('%1$d', state.items.length).replace('%2$d', Math.max(state.total, state.items.length))
        )}</p>`;
        if (state.hasMore) {
            footer.appendChild(buildLoadMoreBtn());
        }
        footer.appendChild(buildJumpBtn());
        container.appendChild(footer);
    }

    function buildEmptyHtml() {
        const filtered = state.search !== '' || state.filter !== 'all';
        return `
            <div class="yayrev-qna-empty">
                ${EMPTY_ART}
                <p class="yayrev-qna-empty__title">${escHtml(filtered ? TXT.noMatchTitle : TXT.emptyTitle)}</p>
                <p class="yayrev-qna-empty__text">${escHtml(filtered ? TXT.noMatchText : TXT.emptyText)}</p>
            </div>
        `;
    }

    function buildQuestionCard(q) {
        const answers = Array.isArray(q.answers) ? q.answers : [];
        const el = document.createElement('div');
        el.className = 'yayrev-qna-card'
            + (answers.length ? ' has-answers' : '')
            + (answers.length > 1 ? ' is-collapsed' : '');
        el.dataset.id = q.id;

        const badges = (q.is_verified_owner ? verifiedBadgeHtml() : '')
            + (q.status === 'rejected'
                ? `<span class="yayrev-qna-badge yayrev-qna-badge--rejected">${escHtml(i18n.rejectedQuestion || 'Rejected')}</span>`
                : '');

        let answersHtml;
        if (answers.length) {
            answersHtml = `<div class="yayrev-qna-answers">${answers.map(buildAnswerHtml).join('')}</div>`
                + (answers.length > 1 ? buildToggleHtml(answers) : '');
        } else if (q.has_private_answer) {
            answersHtml = `<p class="yayrev-qna-note">${escHtml(i18n.answeredPrivately || '')}</p>`;
        } else {
            answersHtml = `<p class="yayrev-qna-note">${escHtml(TXT.awaiting)}</p>`;
        }

        el.innerHTML = `
            <div class="yayrev-qna-question">
                ${buildPersonHtml(buildAvatarHtml(q.avatar, 28), escHtml(q.author_name), badges, q.created_at)}
                <div class="yayrev-qna-body">
                    <p class="yayrev-qna-text">${escHtml(q.question_text)}</p>
                    ${buildVoteControls('question', q.id, q.vote)}
                </div>
            </div>
            ${answersHtml}
        `;

        return el;
    }

    function buildAnswerHtml(answer) {
        const badges = answer.is_private
            ? `<span class="yayrev-qna-badge yayrev-qna-badge--private">${escHtml(i18n.privateAnswer || '')}</span>`
            : '';

        return `
            <div class="yayrev-qna-answer">
                ${buildPersonHtml(answerAvatarHtml(answer), escHtml(TXT.storeName), badges, answer.published_at || answer.created_at)}
                <div class="yayrev-qna-body">
                    <div class="yayrev-qna-answer-text">${answer.answer_text}</div>
                    ${buildVoteControls('answer', answer.id, answer.vote)}
                </div>
            </div>
        `;
    }

    /** Avatar, then name + badges over the date. */
    function buildPersonHtml(avatarHtml, nameHtml, badgesHtml, date) {
        return `
            <div class="yayrev-qna-person">
                <span class="yayrev-qna-person__avatar">${avatarHtml}</span>
                <div class="yayrev-qna-person__meta">
                    <div class="yayrev-qna-person__name-row">
                        <span class="yayrev-qna-author">${nameHtml}</span>${badgesHtml}
                    </div>
                    <span class="yayrev-qna-date">${buildDateHtml(date)}</span>
                </div>
            </div>
        `;
    }

    // Answers come from the store, so they carry the store mark rather than a
    // reviewer avatar; a non-official answer falls back to its avatar payload.
    function answerAvatarHtml(answer) {
        return answer.is_official === false
            ? buildAvatarHtml(answer.avatar, 28)
            : `<span class="yayrev-qna-store-mark" aria-hidden="true">${STORE_ICON}</span>`;
    }

    function verifiedBadgeHtml() {
        return `<span class="yayrev-verified-badge">${VERIFIED_ICON}<span>${escHtml(TXT.verified)}</span></span>`;
    }

    /** "Show N more answers" with a stack of the hidden answers' avatars. */
    function buildToggleHtml(answers) {
        const hidden = answers.slice(1);
        const label  = hidden.length === 1 ? TXT.showMoreOne : TXT.showMore.replace('%d', hidden.length);
        const stack  = hidden.slice(0, 2).map((a) => `<span class="yayrev-qna-more__avatar">${answerAvatarHtml(a)}</span>`).join('');
        return `
            <button type="button" class="yayrev-qna-more" aria-expanded="false">
                <span class="yayrev-qna-more__stack">${stack}</span>
                <span class="yayrev-qna-more__label" data-more="${escHtml(label)}" data-fewer="${escHtml(TXT.showFewer)}">${escHtml(label)}</span>
                ${CHEVRON_ICON}
            </button>
        `;
    }

    // ── Icons ────────────────────────────────────────────────────────────────
    const STORE_ICON    = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9 4.5 4h15L21 9"></path><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"></path><path d="M5 11.5V20h14v-8.5"></path><path d="M10 20v-5h4v5"></path></svg>';
    // Same seal as templates/review-display/verified-badge.php (shared .yayrev-verified-badge design)
    const VERIFIED_ICON = '<svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M13.6894 6.11822L12.7373 5.0125C12.5553 4.80255 12.4083 4.41065 12.4083 4.13072V2.94101C12.4083 2.1992 11.7992 1.59035 11.0572 1.59035H9.86711C9.5941 1.59035 9.19507 1.44339 8.98506 1.26143L7.87899 0.309673C7.39596 -0.103224 6.60491 -0.103224 6.11488 0.309673L5.01581 1.26843C4.8058 1.44339 4.40677 1.59035 4.13376 1.59035H2.92268C2.18064 1.59035 1.5716 2.1992 1.5716 2.94101V4.13772C1.5716 4.41065 1.42459 4.80255 1.24958 5.0125L0.304519 6.12522C-0.101506 6.6081 -0.101506 7.3919 0.304519 7.87478L1.24958 8.9875C1.42459 9.19745 1.5716 9.58935 1.5716 9.86228V11.059C1.5716 11.8008 2.18064 12.4096 2.92268 12.4096H4.13376C4.40677 12.4096 4.8058 12.5566 5.01581 12.7386L6.12188 13.6903C6.60491 14.1032 7.39596 14.1032 7.88599 13.6903L8.99206 12.7386C9.20207 12.5566 9.5941 12.4096 9.87411 12.4096H11.0642C11.8062 12.4096 12.4153 11.8008 12.4153 11.059V9.86928C12.4153 9.59635 12.5623 9.19745 12.7443 8.9875L13.6964 7.88178C14.1024 7.3989 14.1024 6.6011 13.6894 6.11822ZM9.90911 5.67733L6.5279 9.05748C6.4299 9.15546 6.29689 9.21145 6.15688 9.21145C6.01687 9.21145 5.88387 9.15546 5.78586 9.05748L4.09175 7.36391C3.88874 7.16096 3.88874 6.82504 4.09175 6.62209C4.29477 6.41915 4.63079 6.41915 4.8338 6.62209L6.15688 7.94476L9.16707 4.93552C9.37008 4.73257 9.7061 4.73257 9.90911 4.93552C10.1121 5.13847 10.1121 5.47438 9.90911 5.67733Z" fill="#088D59"/></svg>';
    const CHEVRON_ICON  = '<svg class="yayrev-qna-more__chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>';
    const EMPTY_ART     = '<svg class="yayrev-qna-empty__art" width="96" height="76" viewBox="0 0 96 76" fill="none" aria-hidden="true"><ellipse cx="50" cy="40" rx="30" ry="32" fill="currentColor" fill-opacity="0.08"></ellipse><rect x="14" y="14" width="38" height="30" rx="6" fill="#fff" stroke="currentColor" stroke-width="1.5"></rect><path d="M22 44v8l8-8" fill="#fff" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path><path d="M29 24a4 4 0 1 1 5.5 3.7c-1 .4-1.5 1.2-1.5 2.3v1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path><circle cx="33" cy="36" r="1" fill="currentColor"></circle><rect x="46" y="32" width="32" height="26" rx="6" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5"></rect><path d="M70 58v7l-7-7" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path><circle cx="56" cy="43" r="1.2" fill="currentColor"></circle><circle cx="68" cy="43" r="1.2" fill="currentColor"></circle><path d="M57 49c2.5 2.5 7.5 2.5 10 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path><path d="M8 50h6M11 47v6M82 20h6M85 17v6" stroke="currentColor" stroke-opacity="0.45" stroke-width="1.2" stroke-linecap="round"></path><circle cx="74" cy="12" r="1.5" fill="currentColor" fill-opacity="0.45"></circle><circle cx="90" cy="34" r="1.5" fill="currentColor" fill-opacity="0.45"></circle></svg>';

    // ── Vote controls ────────────────────────────────────────────────────────
    const VOTE_ICON_YES = '<svg class="yayrev-qna-vote__icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path></svg>';
    const VOTE_ICON_NO  = '<svg class="yayrev-qna-vote__icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"></path></svg>';

    // "Was this helpful?" + a pill [Yes | No] + "N people found this helpful".
    // qna-vote.js keeps .yayrev-qna-vote__summary up to date after a vote.
    function buildVoteControls(entityType, entityId, vote) {
        const vc = window.yayrevQnaVote;
        if (!vc || !vc.enabled || !vote || !vote.enabled) return '';

        const yes = (vote.counts && vote.counts.yes) || 0;
        const userVote = vote.user_vote; // 'yes' | 'no' | null
        const vi = vc.i18n || {};

        // Read-only summary for the entity's own author / ineligible voters
        if (vote.can_vote === false) {
            return yes > 0
                ? `<div class="yayrev-qna-vote yayrev-qna-vote--readonly">
                        ${VOTE_ICON_YES}
                        <span class="yayrev-qna-vote__summary">${escHtml(summaryText(yes, userVote))}</span>
                   </div>`
                : '';
        }

        const showDown = !!(vc.showDownvote && vote.show_downvote);

        return `
            <div class="yayrev-qna-vote" data-entity-type="${entityType}" data-entity-id="${entityId}">
                <span class="yayrev-qna-vote__label">${escHtml(vi.prompt || 'Was this helpful?')}</span>
                <div class="yayrev-qna-vote__buttons">
                    <button
                        type="button"
                        class="yayrev-qna-vote__btn yayrev-qna-vote__btn--yes${userVote === 'yes' ? ' yayrev-qna-vote__btn--voted' : ''}"
                        data-type="yes"
                        aria-pressed="${userVote === 'yes' ? 'true' : 'false'}"
                    >
                        ${VOTE_ICON_YES}
                        <span class="yayrev-qna-vote__text">${escHtml(vi.yes || 'Yes')}</span>
                    </button>
                    ${showDown ? `
                    <button
                        type="button"
                        class="yayrev-qna-vote__btn yayrev-qna-vote__btn--no${userVote === 'no' ? ' yayrev-qna-vote__btn--voted' : ''}"
                        data-type="no"
                        aria-pressed="${userVote === 'no' ? 'true' : 'false'}"
                    >
                        ${VOTE_ICON_NO}
                        <span class="yayrev-qna-vote__text">${escHtml(vi.no || 'No')}</span>
                    </button>` : ''}
                </div>
                <span class="yayrev-qna-vote__summary${yes > 0 ? '' : ' yayrev-qna-vote__summary--hidden'}" data-yes="${yes}" aria-live="polite">${yes > 0 ? escHtml(summaryText(yes, userVote)) : ''}</span>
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
        btn.type = 'button';
        btn.className = 'yayrev-qna-load-more';
        btn.textContent = TXT.loadMore;
        btn.addEventListener('click', () => fetchQuestions(false));
        return btn;
    }

    // Shown only on narrow screens (CSS), where the form sits below the list.
    function buildJumpBtn() {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'yayrev-qna-jump';
        btn.textContent = TXT.askQuestion;
        btn.addEventListener('click', () => {
            const card = document.getElementById('yayrev-qna-ask');
            if (!card) return;
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            const first = card.querySelector('textarea, input, a');
            if (first) setTimeout(() => first.focus({ preventScroll: true }), 400);
        });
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
            container.innerHTML = `<p class="yayrev-qna-load-error">${TXT.loadError}</p>`;
        }
    }

    // "All (8)": the count shows only when there is something to count.
    function updateFilterCounts(counts) {
        if (!counts) return;
        document.querySelectorAll('.yayrev-qna-filter-btn').forEach((btn) => {
            const key = btn.dataset.filter;
            const countEl = btn.querySelector('.yayrev-qna-filter-count');
            if (countEl && counts[key] !== undefined) {
                countEl.textContent = counts[key] > 0 ? ` (${counts[key]})` : '';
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
                document.querySelectorAll('.yayrev-qna-filter-btn').forEach((b) => {
                    b.classList.toggle('is-active', b === btn);
                    b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
                });
                fetchQuestions(true);
            }
        });

        // Show more / fewer answers
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('.yayrev-qna-more');
            if (!btn) return;
            const card = btn.closest('.yayrev-qna-card');
            const collapsed = card.classList.toggle('is-collapsed');
            const label = btn.querySelector('.yayrev-qna-more__label');
            label.textContent = collapsed ? label.dataset.more : label.dataset.fewer;
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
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
