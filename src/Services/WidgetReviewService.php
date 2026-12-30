<?php
/**
 * Widget Review Service - Handles cross-product review queries for widgets
 *
 * @package YayReviews
 */

namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\Review;

defined('ABSPATH') || exit;

/**
 * WidgetReviewService class
 */
class WidgetReviewService {
    /**
     * Settings repository
     *
     * @var SettingsInterface
     */
    private SettingsInterface $settings;

    /**
     * Constructor
     *
     * @param SettingsInterface $settings Settings repository
     */
    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Get all reviews across products with filtering
     *
     * @param array $args Query arguments
     * @return array{reviews: array, total: int, pages: int, current_page: int}
     */
    public function get_all_reviews(array $args = []): array {
        global $wpdb;

        $defaults = [
            'min_rating'  => 0,
            'rating'      => 0,
            'product_id'  => null,
            'product_ids' => null,
            'verified'    => null,
            'has_media'   => null,
            'search'      => '',
            'orderby'     => 'comment_date_gmt',
            'order'       => 'DESC',
            'per_page'    => 10,
            'page'        => 1,
            'sort'        => 'date',
            'badge_ids'   => null,
            // Batch-fetch each review's approved replies into Review::$replies
            'with_replies' => false,
        ];

        $args = wp_parse_args($args, $defaults);
        $args = $this->sanitize_args($args);

        // Build query parts
        $where = $this->build_where_clause($args);
        $joins = $this->build_joins($args);
        $orderby = $this->build_orderby($args);

        // Get total count (only cache when no filters applied for accuracy)
        $has_filters = $args['min_rating'] > 0 || $args['rating'] > 0 || $args['product_id'] || $args['product_ids'] || $args['verified'] || $args['has_media'] || $args['search'] || $args['badge_ids'];

        if ($has_filters) {
            // Flush comment cache for fresh filter results (Redis Object Cache compatibility)
            $this->flush_comment_cache();

            // Don't cache filtered counts - always get fresh count
            $total = (int) $wpdb->get_var(
                "SELECT COUNT(DISTINCT c.comment_ID)
                 FROM {$wpdb->comments} c
                 {$joins}
                 WHERE {$where}"
            );
        } else {
            // Cache unfiltered count
            $cache_key = 'yayrev_widget_count_all';
            $total = get_transient($cache_key);

            if (false === $total) {
                $total = (int) $wpdb->get_var(
                    "SELECT COUNT(DISTINCT c.comment_ID)
                     FROM {$wpdb->comments} c
                     {$joins}
                     WHERE {$where}"
                );
                set_transient($cache_key, $total, 1800); // 30 min cache
            }
        }

        // Calculate pagination
        $pages = max(1, (int) ceil($total / $args['per_page']));
        $offset = ($args['page'] - 1) * $args['per_page'];

        // Get review IDs
        $sql = $wpdb->prepare(
            "SELECT DISTINCT c.comment_ID
             FROM {$wpdb->comments} c
             {$joins}
             WHERE {$where}
             {$orderby}
             LIMIT %d OFFSET %d",
            $args['per_page'],
            $offset
        );

        // Safe dynamic SQL: $where fragments are built via $wpdb->prepare()/absint(),
        // $joins uses only $wpdb table names, $orderby values are whitelisted in sanitize_args().
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
        $comment_ids = $wpdb->get_col($sql);

        if (empty($comment_ids)) {
            return [
                'reviews'      => [],
                'total'        => (int) $total,
                'pages'        => $pages,
                'current_page' => $args['page'],
            ];
        }

        // Batch load comments - disable meta caching for filtered queries
        $comments = get_comments([
            'comment__in' => array_map('intval', $comment_ids),
            'orderby'     => 'comment__in', // Preserve original order
            'update_comment_meta_cache' => !$has_filters,
            'update_comment_post_cache' => !$has_filters,
        ]);

        // Map comments to Reviews and collect product IDs
        $reviews = [];
        $product_ids = [];
        foreach ($comments as $comment) {
            if ($comment->comment_type === 'review') {
                $review = Review::from_comment($comment);
                $reviews[] = $review;
                $product_ids[$review->get_product_id()] = true;
            }
        }

        // Batch load products (single query for all products)
        $products_data = $this->batch_get_products_data(array_keys($product_ids));

        // Attach product data to reviews
        foreach ($reviews as $review) {
            $review->product = $products_data[$review->get_product_id()] ?? null;
        }

        if (!empty($args['with_replies'])) {
            $this->attach_replies($reviews);
        }

        return [
            'reviews'      => $reviews,
            'total'        => (int) $total,
            'pages'        => $pages,
            'current_page' => $args['page'],
        ];
    }

    /**
     * Attach approved replies to each review in one query.
     *
     * Any approved child comment counts as a reply, the same rule as
     * ReviewReplyService::get_store_replies(), so replies posted from
     * wp-admin or another plugin show too.
     *
     * @param Review[] $reviews Reviews to fill
     */
    private function attach_replies(array $reviews): void {
        if (empty($reviews)) {
            return;
        }

        $replies = get_comments([
            'parent__in' => array_map(function ($review) {
                return (int) $review->get_id();
            }, $reviews),
            'status'     => 'approve',
            'orderby'    => 'comment_date_gmt',
            'order'      => 'ASC',
        ]);

        $grouped = [];
        foreach ($replies as $reply) {
            $grouped[(int) $reply->comment_parent][] = $reply;
        }

        foreach ($reviews as $review) {
            $review->replies = $grouped[(int) $review->get_id()] ?? [];
        }
    }

    /**
     * Search products for filter dropdown
     *
     * @param string $term Search term
     * @param int $limit Max results
     * @return array
     */
    public function search_products(string $term, int $limit = 20): array {
        if (strlen($term) > 0 && strlen($term) < 2) {
            return [];
        }

        $args = [
            'status'  => 'publish',
            'limit'   => $limit,
            'orderby' => 'title',
            'order'   => 'ASC',
        ];

        if (!empty($term)) {
            $args['s'] = $term;
        }

        $products = wc_get_products($args);

        return array_map(function ($product) {
            return [
                'id'    => $product->get_id(),
                'name'  => $product->get_name(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: '',
            ];
        }, $products);
    }

    /**
     * Batch get product data for multiple products
     *
     * @param array $product_ids Product IDs
     * @return array<int, array|null> Product data indexed by ID
     */
    public function batch_get_products_data(array $product_ids): array {
        if (empty($product_ids)) {
            return [];
        }

        // Use wc_get_products with include to batch load
        $products = wc_get_products([
            'include' => $product_ids,
            'limit'   => count($product_ids),
            'status'  => ['publish', 'private', 'draft'], // Include all to prevent missing refs
        ]);

        $data = [];
        foreach ($products as $product) {
            $data[$product->get_id()] = [
                'id'          => $product->get_id(),
                'name'        => $product->get_name(),
                'url'         => $product->get_permalink(),
                'image'       => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: '',
                'purchasable' => $product->is_purchasable() && $product->is_in_stock(),
            ];
        }

        // Set null for products that weren't found
        foreach ($product_ids as $id) {
            if (!isset($data[$id])) {
                $data[$id] = null;
            }
        }

        return $data;
    }

    /**
     * Sanitize query arguments
     *
     * @param array $args Arguments
     * @return array
     */
    private function sanitize_args(array $args): array {
        $args['min_rating'] = max(0, min(5, absint($args['min_rating'])));
        $args['rating'] = max(0, min(5, absint($args['rating'])));
        $args['product_id'] = $args['product_id'] ? absint($args['product_id']) : null;
        $args['product_ids'] = !empty($args['product_ids']) ? array_map('absint', array_filter((array) $args['product_ids'])) : null;
        $args['badge_ids'] = !empty($args['badge_ids']) ? array_values(array_unique(array_map('absint', (array) $args['badge_ids']))) : null;
        $args['per_page'] = max(1, min(50, absint($args['per_page'])));
        $args['page'] = max(1, absint($args['page']));
        $args['search'] = sanitize_text_field($args['search']);

        // Validate orderby
        $valid_orderby = ['comment_date_gmt', 'meta_value_num'];
        if (!in_array($args['orderby'], $valid_orderby, true)) {
            $args['orderby'] = 'comment_date_gmt';
        }

        // Validate sort (original sort intent - needed to distinguish rating vs helpful)
        $valid_sorts = ['date', 'rating', 'helpful', 'pictures_first'];
        if (!in_array($args['sort'], $valid_sorts, true)) {
            $args['sort'] = 'date';
        }

        // Validate order
        $args['order'] = strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';

        return $args;
    }

    /**
     * Build WHERE clause for query
     *
     * @param array $args Arguments
     * @return string
     */
    private function build_where_clause(array $args): string {
        global $wpdb;

        $where = [
            "c.comment_type = 'review'",
            "c.comment_approved = '1'",
            "c.comment_parent = 0",
        ];

        // Product filter - multiple IDs take precedence over single ID
        if (!empty($args['product_ids'])) {
            $placeholders = implode(',', array_fill(0, count($args['product_ids']), '%d'));
            $where[] = $wpdb->prepare("c.comment_post_ID IN ($placeholders)", ...$args['product_ids']);
        } elseif ($args['product_id']) {
            $where[] = $wpdb->prepare("c.comment_post_ID = %d", $args['product_id']);
        }

        // Min rating filter
        if ($args['min_rating'] > 0) {
            $where[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$wpdb->commentmeta} rm
                 WHERE rm.comment_id = c.comment_ID
                 AND rm.meta_key = 'rating'
                 AND CAST(rm.meta_value AS UNSIGNED) >= %d)",
                $args['min_rating']
            );
        }

        // Exact rating filter
        if ($args['rating'] > 0) {
            $where[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$wpdb->commentmeta} rx
                 WHERE rx.comment_id = c.comment_ID
                 AND rx.meta_key = 'rating'
                 AND CAST(rx.meta_value AS UNSIGNED) = %d)",
                $args['rating']
            );
        }

        // Verified filter
        if ($args['verified'] === true) {
            $where[] = "EXISTS (SELECT 1 FROM {$wpdb->commentmeta} vm
                        WHERE vm.comment_id = c.comment_ID
                        AND vm.meta_key = 'verified'
                        AND vm.meta_value = '1')";
        }

        // Has media filter
        if ($args['has_media'] === true) {
            $where[] = $this->get_media_exists_sql();
        }

        // Badge filter - review must have at least one of the selected badges
        if (!empty($args['badge_ids'])) {
            $placeholders = implode(',', array_fill(0, count($args['badge_ids']), '%d'));
            $where[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$wpdb->prefix}yayrev_badge_assignments ba
                 WHERE ba.review_id = c.comment_ID AND ba.review_type = 'product'
                 AND ba.badge_id IN ($placeholders))",
                ...$args['badge_ids']
            );
        }

        // Search filter (min 3 chars)
        if (strlen($args['search']) >= 3) {
            $search_like = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[] = $wpdb->prepare(
                "(c.comment_content LIKE %s OR c.comment_author LIKE %s)",
                $search_like,
                $search_like
            );
        }

        return implode(' AND ', $where);
    }

    /**
     * Build JOIN clause for query
     *
     * @param array $args Arguments
     * @return string
     */
    private function build_joins(array $args): string {
        global $wpdb;

        $joins = '';

        if ($args['sort'] === 'helpful') {
            } elseif ($args['orderby'] === 'meta_value_num') {
            // Join for rating sort
            $joins .= " LEFT JOIN {$wpdb->commentmeta} sort_meta
                        ON c.comment_ID = sort_meta.comment_id
                        AND sort_meta.meta_key = 'rating'";
        }

        return $joins;
    }

    /**
     * SQL fragment matching review comments that have media attached.
     * Checks both legacy (_yayrev_images/_yayrev_videos) and current (_yayrev_media_ids) meta keys.
     *
     * @param string $alias Comments table alias
     * @return string
     */
    public function get_media_exists_sql(string $alias = 'c'): string {
        global $wpdb;

        return "(EXISTS (SELECT 1 FROM {$wpdb->commentmeta} im
                 WHERE im.comment_id = {$alias}.comment_ID
                 AND im.meta_key = '_yayrev_images'
                 AND im.meta_value != '' AND im.meta_value != 'a:0:{}')
                OR EXISTS (SELECT 1 FROM {$wpdb->commentmeta} vm2
                 WHERE vm2.comment_id = {$alias}.comment_ID
                 AND vm2.meta_key = '_yayrev_videos'
                 AND vm2.meta_value != '' AND vm2.meta_value != 'a:0:{}')
                OR EXISTS (SELECT 1 FROM {$wpdb->commentmeta} mm
                 WHERE mm.comment_id = {$alias}.comment_ID
                 AND mm.meta_key = '_yayrev_media_ids'
                 AND mm.meta_value != '' AND mm.meta_value != 'a:0:{}'))";
    }

    /**
     * Build ORDER BY clause
     *
     * @param array $args Arguments
     * @return string
     */
    private function build_orderby(array $args): string {
        if ($args['orderby'] === 'meta_value_num') {
            return "ORDER BY CAST(sort_meta.meta_value AS UNSIGNED) {$args['order']}, c.comment_date_gmt DESC";
        }

        return "ORDER BY c.{$args['orderby']} {$args['order']}";
    }

    /**
     * Invalidate widget review cache
     */
    public function invalidate_cache(): void {
        global $wpdb;

        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_yayrev_widget_count_%'
             OR option_name LIKE '_transient_timeout_yayrev_widget_count_%'"
        );
    }

    /**
     * Flush comment cache for fresh filter results
     * Required for Redis Object Cache compatibility
     */
    private function flush_comment_cache(): void {
        global $wp_object_cache;

        // Method 1: Flush comment-queries cache group if supported (WP 6.1+)
        if (function_exists('wp_cache_flush_group') && function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
            wp_cache_flush_group('comment-queries');
            wp_cache_flush_group('comments');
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
                    // Delete keys matching comment patterns
                    foreach (['comment-queries', 'comments'] as $group) {
                        $prefix = $wp_object_cache->build_key('', $group);
                        $prefix = rtrim($prefix, ':');
                        $keys = $redis->keys($prefix . '*');
                        if (!empty($keys)) {
                            $redis->del($keys);
                        }
                    }
                }
            } catch (\Exception $e) {
                // Silently fail - cache will expire naturally
            }
        }
    }
}
