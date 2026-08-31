/**
 * YayRev Survey — client-side condition evaluation (step mode).
 *
 * Mirrors SurveyPublicService's server-side answer-shape rules and the
 * forward-only jump invariant already enforced when the form was built
 */
(function () {
    'use strict';

    function ruleMatches(rule, answerValue) {
        var cond = rule.if || {};
        var operator = cond.operator;

        if (answerValue === null || answerValue === undefined) {
            return false;
        }

        if (operator === 'in_range') {
            var num = Number(answerValue);
            return !isNaN(num) && num >= cond.min && num <= cond.max;
        }

        if (operator === 'contains') {
            var list = Array.isArray(answerValue) ? answerValue : [answerValue];
            return list.indexOf(cond.value) !== -1;
        }

        if (operator === 'equals') {
            return String(answerValue) === String(cond.value);
        }

        if (operator === 'not_equals') {
            return String(answerValue) !== String(cond.value);
        }

        return false;
    }

    /**
     * @param {Object} question Current question (with .conditions, possibly null).
     * @param {*} answerValue The value just given for this question.
     * @param {Array} allQuestions Full ordered question list for the form.
     * @return {{action: string, targetQuestionId: (number|null)}}
     */
    function resolveNext(question, answerValue, allQuestions) {
        var conditions = question.conditions;
        var currentIndex = allQuestions.findIndex(function (q) { return q.id === question.id; });

        var then = null;
        if (conditions && Array.isArray(conditions.rules)) {
            for (var i = 0; i < conditions.rules.length; i++) {
                if (ruleMatches(conditions.rules[i], answerValue)) {
                    then = conditions.rules[i].then;
                    break;
                }
            }
        }
        if (!then) {
            then = (conditions && conditions.default) || { action: 'next' };
        }

        if (then.action === 'end_survey') {
            return { action: 'end_survey', targetQuestionId: null };
        }

        if (then.action === 'goto') {
            var targetIndex = allQuestions.findIndex(function (q) {
                return String(q.id) === String(then.target_question_id);
            });
            // Defensive: a stale/invalid target (shouldn't happen — Part 2 enforces
            // forward-only targets server-side) falls back to the next question.
            if (targetIndex !== -1 && targetIndex > currentIndex) {
                return { action: 'goto', targetQuestionId: allQuestions[targetIndex].id };
            }
        }

        var nextIndex = currentIndex + 1;
        if (nextIndex >= allQuestions.length) {
            return { action: 'end_survey', targetQuestionId: null };
        }
        return { action: 'next', targetQuestionId: allQuestions[nextIndex].id };
    }

    window.YayRevSurveyConditions = {
        resolveNext: resolveNext,
    };
})();
