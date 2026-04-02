(function () {
    'use strict';

    var config = window.yayrevStoreVote || {};
    var STORAGE_KEY = 'yayrev_store_votes' + (config.userId ? '_' + config.userId : '');

    /** Get persisted votes from localStorage */
    function getStoredVotes() {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
        } catch (e) {
            return {};
        }
    }

    /** Persist vote to localStorage */
    function storeVote(reviewId, type) {
        var votes = getStoredVotes();
        if (type) {
            votes[reviewId] = type;
        } else {
            delete votes[reviewId];
        }
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(votes));
        } catch (e) {
            // Storage full or disabled
        }
    }

    /** Send vote to REST API */
    function postVote(reviewId, type) {
        return fetch(config.restUrl + '/' + reviewId + '/vote', {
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

    /** Format summary text - personalized when user voted yes */
    function formatSummary(count, userVote) {
        var i18n = config.i18n || {};

        if (userVote === 'yes') {
            if (count <= 1) {
                return i18n.helpfulYou || 'You found this helpful';
            }
            var others = count - 1;
            var tpl = others === 1
                ? (i18n.helpfulYouPlural || 'You and %d others found this helpful')
                : (i18n.helpfulYouPlural || 'You and %d others found this helpful');
            return tpl.replace('%d', others);
        }

        var template = count === 1
            ? (i18n.helpful || '%d person found this helpful')
            : (i18n.helpfulPlural || '%d people found this helpful');
        return template.replace('%d', count);
    }

    /** Get yes count from summary element */
    function getYesCount(widget) {
        var el = widget.querySelector('.yayrev-store-vote__summary');
        return el ? parseInt(el.getAttribute('data-yes'), 10) || 0 : 0;
    }

    /** Get current user vote from widget state */
    function getUserVote(widget) {
        var votedBtn = widget.querySelector('.yayrev-store-vote__btn--voted');
        return votedBtn ? votedBtn.getAttribute('data-type') : null;
    }

    /** Update summary element with new yes count and user vote state */
    function setSummary(widget, yesCount, userVote) {
        var el = widget.querySelector('.yayrev-store-vote__summary');
        if (!el) return;

        var safeCount = Math.max(0, yesCount);
        el.setAttribute('data-yes', safeCount);

        // Resolve userVote from widget if not explicitly passed
        if (userVote === undefined) {
            userVote = getUserVote(widget);
        }

        if (safeCount > 0) {
            el.textContent = formatSummary(safeCount, userVote);
            el.classList.remove('yayrev-store-vote__summary--hidden');
        } else {
            el.textContent = '';
            el.classList.add('yayrev-store-vote__summary--hidden');
        }
    }

    /** Set button voted state */
    function setVotedState(widget, type) {
        var buttons = widget.querySelectorAll('.yayrev-store-vote__btn');
        buttons.forEach(function (btn) {
            var btnType = btn.getAttribute('data-type');
            var isVoted = type && btnType === type;
            btn.classList.toggle('yayrev-store-vote__btn--voted', isVoted);
            btn.setAttribute('aria-pressed', isVoted ? 'true' : 'false');
        });
    }

    /** Update summary from server response */
    function updateCounts(widget, counts, userVote) {
        setSummary(widget, counts.yes || 0, userVote);
    }

    /** Handle vote button click */
    function handleClick(e) {
        var btn = e.target.closest('.yayrev-store-vote__btn');
        if (!btn || btn.disabled) return;

        var widget = btn.closest('.yayrev-store-vote');
        if (!widget) return;

        var reviewId = widget.getAttribute('data-review-id');
        var type = btn.getAttribute('data-type');
        var isCurrentlyVoted = btn.classList.contains('yayrev-store-vote__btn--voted');

        // Disable during request
        var buttons = widget.querySelectorAll('.yayrev-store-vote__btn');
        buttons.forEach(function (b) { b.disabled = true; });

        // Snapshot for rollback
        var prevYes = getYesCount(widget);
        var prevVotedBtn = widget.querySelector('.yayrev-store-vote__btn--voted');
        var prevVotedType = prevVotedBtn ? prevVotedBtn.getAttribute('data-type') : null;

        // Optimistic UI
        if (isCurrentlyVoted) {
            // Toggle off (remove vote)
            setVotedState(widget, null);
            if (type === 'yes') setSummary(widget, prevYes - 1, null);
        } else if (prevVotedType) {
            // Switch vote (prevVotedType and type are mutually exclusive)
            setVotedState(widget, type);
            if (prevVotedType === 'yes') {
                setSummary(widget, prevYes - 1, type);
            } else if (type === 'yes') {
                setSummary(widget, prevYes + 1, type);
            }
        } else {
            // New vote
            setVotedState(widget, type);
            if (type === 'yes') setSummary(widget, prevYes + 1, type);
        }

        postVote(reviewId, type)
            .then(function (data) {
                // Reconcile with server truth
                if (data.counts) {
                    updateCounts(widget, data.counts, data.user_vote);
                }
                setVotedState(widget, data.user_vote);
                storeVote(reviewId, data.user_vote);
            })
            .catch(function () {
                // Revert optimistic update
                setSummary(widget, prevYes, prevVotedType);
                setVotedState(widget, prevVotedType);

                // Error flash
                btn.classList.add('yayrev-store-vote__btn--error');
                setTimeout(function () {
                    btn.classList.remove('yayrev-store-vote__btn--error');
                }, 1500);
            })
            .finally(function () {
                buttons.forEach(function (b) { b.disabled = false; });
            });
    }

    /** Restore vote state on page load */
    function restoreVoteStates() {
        var votes = getStoredVotes();
        var widgets = document.querySelectorAll('.yayrev-store-vote[data-review-id]');

        widgets.forEach(function (widget) {
            var reviewId = widget.getAttribute('data-review-id');
            var storedType = votes[reviewId] || null;
            if (storedType) {
                setVotedState(widget, storedType);
                // Update summary with personalized text if user voted yes
                if (storedType === 'yes') {
                    var yesCount = getYesCount(widget);
                    if (yesCount > 0) {
                        setSummary(widget, yesCount, 'yes');
                    }
                }
            }
        });
    }

    /** Initialize */
    function init() {
        document.addEventListener('click', handleClick);
        restoreVoteStates();

        // Re-restore vote states after AJAX filter replaces review DOM
        document.addEventListener('yayrev:store_reviews_updated', restoreVoteStates);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
