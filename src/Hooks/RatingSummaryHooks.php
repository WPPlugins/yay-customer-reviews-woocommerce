<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\RatingSummaryService;
use YayRev\Repositories\ReviewRepository;
use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * RatingSummaryHooks - Renders rating summary on product pages
 */
class RatingSummaryHooks {
    private SettingsInterface $settings;
    private RatingSummaryService $summary_service;
    private ReviewRepository $review_repository;

    public function __construct(
        SettingsInterface $settings,
        RatingSummaryService $summary_service,
        ReviewRepository $review_repository
    ) {
        $this->settings = $settings;
        $this->summary_service = $summary_service;
        $this->review_repository = $review_repository;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        if (!$this->summary_service->is_enabled()) {
            return;
        }

        // Render via reviews tab modification (injects summary at top of reviews tab)
        add_action('yayrev_before_reviews_list', [$this, 'modify_reviews_tab']);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Handle rating filter via comments_clauses (modifies SQL query for proper pagination)
        add_filter('comments_clauses', [$this, 'filter_reviews_by_rating'], 10, 2);

        // Invalidate cache when reviews are added/deleted
        add_action('comment_post', [$this, 'invalidate_cache_on_review'], 100, 2);
        add_action('delete_comment', [$this, 'invalidate_cache_on_delete']);
        add_action('wp_set_comment_status', [$this, 'invalidate_cache_on_status_change'], 10, 2);
    }

    /**
     * Invalidate rating cache when a new review is posted
     */
    public function invalidate_cache_on_review(int $comment_id, int $comment_approved): void {
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $this->review_repository->invalidate_rating_cache((int) $comment->comment_post_ID);
        $this->invalidate_analytics_cache();
    }

    /**
     * Invalidate rating cache when a review is deleted
     */
    public function invalidate_cache_on_delete(int $comment_id): void {
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $this->review_repository->invalidate_rating_cache((int) $comment->comment_post_ID);
        $this->invalidate_analytics_cache();
    }

    /**
     * Invalidate rating cache when review status changes (approved/unapproved)
     */
    public function invalidate_cache_on_status_change(int $comment_id, string $status): void {
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $this->review_repository->invalidate_rating_cache((int) $comment->comment_post_ID);
        $this->invalidate_analytics_cache();
    }

    /**
     * Invalidate all analytics-related caches
     */
    private function invalidate_analytics_cache(): void {
        Cache::invalidate_analytics();
        Cache::delete_pattern('dashboard_*');
        Cache::delete_pattern('review_overview_*');
        Cache::delete_pattern('rating_dist_*');
    }

    /**
     * Modify reviews tab to include summary at top
     */
    public function modify_reviews_tab(): void {
        $product = yayrev_get_current_product();

        if ($product) {
            $product_id = $product->get_id();
            $summary_data = $this->summary_service->get_summary_data($product_id);

            if ($summary_data['has_reviews']) {
                $args = [
                    'summary' => $summary_data,
                    'product_id' => $product_id,
                    'show_recommendation' => $this->summary_service->show_recommendation(),
                    'filter_enabled' => $this->summary_service->is_filter_enabled(),
                    'current_filter' => isset($_GET['rating_filter']) ? absint($_GET['rating_filter']) : 0,
                ];

                yayrev_get_template('rating-summary/rating-summary.php', $args);

                
                // Render filter bar after rating summary
                $this->render_filter_bar($product_id, $summary_data);
            }
        }
    }

    /**
     * Render filter bar below rating summary
     */
    private function render_filter_bar(int $product_id, array $summary): void {
        // Check if filter bar is enabled
        if (!$this->settings->get('filter_bar.enabled', true)) {
            return;
        }

        // Get enabled filter criteria
        $filter_settings = [
            'sort_by' => (bool) $this->settings->get('filter_bar.sort_by', true),
            'time_period' => (bool) $this->settings->get('filter_bar.time_period', true),
            'content_length' => (bool) $this->settings->get('filter_bar.content_length', true),
            'verified_only' => (bool) $this->settings->get('filter_bar.verified_only', true),
            'has_media' => (bool) $this->settings->get('filter_bar.has_media', true),
            'has_reply' => (bool) $this->settings->get('filter_bar.has_reply', true),
            'same_country' => (bool) $this->settings->get('filter_bar.same_country', true),
        ];

        // If no criteria enabled, don't render filter bar
        if (!array_filter($filter_settings)) {
            return;
        }

        // Parse current filter state from URL
        $current = [
            'ratings' => isset($_GET['ratings']) ? array_map('absint', explode(',', sanitize_text_field($_GET['ratings']))) : [],
            'content_length' => sanitize_key($_GET['content_length'] ?? ''),
            'time_period' => sanitize_key($_GET['time_period'] ?? ''),
            'verified_only' => isset($_GET['verified_only']) && $_GET['verified_only'] === '1',
            'has_media' => isset($_GET['has_media']) && $_GET['has_media'] === '1',
            'has_reply' => isset($_GET['has_reply']) && $_GET['has_reply'] === '1',
            'same_country' => isset($_GET['same_country']) && $_GET['same_country'] === '1',
            'sort_by' => sanitize_key($_GET['sort_by'] ?? 'recent'),
        ];

        yayrev_get_template('review-display/filter-bar.php', [
            'product_id' => $product_id,
            'summary' => $summary,
            'current' => $current,
            'filter_settings' => $filter_settings,
        ]);
    }

    /**
     * Render AI summary below rating summary
     */
    private function render_ai_summary(int $product_id): void {
        // Get AISummaryService from container
        $container = \YayRev\Container::get_instance();
        if (!$container->has(AISummaryService::class)) {
            return;
        }

        $ai_service = $container->get(AISummaryService::class);

        if (!$ai_service->is_enabled()) {
            return;
        }

        $summary = $ai_service->get_summary($product_id);

        if (!$summary) {
            return;
        }

        $hide_negative = (bool) $this->settings->get('ai_summary.hide_negative', true);
        if ($hide_negative && ($summary['sentiment'] ?? '') === 'negative') {
            return;
        }

        yayrev_get_template('rating-summary/ai-summary.php', [
            'summary' => $summary,
            'product_id' => $product_id,
        ]);
    }

    /**
     * Filter reviews by rating when rating_filter param is present
     * Uses comments_clauses to modify SQL query for proper pagination
     *
     * @param array             $clauses SQL clauses array
     * @param \WP_Comment_Query $query   Comment query object
     * @return array Modified clauses
     */
    public function filter_reviews_by_rating(array $clauses, \WP_Comment_Query $query): array {
        global $wpdb;

        // Skip admin
        if (is_admin()) {
            return $clauses;
        }

        // Check if rating_filter param exists
        if (!isset($_GET['rating_filter'])) {
            return $clauses;
        }

        $display_level = absint($_GET['rating_filter']);
        $levels = isset($_GET['rating_levels']) ? absint($_GET['rating_levels']) : 5;

        // Validate levels (only 2, 3, 4, or 5 are supported)
        if (!in_array($levels, [2, 3, 4, 5], true)) {
            $levels = 5;
        }

        // Validate display level
        if ($display_level < 1 || $display_level > $levels) {
            return $clauses;
        }

        // Get post_id from query vars
        $query_vars = $query->query_vars;
        $post_id = $query_vars['post_id'] ?? $query_vars['post_ID'] ?? 0;

        // Only apply to product pages
        if (empty($post_id) || get_post_type($post_id) !== 'product') {
            return $clauses;
        }

        // Convert display level to WC rating(s) based on level system
        $wc_ratings = $this->get_wc_ratings_for_level($display_level, $levels);

        // Add JOIN to commentmeta table
        $clauses['join'] .= " INNER JOIN {$wpdb->commentmeta} AS rating_meta ON {$wpdb->comments}.comment_ID = rating_meta.comment_id";

        // Add WHERE clause for rating filter (supports multiple ratings)
        if (count($wc_ratings) === 1) {
            $clauses['where'] .= $wpdb->prepare(
                " AND rating_meta.meta_key = 'rating' AND rating_meta.meta_value = %d",
                $wc_ratings[0]
            );
        } else {
            $placeholders = implode(',', array_fill(0, count($wc_ratings), '%d'));
            $clauses['where'] .= $wpdb->prepare(
                " AND rating_meta.meta_key = 'rating' AND rating_meta.meta_value IN ($placeholders)",
                ...$wc_ratings
            );
        }

        return $clauses;
    }

    /**
     * Convert display level to WC ratings based on level system
     * Mirrors the mapping in RatingSummaryService::adjust_distribution_for_levels
     *
     * @param int $level  Display level (1 to $levels)
     * @param int $levels Number of levels (2, 3, 4, or 5)
     * @return array WC rating values (1-5)
     */
    private function get_wc_ratings_for_level(int $level, int $levels): array {
        if ($levels === 5) {
            return [$level];
        }

        if ($levels === 2) {
            // Map 2 levels to 5-star: 1 → [1,2], 2 → [3,4,5]
            switch ($level) {
                case 1:
                    return [1, 2];
                case 2:
                    return [3, 4, 5];
                default:
                    return [$level];
            }
        }

        if ($levels === 3) {
            // Map 3 levels to 5-star: 1 → [1,2], 2 → [3], 3 → [4,5]
            switch ($level) {
                case 1:
                    return [1, 2];
                case 2:
                    return [3];
                case 3:
                    return [4, 5];
                default:
                    return [$level];
            }
        }

        if ($levels === 4) {
            // Map 4 levels to 5-star: 1 → [1], 2 → [2,3], 3 → [4], 4 → [5]
            switch ($level) {
                case 1:
                    return [1];
                case 2:
                    return [2, 3];
                case 3:
                    return [4];
                case 4:
                    return [5];
                default:
                    return [$level];
            }
        }

        return [$level];
    }

    /**
     * Enqueue rating summary assets
     */
    public function enqueue_assets(): void {
        if (!is_product()) {
            return;
        }

        $product = yayrev_get_current_product();
        if (!$product) {
            return;
        }

        // Check if summary should be shown
        $summary_data = $this->summary_service->get_summary_data($product->get_id());
        if (!$summary_data['has_reviews']) {
            return;
        }

        // CSS
        wp_enqueue_style(
            'yayrev-rating-summary',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/rating-summary.css',
            [],
            YAYREV_VERSION
        );

        // AI Summary CSS (enqueue if feature enabled)
        $this->maybe_enqueue_ai_summary_css($product->get_id());

        // JS (only if filter is enabled)
        if ($this->summary_service->is_filter_enabled()) {
            wp_enqueue_script(
                'yayrev-rating-summary',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/rating-summary.js',
                [],
                YAYREV_VERSION,
                true
            );

            wp_localize_script('yayrev-rating-summary', 'yayrevRatingSummary', [
                'currentFilter' => isset($_GET['rating_filter']) ? absint($_GET['rating_filter']) : 0,
                'i18n' => [
                    'showingAll' => __('Showing all reviews', 'yay-customer-reviews-woocommerce'),
                    'showingFiltered' => __('Showing %s-star reviews', 'yay-customer-reviews-woocommerce'),
                    'clearFilter' => __('Clear filter', 'yay-customer-reviews-woocommerce'),
                ],
            ]);
        }
    }

    /**
     * Conditionally enqueue AI summary CSS
     */
    private function maybe_enqueue_ai_summary_css(int $product_id): void {
        $container = \YayRev\Container::get_instance();
        if (!$container->has(AISummaryService::class)) {
            return;
        }

        $ai_service = $container->get(AISummaryService::class);

        if (!$ai_service->is_enabled()) {
            return;
        }

        // Check if product has an AI summary
        $summary = $ai_service->get_summary($product_id);
        if (!$summary) {
            return;
        }

        $hide_negative = (bool) $this->settings->get('ai_summary.hide_negative', true);
        if ($hide_negative && ($summary['sentiment'] ?? '') === 'negative') {
            return;
        }

        wp_enqueue_style(
            'yayrev-ai-summary',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/ai-summary.css',
            ['yayrev-rating-summary'],
            YAYREV_VERSION
        );
    }
}
