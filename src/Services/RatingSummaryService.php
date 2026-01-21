<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\ReviewRepository;

defined('ABSPATH') || exit;

/**
 * RatingSummaryService - Provides rating summary data for products
 */
class RatingSummaryService {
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
