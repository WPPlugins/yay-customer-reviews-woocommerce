<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\RatingSummaryService;
use YayRev\Services\ReviewFilterService;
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
    private ReviewFilterService $filter_service;

    public function __construct(
        SettingsInterface $settings,
        RatingSummaryService $summary_service,
        ReviewRepository $review_repository,
        ReviewFilterService $filter_service
    ) {
        $this->settings = $settings;
        $this->summary_service = $summary_service;
        $this->review_repository = $review_repository;
        $this->filter_service = $filter_service;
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
    public function invalidate_cache_on_review(int $comment_id, $comment_approved): void {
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
        Cache::invalidate_dashboard();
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
                    'layout' => $this->summary_service->get_layout(),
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
        if (!$this->filter_bar_shows()) {
            return;
        }

        $filter_settings = $this->filter_bar_settings();
        $default_sort = $this->filter_service->get_default_sort();

        // Parse current filter state from URL
        $current = [
            'ratings' => isset($_GET['ratings']) ? array_map('absint', explode(',', sanitize_text_field($_GET['ratings']))) : [],
            'content_length' => sanitize_key($_GET['content_length'] ?? ''),
            'time_period' => sanitize_key($_GET['time_period'] ?? ''),
            'verified_only' => isset($_GET['verified_only']) && $_GET['verified_only'] === '1',
            'has_media' => isset($_GET['has_media']) && $_GET['has_media'] === '1',
            'has_reply' => isset($_GET['has_reply']) && $_GET['has_reply'] === '1',
            'same_country' => isset($_GET['same_country']) && $_GET['same_country'] === '1',
            'sort_by' => sanitize_key($_GET['sort_by'] ?? '') ?: $default_sort,
        ];

        yayrev_get_template('review-display/filter-bar.php', [
            'product_id' => $product_id,
            'summary' => $summary,
            'current' => $current,
            'filter_settings' => $filter_settings,
            'default_sort' => $default_sort,
        ]);
    }

    private function filter_bar_shows(): bool {
        return $this->settings->get('filter_bar.enabled', true) && array_filter($this->filter_bar_settings());
    }

    private function filter_bar_settings(): array {
        return [
            'sort_by' => (bool) $this->settings->get('filter_bar.sort_by', true),
            'time_period' => (bool) $this->settings->get('filter_bar.time_period', true),
            'content_length' => (bool) $this->settings->get('filter_bar.content_length', true),
            'verified_only' => (bool) $this->settings->get('filter_bar.verified_only', true),
            'has_media' => (bool) $this->settings->get('filter_bar.has_media', true),
            'has_reply' => (bool) $this->settings->get('filter_bar.has_reply', true),
            'same_country' => (bool) $this->settings->get('filter_bar.same_country', true),
        ];
    }

    /**
     * Render AI summary below rating summary
     */
    private function render_ai_summary(int $product_id): void {
        $ai_service = yayrev_get_service(AISummaryService::class);
        if (!$ai_service || $ai_service->get_settings()['placement'] === 'under_summary') {
            return;
        }

        $summary = $ai_service->get_displayable_summary($product_id);
        if (!$summary) {
            return;
        }

        // The Customers say card takes the topic chips unless the filter bar holds them; either way the separate box stays out.
        $chips = [];
        $topics = yayrev_get_service(CustomersSayHooks::class);
        if ($topics && $ai_service->get_settings()['card_style'] === 'customers_say') {
            $chips = $topics->attach_to_ai_card($product_id, !$this->filter_bar_shows());
        }

        echo $ai_service->render_card($summary, $product_id, 'full', $chips); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }

    /**
     * AI summary under the product summary, when that place is chosen (classic or compact card, no chips)
     */
    public function render_ai_summary_under_product_summary(): void {
        $product = yayrev_get_current_product();
        $ai_service = yayrev_get_service(AISummaryService::class);
        if (!$product || !$ai_service || $ai_service->get_settings()['placement'] !== 'under_summary') {
            return;
        }

        $summary = $ai_service->get_displayable_summary($product->get_id());
        if ($summary) {
            echo $ai_service->render_card($summary, $product->get_id(), 'compact'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
            // The Review Topics box in the tab keeps its chips but not a second summary sentence.
            $topics = yayrev_get_service(CustomersSayHooks::class);
            if ($topics) {
                $topics->ai_summary_shown_elsewhere();
            }
        }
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

        // CSS (shared with the Review Overall widget)
        yayrev_enqueue_rating_summary_styles($this->summary_service->get_layout());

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
}
