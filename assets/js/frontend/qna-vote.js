(function () {
    'use strict';

    var config = window.yayrevQnaVote || {};

    /**
     * Map entity type to its REST path segment.
     */
    function entityPath(entityType) {
        return entityType === 'question' ? 'questions' : 'answers';
    }

    /** Send vote to REST API */
    function postVote(entityType, entityId, type) {
        var url = config.restUrl + '/' + entityPath(entityType) + '/' + entityId + '/vote';

        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': config.nonce || '',
            },
            body: JSON.stringify({ type: type }),
        }).then(function (res) {
            if (!res.ok) {
                return res.json().then(function (data) {
                    var err = new Error(data.error || 'request_failed');
                    err.status = res.status;
                    err.data = data;
                    throw err;
                });
            }
            return res.json();
        });
    }

    /**
     * Format summary text - personalized when the current user voted yes.
     *   - Only the current user voted yes  -> "You found this helpful"
     *   - Current user + 1 other           -> "You and 1 person found this helpful"
     *   - Current user + N others (N > 1)  -> "You and N people found this helpful"
     *   - Current user did not vote yes    -> plain "%d person/people found this helpful"
     */
    function formatSummary(count, userVote) {
        var i18n = config.i18n || {};

        if (userVote === 'yes') {
            var others = count - 1;

            if (others <= 0) {
                return i18n.helpfulYou || 'You found this helpful';
            }

            var youTemplate = others === 1
                ? (i18n.helpfulYouAndOne || 'You and %d person found this helpful')
                : (i18n.helpfulYouAndOthers || 'You and %d people found this helpful');
            return youTemplate.replace('%d', others);
        }

        var template = count === 1
            ? (i18n.helpful || '%d person found this helpful')
            : (i18n.helpfulPlural || '%d people found this helpful');
        return template.replace('%d', count);
    }

    /** Get yes count from summary element */
    function getYesCount(widget) {
        var el = widget.querySelector('.yayrev-qna-vote__summary');
        return el ? parseInt(el.getAttribute('data-yes'), 10) || 0 : 0;
    }

    /** Get current user vote from widget state */
    function getUserVote(widget) {
        var votedBtn = widget.querySelector('.yayrev-qna-vote__btn--voted');
        return votedBtn ? votedBtn.getAttribute('data-type') : null;
    }

    /** Update summary element with new yes count and user vote state */
    function setSummary(widget, yesCount, userVote) {
        var el = widget.querySelector('.yayrev-qna-vote__summary');
        if (!el) return;

        var safeCount = Math.max(0, yesCount);
        el.setAttribute('data-yes', safeCount);

        if (userVote === undefined) {
            userVote = getUserVote(widget);
        }

        if (safeCount > 0) {
            el.textContent = formatSummary(safeCount, userVote);
            el.classList.remove('yayrev-qna-vote__summary--hidden');
        } else {
            el.textContent = '';
            el.classList.add('yayrev-qna-vote__summary--hidden');
        }
    }

    /** Set button voted state */
    function setVotedState(widget, type) {
        var buttons = widget.querySelectorAll('.yayrev-qna-vote__btn');
        buttons.forEach(function (btn) {
            var btnType = btn.getAttribute('data-type');
            var isVoted = type && btnType === type;
            btn.classList.toggle('yayrev-qna-vote__btn--voted', isVoted);
            btn.setAttribute('aria-pressed', isVoted ? 'true' : 'false');
        });
    }

    /** Handle vote button click */
    function handleClick(e) {
        var btn = e.target.closest('.yayrev-qna-vote__btn');
        if (!btn || btn.disabled) return;

        var widget = btn.closest('.yayrev-qna-vote');
        if (!widget) return;

        var entityType = widget.getAttribute('data-entity-type');
        var entityId = widget.getAttribute('data-entity-id');
        var type = btn.getAttribute('data-type');
        var isCurrentlyVoted = btn.classList.contains('yayrev-qna-vote__btn--voted');

        var buttons = widget.querySelectorAll('.yayrev-qna-vote__btn');
        buttons.forEach(function (b) { b.disabled = true; });

        // Snapshot for rollback
        var prevYes = getYesCount(widget);
        var prevVotedBtn = widget.querySelector('.yayrev-qna-vote__btn--voted');
        var prevVotedType = prevVotedBtn ? prevVotedBtn.getAttribute('data-type') : null;

        // Optimistic UI
        if (isCurrentlyVoted) {
            setVotedState(widget, null);
            if (type === 'yes') setSummary(widget, prevYes - 1, null);
        } else if (prevVotedType) {
            setVotedState(widget, type);
            if (prevVotedType === 'yes') {
                setSummary(widget, prevYes - 1, type);
            } else if (type === 'yes') {
                setSummary(widget, prevYes + 1, type);
            }
        } else {
            setVotedState(widget, type);
            if (type === 'yes') setSummary(widget, prevYes + 1, type);
        }

        postVote(entityType, entityId, type)
            .then(function (data) {
                // Reconcile with server truth (state hydrates from the REST
                // response, not localStorage - the Q&A tab is always fetched
                // live, so the server's ip_hash/user_id dedup is authoritative).
                if (data.counts) {
                    setSummary(widget, data.counts.yes || 0, data.user_vote);
                }
                setVotedState(widget, data.user_vote);
            })
            .catch(function () {
                setSummary(widget, prevYes, prevVotedType);
                setVotedState(widget, prevVotedType);

                btn.classList.add('yayrev-qna-vote__btn--error');
                setTimeout(function () {
                    btn.classList.remove('yayrev-qna-vote__btn--error');
                }, 1500);
            })
            .finally(function () {
                buttons.forEach(function (b) { b.disabled = false; });
            });
    }

    /** Initialize */
    function init() {
        document.addEventListener('click', handleClick);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
