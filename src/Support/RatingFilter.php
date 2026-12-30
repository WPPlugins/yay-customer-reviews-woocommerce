<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Rating filter modes: "at least N stars" (min) or "exactly N stars" (exact).
 *
 * Maps a star value and a mode onto the two args the review queries already
 * take: `min_rating` (>= N) and `rating` (= N). Shared by the widget shortcodes
 * and their REST filter routes.
 */
final class RatingFilter {
    public const MODE_MIN   = 'min';
    public const MODE_EXACT = 'exact';

    /**
     * Anything other than exactly 'exact' reads as 'min', the default.
     *
     * @param mixed $mode Raw value from a shortcode attribute, request or setting.
     */
    public static function normalize_mode($mode): string {
        return $mode === self::MODE_EXACT ? self::MODE_EXACT : self::MODE_MIN;
    }

    /**
     * Query args for a star value in a mode.
     *
     * In 'min' mode a shopper's exact choice narrows the list further; in
     * 'exact' mode the widget already shows one rating, so that choice is ignored.
     *
     * @param int    $stars         Star value, 0 = no filter.
     * @param string $mode          'min' or 'exact'.
     * @param int    $shopper_exact Exact rating the shopper picked, 0 = none.
     * @return array{min_rating:int, rating:int}
     */
    public static function to_query_args(int $stars, string $mode, int $shopper_exact = 0): array {
        $stars         = max(0, min(5, $stars));
        $shopper_exact = max(0, min(5, $shopper_exact));

        if (self::normalize_mode($mode) === self::MODE_EXACT) {
            return ['min_rating' => 0, 'rating' => $stars];
        }

        return ['min_rating' => $stars, 'rating' => $shopper_exact];
    }
}
