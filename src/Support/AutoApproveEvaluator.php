<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Evaluates auto-approve condition groups for guest reviews.
 *
 * Groups use OR logic (a review passes if any group matches).
 * Criteria within a group use AND logic (all must pass).
 */
class AutoApproveEvaluator {
    public const MIN_RATING_3 = 'min_rating_3';
    public const MIN_RATING_4 = 'min_rating_4';
    public const MIN_RATING_5 = 'min_rating_5';
    public const MIN_MEDIA_2 = 'min_media_2';
    public const MIN_MEDIA_3 = 'min_media_3';
    public const LONG_REVIEW = 'long_review';

    /**
     * Returns true if any group contains a media-count criterion.
     */
    public function has_media_criteria(array $groups): bool {
        foreach ($groups as $group) {
            foreach ($group['criteria'] ?? [] as $criterion) {
                if (str_starts_with((string) $criterion, 'min_media')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Returns true if the review satisfies at least one condition group.
     *
     * @param array $comment_data Raw comment data from WordPress
     * @param array $groups       Saved condition groups: [{ criteria: string[] }, ...]
     */
    public function should_auto_approve(array $comment_data, array $groups): bool {
        if (empty($groups)) {
            return false;
        }

        foreach ($groups as $group) {
            if ($this->group_passes($group, $comment_data)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A group passes only when ALL its criteria pass.
     */
    private function group_passes(array $group, array $comment_data): bool {
        $criteria = $group['criteria'] ?? [];
        if (empty($criteria)) {
            return false;
        }

        foreach ($criteria as $criterion) {
            if (!$this->criterion_passes((string) $criterion, $comment_data)) {
                return false;
            }
        }

        return true;
    }

    private function criterion_passes(string $criterion, array $comment_data): bool {
        switch ($criterion) {
            case self::MIN_RATING_3: return $this->check_min_rating(3, $comment_data);
            case self::MIN_RATING_4: return $this->check_min_rating(4, $comment_data);
            case self::MIN_RATING_5: return $this->check_min_rating(5, $comment_data);
            case self::MIN_MEDIA_2:  return $this->check_min_media(2, $comment_data);
            case self::MIN_MEDIA_3:  return $this->check_min_media(3, $comment_data);
            case self::LONG_REVIEW:  return $this->check_long_review($comment_data);
            default:                 return false;
        }
    }

    /**
     * Rating is captured into comment_data['yayrev_rating'] during preprocess_comment.
     * Falls back to $_POST['rating'] for safety.
     */
    private function check_min_rating(int $min, array $comment_data): bool {
        if (isset($comment_data['yayrev_rating'])) {
            $rating = (int) $comment_data['yayrev_rating'];
        } else {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $rating = isset($_POST['rating']) ? (int) wp_unslash($_POST['rating']) : 0;
        }
        return $rating >= $min;
    }

    private function check_min_media(int $min, array $comment_data): bool {
        // File count is captured into comment_data['yayrev_media_count'] during preprocess_comment
        // from $_FILES, where it's available for standard multipart form submissions.
        return ((int) ($comment_data['yayrev_media_count'] ?? 0)) >= $min;
    }

    private function check_long_review(array $comment_data): bool {
        $content = strip_tags($comment_data['comment_content'] ?? '');
        return str_word_count(trim($content)) >= 50;
    }
}
