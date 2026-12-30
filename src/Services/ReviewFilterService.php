<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Http\Requests\ReviewFilterRequest;
use YayRev\Models\ReviewMeta;
defined('ABSPATH') || exit;

/**
 * ReviewFilterService - Handles review filtering queries and HTML rendering
 *
 * Builds WP_Comment_Query with multiple filter conditions and renders
 * server-side HTML using existing WooCommerce templates.
 */
class ReviewFilterService {

    private SettingsInterface $settings;

    /**
     * Current filter request for SQL clause modifications
     */
    private ?ReviewFilterRequest $current_request = null;

    /**
     * First-paint page and the cpage query var it replaces while the list renders
     */
    private int $list_page = 1;

    /** @var mixed */
    private $original_cpage = '';

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Apply URL-based filters for initial page load
     * Hooks into both query args and SQL clauses for complete filtering
     *
     * @param int $product_id Product ID
     * @param int $per_page Reviews per page
     * @return bool True if filters were applied
     */
    public function apply_url_filters(int $product_id, int $per_page = 10): bool {
        $request = ReviewFilterRequest::from_url($product_id, $per_page, $this->get_default_sort());
        if (!$request) {
            return false;
        }

        // Validate the request
        $request->validate();

        // Store request for filter hooks
        $this->current_request = $request;

        // Hook into query args for sort, meta_query, date_query
        add_filter('comments_template_query_args', [$this, 'apply_url_query_args'], 10, 1);

        // Hook into SQL clauses for content_length, has_reply, pinned
        add_filter('comments_clauses', [$this, 'apply_sql_filters'], 10, 2);

        return true;
    }

    /**
     * Apply URL filter query args (sort, meta_query, date_query)
     *
     * @param array $args Comment query args
     * @return array Modified args
     */
    public function apply_url_query_args(array $args): array {
        if (!$this->current_request) {
            return $args;
        }

        // Build and apply meta_query
        $meta_query = $this->build_meta_query($this->current_request);
        if (!empty($meta_query)) {
            // Merge with existing meta_query if present
            if (!empty($args['meta_query'])) {
                $args['meta_query'] = array_merge(['relation' => 'AND'], $args['meta_query'], $meta_query);
            } else {
                $args['meta_query'] = $meta_query;
            }
        }

        // Apply date filter
        if ($this->current_request->time_period) {
            $args['date_query'] = $this->get_date_query($this->current_request->time_period);
        }

        $args = $this->apply_sort($args, $this->current_request->sort_by);

        $this->original_cpage = get_query_var('cpage');
        $per_page = max(1, (int) ($args['number'] ?? 0) ?: $this->current_request->per_page);
        $page = max(1, (int) $this->original_cpage ?: $this->current_request->page);
        if ($page > 1) {
            $count_args = array_merge($args, [
                'count' => true,
                'number' => 0,
                'offset' => 0,
                'cache_domain' => $this->sql_filters_cache_domain($this->current_request),
            ]);
            $page = min($page, max(1, (int) ceil((int) get_comments($count_args) / $per_page)));

            // The helpful sort removed itself after the count query
            if ($this->current_request->sort_by === 'helpful') {
                add_filter('comments_clauses', [$this, 'helpful_sort_clauses'], 11, 2);
            }
        }
        $args['offset'] = ($page - 1) * $per_page;
        $this->list_page = $page;

        return $args;
    }

    /**
     * Point core's comment pagination at the rendered page
     */
    public function begin_list_page(): void {
        if ($this->current_request) {
            set_query_var('cpage', get_comment_pages_count() > 1 ? $this->list_page : $this->original_cpage);
        }
    }

    /**
     * Put the cpage query var back once the list is rendered
     */
    public function end_list_page(): void {
        if ($this->current_request) {
            // Block themes print rel=canonical after the list, and core builds it from cpage
            set_query_var('cpage', $this->original_cpage);
        }
    }

    /**
     * Check if URL filters are currently active
     */
    public function has_active_url_filters(): bool {
        return $this->current_request !== null;
    }

    /**
     * How many reviews the URL filters leave, for the "Customer reviews N" heading
     * on first paint. Null when no URL filters apply to this product.
     */
    public function get_url_filtered_total(int $product_id): ?int {
        if (!$this->current_request || $this->current_request->product_id !== $product_id) {
            return null;
        }

        $args = [
            'post_id' => $product_id,
            'type' => 'review',
            'status' => 'approve',
            'parent' => 0,
            'fields' => 'ids',
            'number' => 0,
            'cache_domain' => $this->sql_filters_cache_domain($this->current_request),
        ];

        $meta_query = $this->build_meta_query($this->current_request);
        if (!empty($meta_query)) {
            $args['meta_query'] = $meta_query;
        }
        if ($this->current_request->time_period) {
            $args['date_query'] = $this->get_date_query($this->current_request->time_period);
        }

        // apply_url_filters() attached apply_sql_filters, which adds the SQL-level filters.
        return count(get_comments($args));
    }

    /**
     * WP_Comment_Query caches results by its query vars alone, so SQL that
     * apply_sql_filters() adds (topics, has_reply, content_length) would otherwise
     * share a cache entry with the same query run unfiltered.
     */
    private function sql_filters_cache_domain(ReviewFilterRequest $request): string {
        return 'yayrev_filters_' . md5((string) wp_json_encode(get_object_vars($request)));
    }

    /**
     * Get filtered reviews with pagination info
     *
     * @param ReviewFilterRequest $request Filter parameters
     * @return array{comments: array, total: int, pages: int, current_page: int}
     */
    public function get_filtered_reviews(ReviewFilterRequest $request): array {
        $base_args = [
            'post_id' => $request->product_id,
            'type' => 'review',
            'status' => 'approve',
            'parent' => 0, // Only top-level reviews, not replies
        ];

        // Apply sorting
        $base_args = $this->apply_sort($base_args, $request->sort_by);

        // Build meta_query for filters
        $meta_query = $this->build_meta_query($request);
        if (!empty($meta_query)) {
            $base_args['meta_query'] = $meta_query;
        }

        // Apply date filter
        if ($request->time_period) {
            $base_args['date_query'] = $this->get_date_query($request->time_period);
        }

        // Store request for SQL clause filter and add hook
        $this->current_request = $request;
        add_filter('comments_clauses', [$this, 'apply_sql_filters'], 10, 2);

        // Flush comment cache to ensure fresh results with filters
        // wp_suspend_cache_addition only prevents writes, not reads from existing cache
        $this->flush_comment_cache_for_product($request->product_id);

        try {
            // First, get total count to clamp the page
            $count_args = $base_args;
            $count_args['count'] = true;
            $count_args['update_comment_meta_cache'] = false;
            $count_args['update_comment_post_cache'] = false;
            $total = (int) get_comments($count_args);

            // Re-add helpful sort filter - it self-removes after the count query above,
            // but the data query below still needs it for correct ordering
            if ($request->sort_by === 'helpful') {
                add_filter('comments_clauses', [$this, 'helpful_sort_clauses'], 11, 2);
            }

            // Calculate total pages
            $total_pages = max(1, (int) ceil($total / $request->per_page));

            $current_page = min($request->page, $total_pages); // Clamp to valid range

            $args = $base_args;
            $args['number'] = $request->per_page;
            $args['offset'] = ($current_page - 1) * $request->per_page;
            $args['update_comment_meta_cache'] = false;
            $args['update_comment_post_cache'] = false;
            $comments = get_comments($args);
        } finally {
            // Guarantee filter cleanup even on exception
            remove_filter('comments_clauses', [$this, 'apply_sql_filters'], 10);
            remove_filter('comments_clauses', [$this, 'helpful_sort_clauses'], 11);
            $this->current_request = null;
        }

        return [
            'comments' => $comments,
            'total' => (int) $total,
            'pages' => $total_pages,
            'current_page' => $current_page,
        ];
    }

    /**
     * Apply SQL-level filters for content_length, has_reply, and badge ordering
     *
     * @param array $clauses SQL clauses
     * @param \WP_Comment_Query $query Query object
     * @return array Modified clauses
     */
    public function apply_sql_filters(array $clauses, \WP_Comment_Query $query): array {
        global $wpdb;

        if (!$this->current_request) {
            return $clauses;
        }

        // Skip for child comments (replies) - only filter top-level reviews
        // This prevents filters like has_reply from breaking reply loading
        $query_vars = $query->query_vars;
        $parent = $query_vars['parent'] ?? null;
        if (!empty($parent)) {
            return $clauses;
        }

        // Content length filter using word count (spaces + 1)
        if ($this->current_request->content_length) {
            $word_count_sql = "(LENGTH(TRIM({$wpdb->comments}.comment_content)) - LENGTH(REPLACE(TRIM({$wpdb->comments}.comment_content), ' ', '')) + 1)";

            if ($this->current_request->content_length === 'brief') {
                $clauses['where'] .= " AND {$word_count_sql} < 2";
            } elseif ($this->current_request->content_length === 'detailed') {
                $clauses['where'] .= " AND {$word_count_sql} > 75";
            }
        }

        // Has reply filter using EXISTS subquery
        if ($this->current_request->has_reply) {
            $clauses['where'] .= $wpdb->prepare(
                " AND EXISTS (
                    SELECT 1 FROM {$wpdb->comments} c2
                    WHERE c2.comment_parent = {$wpdb->comments}.comment_ID
                    AND c2.comment_approved = %s
                )",
                '1'
            );
        }

        return $clauses;
    }

    /**
     * Get the sort product-page reviews load in when the URL names none
     *
     * @return string recent, helpful, highest or lowest
     */
    public function get_default_sort(): string {
        $sort = (string) $this->settings->get('display.default_review_sort', 'recent');
        $sorts = ['recent', 'highest', 'lowest'];
        return in_array($sort, $sorts, true) ? $sort : 'recent';
    }

    /**
     * Page a review lands on when the list runs in a default sort other than most recent
     *
     * @param \WP_Comment $review   Top-level review
     * @param int         $per_page Reviews per page
     * @return int|null Null when the default sort is most recent
     */
    public function get_page_of_review_in_default_sort(\WP_Comment $review, int $per_page): ?int {
        $sort = $this->get_default_sort();
        if ($sort === 'recent' || $per_page < 1) {
            return null;
        }

        global $wpdb;

        // Each condition matches reviews listed ahead of this one, with WP_Comment_Query's tiebreaks
        if ($sort === 'helpful') {
            $meta_key = '_yayrev_helpful_score';
            $value = (float) get_comment_meta($review->comment_ID, $meta_key, true);
            $ahead = "(COALESCE(m.meta_value+0, 0) > %f OR (COALESCE(m.meta_value+0, 0) = %f AND c.comment_date_gmt > %s))";
            $join = 'LEFT JOIN';
            $params = [$value, $value, $review->comment_date_gmt];
        } else {
            $meta_key = 'rating';
            $value = (int) get_comment_meta($review->comment_ID, $meta_key, true);
            $compare = $sort === 'highest' ? '>' : '<';
            $ahead = "(m.meta_value+0 {$compare} %d OR (m.meta_value+0 = %d AND c.comment_ID > %d))";
            $join = 'INNER JOIN';
            $params = [$value, $value, (int) $review->comment_ID];
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $join and $ahead are fixed strings above
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments} c
             {$join} {$wpdb->commentmeta} m ON (m.comment_id = c.comment_ID AND m.meta_key = %s)
             WHERE c.comment_post_ID = %d AND c.comment_parent = 0 AND c.comment_approved = '1'
             AND c.comment_type = 'review' AND {$ahead}",
            array_merge([$meta_key, (int) $review->comment_post_ID], $params)
        ));

        return (int) floor($count / $per_page) + 1;
    }

    /**
     * Apply sorting to query args
     */
    private function apply_sort(array $args, string $sort_by): array {
        switch ($sort_by) {
            case 'helpful':
                // LEFT JOIN so reviews without votes still appear (sorted to bottom)
                // Priority 11: runs after apply_sql_filters (priority 10) to ensure orderby is set last
                add_filter('comments_clauses', [$this, 'helpful_sort_clauses'], 11, 2);
                break;
            case 'highest':
                $args['orderby'] = 'meta_value_num';
                $args['meta_key'] = 'rating';
                $args['order'] = 'DESC';
                break;
            case 'lowest':
                $args['orderby'] = 'meta_value_num';
                $args['meta_key'] = 'rating';
                $args['order'] = 'ASC';
                break;
            default: // recent
                $args['orderby'] = 'comment_date_gmt';
                $args['order'] = 'DESC';
        }
        return $args;
    }

    /**
     * Modify SQL clauses to LEFT JOIN helpful_score for inclusive sort
     * Unvoted reviews get COALESCE'd to 0, secondary sort by date
     * Self-removing: only applies once per query
     */
    public function helpful_sort_clauses(array $clauses, \WP_Comment_Query $query): array {

        remove_filter('comments_clauses', [$this, 'helpful_sort_clauses'], 11);

        return $clauses;
    }

    /**
     * Build meta_query for filters
     */
    private function build_meta_query(ReviewFilterRequest $request): array {
        $meta_query = ['relation' => 'AND'];

        // Ratings filter - convert display levels to WC ratings (1-5)
        if (!empty($request->ratings)) {
            $wc_ratings = $this->convert_levels_to_wc_ratings($request->ratings, $request->rating_levels);
            $meta_query[] = [
                'key' => 'rating',
                'value' => $wc_ratings,
                'compare' => 'IN',
                'type' => 'NUMERIC',
            ];
        }

        // Verified purchase
        if ($request->verified_only) {
            $meta_query[] = [
                'key' => 'verified',
                'value' => '1',
                'compare' => '=',
            ];
        }

        // Has media
        if ($request->has_media) {
            $meta_query[] = [
                'key' => ReviewMeta::MEDIA_IDS,
                'compare' => 'EXISTS',
            ];
        }

        return count($meta_query) > 1 ? $meta_query : [];
    }

    /**
     * Get date_query for time period filter
     */
    private function get_date_query(string $period): array {
        $date = new \DateTime('now', wp_timezone());
        switch ($period) {
            case 'month':
                $date->modify('-1 month');
                break;
            case '6months':
                $date->modify('-6 months');
                break;
            case 'year':
                $date->modify('-1 year');
                break;
        }
        return [['after' => $date->format('Y-m-d')]];
    }

    /**
     * Render reviews HTML using WooCommerce template
     *
     * @param array $comments Array of WP_Comment objects
     * @param int $product_id Product ID
     * @return string Rendered HTML
     */
    public function render_reviews_html(array $comments, int $product_id): string {
        if (empty($comments)) {
            return $this->render_empty_state();
        }

        // Store and set global product for WooCommerce templates
        global $product, $yayrev_is_product_page;
        $original_product = $product;
        $product = wc_get_product($product_id);
        $yayrev_is_product_page = true;

        ob_start();
        echo '<ol class="commentlist">';
        wp_list_comments([
            'callback' => 'woocommerce_comments',
            'reverse_top_level' => false,
        ], $comments);
        echo '</ol>';
        $html = ob_get_clean();

        // Restore original product
        $product = $original_product;
        $yayrev_is_product_page = false;

        return $html;
    }

    /**
     * Render empty state when no reviews match filters
     *
     * @return string Empty state HTML
     */
    private function render_empty_state(): string {
        return yayrev_get_template_html('partials/empty-state.php', [
            'title'        => __('No matching reviews', 'yay-customer-reviews-woocommerce'),
            'text'         => __('Try other filters, or clear them to see every review.', 'yay-customer-reviews-woocommerce'),
            'action_label' => __('Clear all filters', 'yay-customer-reviews-woocommerce'),
            'action_class' => 'yayrev-clear-all',
        ]);
    }

    /**
     * Render pagination HTML for AJAX
     *
     * @param int $total Total reviews count
     * @param int $pages Total pages
     * @param int $current Current page
     * @return string Pagination HTML
     */
    public function render_pagination_html(int $total, int $pages, int $current): string {
        if ($pages <= 1) {
            return '';
        }

        ob_start();
        echo '<nav class="woocommerce-pagination yayrev-ajax-pagination" aria-label="' .
             esc_attr__('Reviews pagination', 'yay-customer-reviews-woocommerce') . '">';
        echo '<ul class="page-numbers">';

        // Previous link
        if ($current > 1) {
            echo '<li><a class="page-numbers prev" href="#" data-page="' .
                 esc_attr($current - 1) . '">&laquo;</a></li>';
        }

        // Page numbers (show max 7 with ellipsis)
        $start = max(1, $current - 3);
        $end = min($pages, $current + 3);

        if ($start > 1) {
            echo '<li><a class="page-numbers" href="#" data-page="1">1</a></li>';
            if ($start > 2) {
                echo '<li><span class="page-numbers dots">&hellip;</span></li>';
            }
        }

        for ($i = $start; $i <= $end; $i++) {
            $class = $i === $current ? 'current' : '';
            echo '<li><a class="page-numbers ' . esc_attr($class) . '" href="#" data-page="' .
                 esc_attr($i) . '">' . esc_html($i) . '</a></li>';
        }

        if ($end < $pages) {
            if ($end < $pages - 1) {
                echo '<li><span class="page-numbers dots">&hellip;</span></li>';
            }
            echo '<li><a class="page-numbers" href="#" data-page="' .
                 esc_attr($pages) . '">' . esc_html($pages) . '</a></li>';
        }

        // Next link
        if ($current < $pages) {
            echo '<li><a class="page-numbers next" href="#" data-page="' .
                 esc_attr($current + 1) . '">&raquo;</a></li>';
        }

        echo '</ul></nav>';
        return ob_get_clean();
    }

    /**
     * Convert display levels to WC ratings (1-5)
     *
     * @param array $levels Display levels to convert
     * @param int $total_levels Number of levels (3, 4, or 5)
     * @return array WC rating values (1-5)
     */
    private function convert_levels_to_wc_ratings(array $levels, int $total_levels): array {
        $wc_ratings = [];
        foreach ($levels as $level) {
            $wc_ratings = array_merge($wc_ratings, $this->get_wc_ratings_for_level($level, $total_levels));
        }
        return array_unique($wc_ratings);
    }

    /**
     * Convert single display level to WC ratings based on level system
     * Mirrors the mapping in RatingSummaryService::adjust_distribution_for_levels
     *
     * @param int $level Display level (1 to $levels)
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
     * Flush comment cache for a product to ensure fresh filter results
     * Required for Redis Object Cache compatibility
     *
     * @param int $product_id Product ID
     */
    private function flush_comment_cache_for_product(int $product_id): void {
        global $wp_object_cache;

        // Method 1: Flush comment-queries cache group if supported (WP 6.1+)
        if (function_exists('wp_cache_flush_group') && function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
            wp_cache_flush_group('comment-queries');
            return;
        }

        // Method 2: For Redis Object Cache plugin - use redis flush if available
        if (
            is_object($wp_object_cache) &&
            method_exists($wp_object_cache, 'redis_instance') &&
            method_exists($wp_object_cache, 'build_key')
        ) {
            try {
                $redis = $wp_object_cache->redis_instance();
                if ($redis) {
                    // Delete keys matching comment-queries pattern
                    $prefix = $wp_object_cache->build_key('', 'comment-queries');
                    $prefix = rtrim($prefix, ':');
                    $keys = $redis->keys($prefix . '*');
                    if (!empty($keys)) {
                        $redis->del($keys);
                    }
                }
            } catch (\Exception $e) {
                // Silently fail - cache will expire naturally
            }
            return;
        }

        // Method 3: Fallback - delete known cache patterns
        wp_cache_delete("comments-{$product_id}", 'counts');
        wp_cache_delete($product_id, 'comment-feed');
    }
}
