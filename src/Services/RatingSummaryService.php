<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\ReviewRepository;

defined('ABSPATH') || exit;

/**
 * RatingSummaryService - Provides rating summary data for products
 */
class RatingSummaryService {
    /**
     * Rating summary looks. Classic is the original score-card + horizontal bars;
     * each other value is a body partial under templates/rating-summary/layouts/.
     */
    public const LAYOUTS = ['classic', 'ring', 'badge', 'hero', 'histogram'];

    /**
     * Looks the product-page summary may use. Badge has no distribution bars,
     * and the product page's rating filter lives on those bars, so it is widget-only.
     */
    public const PRODUCT_PAGE_LAYOUTS = ['classic', 'ring', 'hero', 'histogram'];

    /**
     * Colour tokens read by every layout as CSS custom properties
     * (--yayrev-summary-bg / -text / -accent, declared in rating-summary.css):
     * bg = the card/surface, text = type on that surface, accent = the data fill
     * (distribution bars, ring stroke, histogram columns). The Review Overall
     * widget can override them; the product page uses the defaults. Hero band
     * declares its own bg/text defaults in CSS (dark band, white type).
     */
    public const COLOR_DEFAULTS = ['bg' => '#fafafa', 'text' => '#111827', 'accent' => '#fbbf24'];

    /** Looks whose own defaults differ (hero: dark band, white type). Merged over COLOR_DEFAULTS. */
    private const LAYOUT_COLOR_DEFAULTS = ['hero' => ['bg' => '#111827', 'text' => '#ffffff']];

    private SettingsInterface $settings;
    private ReviewRepository $review_repository;
    private RatingTypeService $rating_type_service;

    public function __construct(
        SettingsInterface $settings,
        ReviewRepository $review_repository,
        RatingTypeService $rating_type_service
    ) {
        $this->settings = $settings;
        $this->review_repository = $review_repository;
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Check if rating summary is enabled
     */
    public function is_enabled(): bool {
        return (bool) $this->settings->get('display.show_rating_summary', true);
    }

    /**
     * Check if recommendation percentage should be shown
     */
    public function show_recommendation(): bool {
        return (bool) $this->settings->get('display.show_recommendation_percentage', true);
    }

    /**
     * Check if filter on click is enabled
     */
    public function is_filter_enabled(): bool {
        return (bool) $this->settings->get('display.enable_rating_filter', true);
    }

    /**
     * Product-page summary layout from Settings → Display. Whitelisted against
     * PRODUCT_PAGE_LAYOUTS (badge is widget-only); the Lite build always
     * renders classic whatever the option holds.
     */
    public function get_layout(): string {
        return 'classic';
    }

    /**
     * Resolve a raw layout value (shortcode attr, setting) to a known key.
     *
     * @param string[] $allowed Whitelist for the surface; defaults to every layout.
     */
    public static function normalize_layout(string $layout, array $allowed = self::LAYOUTS): string {
        $layout = strtolower(trim($layout));

        return in_array($layout, $allowed, true) ? $layout : 'classic';
    }

    /**
     * Effective colour defaults for a layout (hero has its own band colours).
     *
     * @return array<string,string>
     */
    public static function color_defaults(string $layout): array {
        return array_merge(self::COLOR_DEFAULTS, self::LAYOUT_COLOR_DEFAULTS[$layout] ?? []);
    }

    /**
     * Inline `style` value overriding the colour custom properties — only for
     * valid hex tokens that differ from the layout's defaults, so default output
     * carries no attribute. Values are sanitized here because the wrapper
     * template accepts `$colors` from any caller.
     *
     * @param array<string,string> $colors Subset of ['bg','text','accent'] => hex colour.
     */
    public static function color_style(array $colors, string $layout = 'classic'): string {
        return self::custom_color_style($colors, self::color_defaults($layout), '--yayrev-summary-');
    }

    /**
     * @param array<string,string> $colors   Token => hex colour.
     * @param array<string,string> $defaults Token => lowercase default hex.
     * @param string               $prefix   Custom property prefix, e.g. '--yayrev-summary-'.
     */
    public static function custom_color_style(array $colors, array $defaults, string $prefix): string {
        $style = '';
        foreach ($defaults as $token => $default) {
            $value = sanitize_hex_color((string) ($colors[$token] ?? ''));
            if ($value && strtolower($value) !== $default) {
                $style .= "{$prefix}{$token}:{$value};";
            }
        }
        return $style;
    }

    /**
     * Whether a layout needs the designs stylesheet on top of rating-summary.css.
     */
    public static function is_custom_layout(string $layout): bool {
        return $layout !== 'classic';
    }

    /**
     * Word grade for an average rating, used by the badge layout.
     *
     * Averages are always on the WooCommerce 1..5 scale (whatever the rating
     * type's display levels), so the thresholds are on average/5:
     * ≥ .90 Excellent, ≥ .80 Great, ≥ .70 Good, ≥ .50 Fair, else Poor.
     * Filter `yayrev_rating_summary_grade` ($label, $ratio, $average).
     */
    public static function grade_label(float $average): string {
        $ratio = $average / 5;

        if ($ratio >= 0.9) {
            $label = __('Excellent', 'yay-customer-reviews-woocommerce');
        } elseif ($ratio >= 0.8) {
            $label = __('Great', 'yay-customer-reviews-woocommerce');
        } elseif ($ratio >= 0.7) {
            $label = __('Good', 'yay-customer-reviews-woocommerce');
        } elseif ($ratio >= 0.5) {
            $label = __('Fair', 'yay-customer-reviews-woocommerce');
        } else {
            $label = __('Poor', 'yay-customer-reviews-woocommerce');
        }

        return (string) apply_filters('yayrev_rating_summary_grade', $label, $ratio, $average);
    }

    /**
     * Get complete summary data for a product
     */
    public function get_summary_data(int $product_id): array {
        $average_rating = $this->review_repository->get_average_rating($product_id);
        $distribution = $this->review_repository->get_rating_distribution($product_id);
        $total_reviews = array_sum($distribution);
        $rating_type = $this->rating_type_service->get_for_product($product_id);
        $levels = (int) ($rating_type['levels'] ?? 5);

        // Calculate percentages for each rating
        $percentages = [];
        foreach ($distribution as $rating => $count) {
            $percentages[$rating] = $total_reviews > 0 ? round(($count / $total_reviews) * 100) : 0;
        }

        // Calculate recommendation percentage based on rating type levels
        $recommendation_pct = $this->calculate_recommendation_pct($distribution, $levels, $total_reviews);

        // Get display icons for the rating type
        $display_icons = $this->rating_type_service->get_display_icons($rating_type);

        // Get fill percentages for partial icon display (progressive mode)
        $fill_percentages = $this->rating_type_service->get_fill_percentages($average_rating, $levels);

        // Convert distribution to match rating type levels if needed
        $adjusted_distribution = $this->adjust_distribution_for_levels($distribution, $levels);
        $adjusted_percentages = [];
        $adjusted_total = array_sum($adjusted_distribution);
        foreach ($adjusted_distribution as $level => $count) {
            $adjusted_percentages[$level] = $adjusted_total > 0 ? round(($count / $adjusted_total) * 100) : 0;
        }

        return [
            'average_rating' => $average_rating,
            'total_reviews' => $total_reviews,
            'distribution' => $adjusted_distribution,
            'percentages' => $adjusted_percentages,
            'recommendation_pct' => $recommendation_pct,
            'rating_type' => $rating_type,
            'display_icons' => $display_icons,
            'fill_percentages' => $fill_percentages,
            'levels' => $levels,
            'has_reviews' => $total_reviews > 0,
        ];
    }

    /**
     * Calculate recommendation percentage based on rating type levels
     * For 5-level: 4-5 stars (top 2) are recommended
     * For 4-level: 3-4 (top 2) are recommended
     * For 3-level: only level 3 (top 1) is recommended
     */
    private function calculate_recommendation_pct(array $distribution, int $levels, int $total): int {
        if ($total === 0) {
            return 0;
        }

        // Define threshold: minimum WC rating considered "recommended"
        // 5-level: 4+ (top 2), 4-level: 4+ maps to level 3+, 3-level: 5 maps to level 3
        $thresholds = [3 => 5, 4 => 4, 5 => 4];
        $threshold = $thresholds[$levels] ?? 4;

        $positive_count = 0;
        foreach ($distribution as $rating => $count) {
            if ($rating >= $threshold) {
                $positive_count += $count;
            }
        }

        return (int) round(($positive_count / $total) * 100);
    }

    /**
     * Adjust distribution for custom rating levels (2, 3, or 4 levels)
     */
    private function adjust_distribution_for_levels(array $distribution, int $levels): array {
        if ($levels === 5) {
            return $distribution;
        }

        $adjusted = [];

        if ($levels === 2) {
            // Map 5-star to 2 levels: 1-2 → 1 (negative), 3-5 → 2 (positive)
            $adjusted[1] = ($distribution[1] ?? 0) + ($distribution[2] ?? 0);
            $adjusted[2] = ($distribution[3] ?? 0) + ($distribution[4] ?? 0) + ($distribution[5] ?? 0);
        } elseif ($levels === 3) {
            // Map 5-star to 3 levels: 1-2 → 1, 3 → 2, 4-5 → 3
            $adjusted[1] = ($distribution[1] ?? 0) + ($distribution[2] ?? 0);
            $adjusted[2] = $distribution[3] ?? 0;
            $adjusted[3] = ($distribution[4] ?? 0) + ($distribution[5] ?? 0);
        } elseif ($levels === 4) {
            // Map 5-star to 4 levels: 1 → 1, 2-3 → 2, 4 → 3, 5 → 4
            $adjusted[1] = $distribution[1] ?? 0;
            $adjusted[2] = ($distribution[2] ?? 0) + ($distribution[3] ?? 0);
            $adjusted[3] = $distribution[4] ?? 0;
            $adjusted[4] = $distribution[5] ?? 0;
        }

        return $adjusted;
    }

    /**
     * Get icon for a specific level
     */
    public function get_icon_for_level(int $level, array $rating_type): string {
        $icons = $this->rating_type_service->get_display_icons($rating_type);
        return $icons[$level] ?? '⭐';
    }

    /**
     * Get label for a specific level
     */
    public function get_label_for_level(int $level, array $rating_type): string {
        $labels = $this->rating_type_service->get_display_labels($rating_type);
        return $labels[$level] ?? '';
    }

    /**
     * Get filtered reviews count message
     */
    public function get_reviews_count_text(int $count): string {
        return sprintf(
            _n(
                'Based on %s review',
                'Based on %s reviews',
                $count,
                'yay-customer-reviews-woocommerce'
            ),
            number_format_i18n($count)
        );
    }

    /**
     * Get recommendation text
     */
    public function get_recommendation_text(int $percentage): string {
        return sprintf(
            __('%d%% would recommend', 'yay-customer-reviews-woocommerce'),
            $percentage
        );
    }
}
