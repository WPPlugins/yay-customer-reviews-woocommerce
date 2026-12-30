<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * RatingTypeService - Manages custom rating types (presets + user-defined)
 */
class RatingTypeService {
    private SettingsInterface $settings;

    /**
     * Level to WooCommerce rating mapping
     * Maps custom levels (2, 3, 4, or 5) to WooCommerce's 1-5 scale
     */
    private const LEVEL_TO_WC_MAP = [
        2 => [1 => 1, 2 => 5],
        3 => [1 => 1, 2 => 3, 3 => 5],
        4 => [1 => 1, 2 => 2, 3 => 4, 4 => 5],
        5 => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5],
    ];

    /**
     * WooCommerce rating to level mapping (for display)
     * Maps WooCommerce 1-5 ratings to custom levels
     */
    private const WC_TO_LEVEL_MAP = [
        2 => [1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 2],
        3 => [1 => 1, 2 => 1, 3 => 2, 4 => 3, 5 => 3],
        4 => [1 => 1, 2 => 2, 3 => 2, 4 => 3, 5 => 4],
        5 => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5],
    ];

    /**
     * Built-in rating type presets
     */
    private const PRESETS = [
        'stars' => [
            'id' => 'stars',
            'name' => 'Stars',
            'type' => 'emoji',
            'levels' => 5,
            'display_mode' => 'progressive',
            'icons' => [
                1 => '⭐',
                2 => '⭐',
                3 => '⭐',
                4 => '⭐',
                5 => '⭐',
            ],
            'labels' => [
                1 => 'Terrible',
                2 => 'Poor',
                3 => 'Average',
                4 => 'Good',
                5 => 'Excellent',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
        'hearts' => [
            'id' => 'hearts',
            'name' => 'Hearts',
            'type' => 'emoji',
            'levels' => 5,
            'display_mode' => 'progressive',
            'icons' => [
                1 => '🖤',
                2 => '🖤',
                3 => '❤️',
                4 => '❤️',
                5 => '❤️',
            ],
            'labels' => [
                1 => 'Hate',
                2 => 'Dislike',
                3 => 'Okay',
                4 => 'Like',
                5 => 'Love',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
        'thumbs' => [
            'id' => 'thumbs',
            'name' => 'Thumbs',
            'type' => 'emoji',
            'levels' => 2,
            'display_mode' => 'single',
            'icons' => [
                1 => '👎',
                2 => '👎',
                3 => '👍',
                4 => '👍',
                5 => '👍',
            ],
            'labels' => [
                1 => 'Dislike',
                2 => 'Dislike',
                3 => 'Like',
                4 => 'Like',
                5 => 'Like',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
        'faces' => [
            'id' => 'faces',
            'name' => 'Faces',
            'type' => 'emoji',
            'levels' => 5,
            'display_mode' => 'single',
            'icons' => [
                1 => '😠',
                2 => '😟',
                3 => '😐',
                4 => '😊',
                5 => '🤩',
            ],
            'labels' => [
                1 => 'Angry',
                2 => 'Unhappy',
                3 => 'Neutral',
                4 => 'Happy',
                5 => 'Delighted',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
        'fire' => [
            'id' => 'fire',
            'name' => 'Fire',
            'type' => 'emoji',
            'levels' => 5,
            'display_mode' => 'single',
            'icons' => [
                1 => '🥶',
                2 => '❄️',
                3 => '👌',
                4 => '🔥',
                5 => '💥',
            ],
            'labels' => [
                1 => 'Cold',
                2 => 'Cool',
                3 => 'Okay',
                4 => 'Hot',
                5 => 'Fire',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
        'stars_emoji' => [
            'id' => 'stars_emoji',
            'name' => 'Stars (Emoji)',
            'type' => 'emoji',
            'levels' => 5,
            'display_mode' => 'progressive',
            'icons' => [
                1 => '⭐',
                2 => '⭐',
                3 => '⭐',
                4 => '⭐',
                5 => '🌟',
            ],
            'labels' => [
                1 => '1 Star',
                2 => '2 Stars',
                3 => '3 Stars',
                4 => '4 Stars',
                5 => '5 Stars',
            ],
            'show_label' => false,
            'is_preset' => true,
        ],
    ];

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Get all rating types (presets + custom)
     *
     * @return array<string, array>
     */
    public function get_all(): array {
        $presets = self::PRESETS;
        $custom = $this->get_custom_types();

        return array_merge($presets, $custom);
    }

    /**
     * Get presets only
     *
     * @return array<string, array>
     */
    public function get_presets(): array {
        return self::PRESETS;
    }

    /**
     * Get custom types only (Premium only - returns empty for Free version)
     *
     * @return array<string, array>
     */
    public function get_custom_types(): array {
        return []; // Free version fallback
    }

    /**
     * Get single rating type by ID
     *
     * @param string $id Rating type ID
     * @return array|null Rating type data or null if not found
     */
    public function get(string $id): ?array {
        // Check presets first
        if (isset(self::PRESETS[$id])) {
            return self::PRESETS[$id];
        }

        // Check custom types
        $custom = $this->get_custom_types();
        if (isset($custom[$id])) {
            return $custom[$id];
        }

        return null;
    }

    /**
     * Get global default rating type ID
     *
     * @return string
     */
    public function get_global_default(): string {
        return $this->settings->get('rating_types.global_default', 'stars');
    }

    /**
     * Get the globally configured rating type
     *
     * Used by surfaces that are not tied to a product (store reviews), so they
     * follow the same custom rating type products fall back to. A multiple-criteria
     * global default resolves to "stars", because store reviews have no criteria
     * under rating types yet (docs/knowledge/known-issues.md#storefront).
     *
     * @return array Rating type data (falls back to the "stars" preset)
     */
    public function get_global(): array {
        $type = $this->get($this->get_global_default());

        if ($type === null || ($type['mode'] ?? 'single') === 'multiple') {
            return $this->get('stars');
        }

        return $type;
    }

    /**
     * Build the config array consumed by templates/components/rating-input.php
     * and the YayRevRatingSelector JS component.
     *
     * @param array $type Rating type data
     * @return array
     */
    public function get_input_config(array $type): array {
        return [
            'levels'      => $this->correct_levels((int) ($type['levels'] ?? 5)),
            'displayMode' => $type['display_mode'] ?? 'progressive',
            'icons'       => $this->get_display_icons($type),
            'labels'      => $this->get_display_labels($type),
            'showLabel'   => $type['show_label'] ?? false,
        ];
    }

    /**
     * Convert a submitted display level to a WooCommerce rating (1-5)
     *
     * Levels come from the rating input component (1..levels of the type), while
     * reviews are always stored on WooCommerce's 1-5 scale.
     *
     * @param int   $level Submitted level (0 when nothing was selected)
     * @param array $type  Rating type the level was selected from
     * @return int WooCommerce rating (1-5), or 0 when no level was selected
     */
    public function submitted_level_to_wc_rating(int $level, array $type): int {
        if ($level < 1) {
            return 0;
        }

        return $this->level_to_wc_rating($level, $this->correct_levels((int) ($type['levels'] ?? 5)));
    }

    /**
     * Set global default rating type
     *
     * @param string $id Rating type ID (default: 'stars')
     * @return void
     */
    public function set_global_default(string $id = 'stars'): void {
        $this->settings->set('rating_types.global_default', $id);

        // Flush all product caches when global default changes
        $this->flush_all_product_caches();
    }

    /**
     * Get rating type for a product (with inheritance)
     *
     * Priority: Product > Category (inherited) > Global > Stars
     *
     * @param int $product_id Product ID
     * @return array Rating type data
     */
    public function get_for_product(int $product_id): array {
        // Check cache first
        $cache_key = "yayrev_rating_type_{$product_id}";
        $cached = wp_cache_get($cache_key);

        if ($cached !== false) {
            // Cached value is the type ID or empty string for stars
            $type_id = $cached ?: 'stars';
            return $this->get($type_id) ?? $this->get('stars');
        }

        $type_id = $this->resolve_rating_type_for_product($product_id);

        // Cache for 1 hour (empty string if stars for cache differentiation)
        wp_cache_set($cache_key, $type_id ?: '', '', HOUR_IN_SECONDS);

        return $this->get($type_id) ?? $this->get('stars');
    }

    /**
     * Resolve rating type ID for a product (no caching)
     *
     * @param int $product_id Product ID
     * @return string|null Rating type ID
     */
    private function resolve_rating_type_for_product(int $product_id): ?string {
        // 1. Product-level assignment
        $type_id = get_post_meta($product_id, '_yayrev_rating_type', true);
        if ($type_id && $type_id !== 'inherit' && $this->get($type_id)) {
            return $type_id;
        }

        // 2. Category hierarchy (primary category first, then others)
        $categories = $this->get_product_categories_prioritized($product_id);
        foreach ($categories as $cat_id) {
            $type_id = $this->get_from_category_hierarchy($cat_id);
            if ($type_id && $this->get($type_id)) {
                return $type_id;
            }
        }

        // 3. Global default (defaults to 'stars')
        $global = $this->get_global_default();
        if ($this->get($global)) {
            return $global;
        }

        // 4. Fallback to stars (in case global type was deleted)
        return 'stars';
    }

    /**
     * Get product categories with primary category first
     *
     * @param int $product_id Product ID
     * @return int[] Category IDs
     */
    private function get_product_categories_prioritized(int $product_id): array {
        $categories = wc_get_product_cat_ids($product_id);

        if (empty($categories)) {
            return [];
        }

        // Check for primary category (Yoast, Rank Math, or AIOSEO)
        $primary = get_post_meta($product_id, '_yoast_wpseo_primary_product_cat', true)
            ?: get_post_meta($product_id, 'rank_math_primary_product_cat', true)
            ?: get_post_meta($product_id, '_aioseo_primary_term_product_cat', true);

        if ($primary && in_array((int) $primary, $categories, true)) {
            // Move primary to front
            $categories = array_diff($categories, [(int) $primary]);
            array_unshift($categories, (int) $primary);
        }

        return $categories;
    }

    /**
     * Get rating type from category hierarchy (traverse up to parent)
     *
     * @param int $cat_id Category ID
     * @return string|null Rating type ID
     */
    private function get_from_category_hierarchy(int $cat_id): ?string {
        $type_id = get_term_meta($cat_id, '_yayrev_rating_type', true);

        if ($type_id && $type_id !== 'inherit') {
            return $type_id;
        }

        // Check parent category
        $term = get_term($cat_id, 'product_cat');
        if ($term && !is_wp_error($term) && $term->parent > 0) {
            return $this->get_from_category_hierarchy($term->parent);
        }

        return null;
    }

    /**
     * Flush all product rating type caches
     *
     * @return void
     */
    public function flush_all_product_caches(): void {
        // In a real implementation, you might use a cache group
        // For now, we rely on WordPress object cache TTL
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('yayrev_rating_types');
        }
    }

    /**
     * Flush cache for a specific product
     *
     * @param int $product_id Product ID
     * @return void
     */
    public function flush_product_cache(int $product_id): void {
        wp_cache_delete("yayrev_rating_type_{$product_id}");
    }

    /**
     * Level to WooCommerce rating map for every supported number of levels
     *
     * @return array<int, array<int, int>> [levels => [level => wc_rating]]
     */
    public function get_level_to_wc_map(): array {
        return self::LEVEL_TO_WC_MAP;
    }

    public function correct_levels(int $levels): int {
        return in_array($levels, [2, 3, 4, 5], true) ? $levels : 5;
    }

    /**
     * Sanitize rating type data
     *
     * @param array $type Rating type data
     * @return array Sanitized data
     */
    private function sanitize_rating_type(array $type): array {
        $levels = $this->correct_levels((int) ($type['levels'] ?? 5));

        $display_mode = $type['display_mode'] ?? 'progressive';
        $display_mode = in_array($display_mode, ['progressive', 'single', 'dropdown'], true) ? $display_mode : 'progressive';
        $icon_mode = $type['icon_mode'] ?? 'emoji';
        $icon_mode = in_array($icon_mode, ['emoji', 'image'], true) ? $icon_mode : 'emoji';

        $mode = $mode ?? 'single';
        $criteria = $criteria ?? [];

        return [
            'id' => sanitize_key($type['id'] ?? ''),
            'name' => sanitize_text_field($type['name'] ?? ''),
            'type' => in_array($type['type'] ?? '', ['emoji', 'lucide'], true) ? $type['type'] : 'emoji',
            'levels' => $levels,
            'display_mode' => $display_mode,
            'icon_mode' => $icon_mode,
            'icons' => [
                1 => $this->sanitize_icon($type['icons'][1] ?? '⭐'),
                2 => $this->sanitize_icon($type['icons'][2] ?? '⭐'),
                3 => $this->sanitize_icon($type['icons'][3] ?? '⭐'),
                4 => $this->sanitize_icon($type['icons'][4] ?? '⭐'),
                5 => $this->sanitize_icon($type['icons'][5] ?? '⭐'),
            ],
            'image_icons' => [
                1 => $this->sanitize_image_icon($type['image_icons'][1] ?? ''),
                2 => $this->sanitize_image_icon($type['image_icons'][2] ?? ''),
                3 => $this->sanitize_image_icon($type['image_icons'][3] ?? ''),
                4 => $this->sanitize_image_icon($type['image_icons'][4] ?? ''),
                5 => $this->sanitize_image_icon($type['image_icons'][5] ?? ''),
            ],
            'labels' => [
                1 => sanitize_text_field($type['labels'][1] ?? 'Terrible'),
                2 => sanitize_text_field($type['labels'][2] ?? 'Poor'),
                3 => sanitize_text_field($type['labels'][3] ?? 'Average'),
                4 => sanitize_text_field($type['labels'][4] ?? 'Good'),
                5 => sanitize_text_field($type['labels'][5] ?? 'Excellent'),
            ],
            'show_label' => (bool) ($type['show_label'] ?? false),
            'is_preset' => (bool) ($type['is_preset'] ?? false),
            'base_preset' => sanitize_key($type['base_preset'] ?? ''),
            'mode' => $mode,
            'criteria' => $criteria,
        ];
    }

    /**
     * Sanitize icon (emoji or Lucide icon name)
     *
     * @param string $icon Icon value
     * @return string Sanitized icon
     */
    private function sanitize_icon(string $icon): string {
        // Allow emoji characters and alphanumeric (for Lucide icon names)
        // Emoji are typically 4+ bytes in UTF-8
        if (mb_strlen($icon) <= 10) {
            return $icon;
        }

        return '⭐';
    }

    /**
     * Sanitize image icon URL
     *
     * @param string $icon Image icon URL
     * @return string Sanitized URL or empty string
     */
    private function sanitize_image_icon(string $icon): string {
        $icon = trim($icon);
        if ($icon === '') {
            return '';
        }

        return esc_url_raw($icon);
    }

    /**
     * Get assignment counts for all rating types
     *
     * @return array<string, array{products: int, categories: int}>
     */
    public function get_assignment_counts(): array {
        global $wpdb;

        $counts = [];

        // Get all rating type IDs
        $all_types = $this->get_all();
        foreach ($all_types as $type) {
            $counts[$type['id']] = [
                'products' => 0,
                'categories' => 0,
            ];
        }

        // Count products by rating type
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $product_counts = $wpdb->get_results(
            "SELECT meta_value as type_id, COUNT(*) as count
             FROM {$wpdb->postmeta}
             WHERE meta_key = '_yayrev_rating_type'
             AND meta_value != ''
             AND meta_value != 'inherit'
             GROUP BY meta_value"
        );

        foreach ($product_counts as $row) {
            if (isset($counts[$row->type_id])) {
                $counts[$row->type_id]['products'] = (int) $row->count;
            }
        }

        // Count categories by rating type
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $category_counts = $wpdb->get_results(
            "SELECT meta_value as type_id, COUNT(*) as count
             FROM {$wpdb->termmeta}
             WHERE meta_key = '_yayrev_rating_type'
             AND meta_value != ''
             AND meta_value != 'inherit'
             GROUP BY meta_value"
        );

        foreach ($category_counts as $row) {
            if (isset($counts[$row->type_id])) {
                $counts[$row->type_id]['categories'] = (int) $row->count;
            }
        }

        return $counts;
    }

    /**
     * Search products for assignment
     *
     * @param string $search Search term
     * @param int    $limit  Max results
     * @return array
     */
    public function search_products(string $search, int $limit = 10): array {
        $args = [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            's' => $search,
            'orderby' => 'title',
            'order' => 'ASC',
        ];

        $query = new \WP_Query($args);
        $products = [];

        foreach ($query->posts as $post) {
            $product = wc_get_product($post->ID);
            if ($product) {
                $current_type = get_post_meta($post->ID, '_yayrev_rating_type', true);
                $products[] = [
                    'id' => $post->ID,
                    'name' => $product->get_name(),
                    'thumbnail' => get_the_post_thumbnail_url($post->ID, 'thumbnail') ?: '',
                    'current_type' => $current_type ?: null,
                ];
            }
        }

        return $products;
    }

    /**
     * Search categories for assignment
     *
     * @param string $search Search term
     * @param int    $limit  Max results
     * @return array
     */
    public function search_categories(string $search, int $limit = 10): array {
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'search' => $search,
            'number' => $limit,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);

        if (is_wp_error($terms)) {
            return [];
        }

        $categories = [];
        foreach ($terms as $term) {
            $current_type = get_term_meta($term->term_id, '_yayrev_rating_type', true);
            $categories[] = [
                'id' => $term->term_id,
                'name' => $term->name,
                'count' => $term->count,
                'current_type' => $current_type ?: null,
            ];
        }

        return $categories;
    }

    /**
     * Assign rating type to products
     *
     * @param string $type_id    Rating type ID
     * @param int[]  $product_ids Product IDs
     * @return int Number of products assigned
     */
    public function assign_products(string $type_id, array $product_ids): int {
        $count = 0;
        foreach ($product_ids as $product_id) {
            $product_id = (int) $product_id;
            if ($product_id > 0 && get_post_type($product_id) === 'product') {
                update_post_meta($product_id, '_yayrev_rating_type', $type_id);
                $this->flush_product_cache($product_id);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Assign rating type to categories
     *
     * @param string $type_id     Rating type ID
     * @param int[]  $category_ids Category IDs
     * @return int Number of categories assigned
     */
    public function assign_categories(string $type_id, array $category_ids): int {
        $count = 0;
        foreach ($category_ids as $cat_id) {
            $cat_id = (int) $cat_id;
            $term = get_term($cat_id, 'product_cat');
            if ($term && !is_wp_error($term)) {
                update_term_meta($cat_id, '_yayrev_rating_type', $type_id);
                $count++;
            }
        }
        // Flush all caches since category changes affect multiple products
        $this->flush_all_product_caches();
        return $count;
    }

    /**
     * Unassign rating type from a product
     *
     * @param int $product_id Product ID
     * @return bool
     */
    public function unassign_product(int $product_id): bool {
        if (get_post_type($product_id) !== 'product') {
            return false;
        }
        delete_post_meta($product_id, '_yayrev_rating_type');
        $this->flush_product_cache($product_id);
        return true;
    }

    /**
     * Unassign rating type from a category
     *
     * @param int $category_id Category ID
     * @return bool
     */
    public function unassign_category(int $category_id): bool {
        $term = get_term($category_id, 'product_cat');
        if (!$term || is_wp_error($term)) {
            return false;
        }
        delete_term_meta($category_id, '_yayrev_rating_type');
        $this->flush_all_product_caches();
        return true;
    }

    /**
     * Get detailed assignments for a specific rating type
     *
     * @param string $type_id Rating type ID
     * @param int    $page    Page number (1-based)
     * @param int    $per_page Items per page
     * @return array{products: array, categories: array, totals: array}
     */
    public function get_assignments(string $type_id, int $page = 1, int $per_page = 20): array {
        global $wpdb;

        $offset = ($page - 1) * $per_page;

        // Get products with this rating type
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $product_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta}
                 WHERE meta_key = '_yayrev_rating_type'
                 AND meta_value = %s
                 ORDER BY post_id DESC
                 LIMIT %d OFFSET %d",
                $type_id,
                $per_page,
                $offset
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_products = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta}
                 WHERE meta_key = '_yayrev_rating_type'
                 AND meta_value = %s",
                $type_id
            )
        );

        $products = [];
        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $products[] = [
                    'id' => (int) $product_id,
                    'name' => $product->get_name(),
                    'permalink' => get_permalink($product_id),
                    'edit_link' => get_edit_post_link($product_id, 'raw'),
                    'thumbnail' => get_the_post_thumbnail_url($product_id, 'thumbnail') ?: '',
                ];
            }
        }

        // Get categories with this rating type
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $category_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT term_id FROM {$wpdb->termmeta}
                 WHERE meta_key = '_yayrev_rating_type'
                 AND meta_value = %s
                 ORDER BY term_id DESC
                 LIMIT %d OFFSET %d",
                $type_id,
                $per_page,
                $offset
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_categories = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->termmeta}
                 WHERE meta_key = '_yayrev_rating_type'
                 AND meta_value = %s",
                $type_id
            )
        );

        $categories = [];
        $seen_ids = [];
        foreach ($category_ids as $term_id) {
            // Skip if already processed (ensure uniqueness)
            if (isset($seen_ids[$term_id])) {
                continue;
            }
            $seen_ids[$term_id] = true;

            $term = get_term($term_id, 'product_cat');
            if ($term && !is_wp_error($term)) {
                // Get count including child categories
                $term_ids_to_count = array_merge([$term_id], get_term_children($term_id, 'product_cat'));
                $product_count = count(get_posts([
                    'post_type' => 'product',
                    'post_status' => 'publish',
                    'numberposts' => -1,
                    'fields' => 'ids',
                    'tax_query' => [
                        [
                            'taxonomy' => 'product_cat',
                            'field' => 'term_id',
                            'terms' => $term_ids_to_count,
                            'include_children' => false,
                        ],
                    ],
                ]));

                $categories[] = [
                    'id' => (int) $term_id,
                    'name' => $term->name,
                    'permalink' => get_term_link($term),
                    'edit_link' => get_edit_term_link($term_id, 'product_cat'),
                    'count' => $product_count,
                ];
            }
        }

        return [
            'products' => $products,
            'categories' => $categories,
            'totals' => [
                'products' => $total_products,
                'categories' => $total_categories,
            ],
            'page' => $page,
            'per_page' => $per_page,
        ];
    }

    /**
     * Convert user-selected level to WooCommerce rating (1-5)
     *
     * @param int $level     User-selected level (1 to $max_levels)
     * @param int $max_levels Number of levels in rating type (3, 4, or 5)
     * @return int WooCommerce rating (1-5)
     */
    public function level_to_wc_rating(int $level, int $max_levels = 5): int {
        $max_levels = in_array($max_levels, [2, 3, 4, 5], true) ? $max_levels : 5;
        $level = max(1, min($level, $max_levels));

        return self::LEVEL_TO_WC_MAP[$max_levels][$level] ?? $level;
    }

    /**
     * Convert WooCommerce rating (1-5) to display level
     *
     * @param int $wc_rating  WooCommerce rating (1-5)
     * @param int $max_levels Number of levels in rating type (3, 4, or 5)
     * @return int Display level (1 to $max_levels)
     */
    public function wc_rating_to_level(int $wc_rating, int $max_levels = 5): int {
        $max_levels = in_array($max_levels, [2, 3, 4, 5], true) ? $max_levels : 5;
        $wc_rating = max(1, min($wc_rating, 5));

        return self::WC_TO_LEVEL_MAP[$max_levels][$wc_rating] ?? $wc_rating;
    }

    /**
     * Get icons for a rating type based on its levels
     *
     * Returns only the icons that should be displayed based on level count
     *
     * @param array $type Rating type data
     * @return array Icons indexed by level (1 to levels)
     */
    public function get_display_icons(array $type): array {
        $levels = $this->correct_levels((int) ($type['levels'] ?? 5));
        $icon_mode = $type['icon_mode'] ?? 'emoji';

        $icons = [];
        for ($level = 1; $level <= $levels; $level++) {
            // Map level to WC rating to get the correct icon
            $wc_rating = self::LEVEL_TO_WC_MAP[$levels][$level];
            if ($icon_mode === 'image') {
                $icons[$level] = $type['image_icons'][$wc_rating] ?? '';
            } else {
                $icons[$level] = $type['icons'][$wc_rating] ?? '⭐';
            }
        }

        return $icons;
    }

    /**
     * Get labels for a rating type based on its levels
     *
     * Returns only the labels that should be displayed based on level count
     *
     * @param array $type Rating type data
     * @return array Labels indexed by level (1 to levels)
     */
    public function get_display_labels(array $type): array {
        $levels = $this->correct_levels((int) ($type['levels'] ?? 5));

        $labels = [];
        for ($level = 1; $level <= $levels; $level++) {
            // Map level to WC rating to get the correct label
            $wc_rating = self::LEVEL_TO_WC_MAP[$levels][$level];
            $labels[$level] = $type['labels'][$wc_rating] ?? '';
        }

        return $labels;
    }

    /**
     * Get icon for a WooCommerce rating based on rating type
     *
     * @param int   $wc_rating WooCommerce rating (1-5)
     * @param array $type      Rating type data
     * @return string Icon (emoji or Lucide name)
     */
    public function get_icon_for_rating(int $wc_rating, array $type): string {
        $levels = (int) ($type['levels'] ?? 5);
        $level = $this->wc_rating_to_level($wc_rating, $levels);
        $mapped_wc = self::LEVEL_TO_WC_MAP[$levels][$level] ?? $wc_rating;
        $icon_mode = $type['icon_mode'] ?? 'emoji';

        if ($icon_mode === 'image') {
            return $type['image_icons'][$mapped_wc] ?? '';
        }

        return $type['icons'][$mapped_wc] ?? '⭐';
    }

    /**
     * Check whether icon value is an image URL/data URI.
     *
     * @param string $icon Icon value
     * @return bool
     */
    public function is_image_icon(string $icon): bool {
        $icon = trim($icon);
        if ($icon === '') {
            return false;
        }

        return preg_match('/^(https?:\/\/|\/\/|\/)/', $icon) === 1;
    }

    /**
     * Render icon as HTML (emoji text or image tag).
     *
     * @param string $icon Icon value
     * @return string HTML-safe icon markup
     */
    public function render_icon_markup(string $icon): string {
        if ($this->is_image_icon($icon)) {
            return sprintf(
                '<img src="%s" alt="" class="yayrev-rating-icon-image" />',
                esc_url($icon)
            );
        }

        // Encode as numeric HTML character references (pure ASCII output).
        // WooCommerce's Product Collection/Query Loop block re-parses "inherited"
        // descendant blocks (like woocommerce/product-rating) with a charset-unsafe
        // pass on some versions, mangling raw multi-byte UTF-8 emoji on archive/shop
        // pages while the same markup renders fine on the single product page. ASCII
        // entity references survive that mis-decoding untouched.
        //
        // mb_convert_encoding(..., 'HTML-ENTITIES', ...) is deprecated as of PHP 8.2;
        // mb_encode_numericentity() is the direct replacement. The convmap covers the
        // full Unicode range (0x80-0x10FFFF) so astral-plane emoji are included — the
        // commonly copy-pasted [0x80, 0xFFFF, ...] example only covers the Basic
        // Multilingual Plane and would silently skip most emoji.
        return mb_encode_numericentity(esc_html($icon), [0x80, 0x10FFFF, 0, 0xFFFFFF], 'UTF-8');
    }

    /**
     * Get label for a WooCommerce rating based on rating type
     *
     * @param int   $wc_rating WooCommerce rating (1-5)
     * @param array $type      Rating type data
     * @return string Label
     */
    public function get_label_for_rating(int $wc_rating, array $type): string {
        $levels = (int) ($type['levels'] ?? 5);
        $level = $this->wc_rating_to_level($wc_rating, $levels);
        $mapped_wc = self::LEVEL_TO_WC_MAP[$levels][$level] ?? $wc_rating;

        return $type['labels'][$mapped_wc] ?? '';
    }

    /**
     * Get fill percentages for each level position (for fractional rating display)
     *
     * Converts a WooCommerce rating (1-5 scale) to fill percentages for each
     * position in the rating display. Used for progressive mode to show
     * partial fills (e.g., 3.4 stars shows position 4 at 40% fill).
     *
     * @param float $wc_rating WooCommerce rating (1-5 scale, can be decimal)
     * @param int   $levels    Number of display levels (3, 4, or 5)
     * @return array<int, int> Fill percentages for each position [1 => 100, 2 => 100, 3 => 40, ...]
     */
    public function get_fill_percentages(float $wc_rating, int $levels): array {
        $levels = $this->correct_levels($levels);

        // Convert WC rating (1-5) to level scale
        // e.g., 3.4/5 with 5 levels = 3.4, with 3 levels = 2.04
        $scaled = ($wc_rating / 5) * $levels;

        $fills = [];
        for ($pos = 1; $pos <= $levels; $pos++) {
            if ($pos <= floor($scaled)) {
                // Fully filled positions
                $fills[$pos] = 100;
            } elseif ($pos === (int) ceil($scaled) && $scaled > floor($scaled)) {
                // Partial fill: get decimal part as percentage
                $fills[$pos] = (int) round(($scaled - floor($scaled)) * 100);
            } else {
                // Empty positions
                $fills[$pos] = 0;
            }
        }

        return $fills;
    }

    /**
     * Build the client-side rating-type payload consumed by rating-render.js
     * (media-gallery lightbox etc.). Single source of the JS payload shape.
     *
     * @param array $type      Rating type configuration
     * @param int   $wc_rating WooCommerce rating (1-5)
     * @return array
     */
    public function get_lightbox_payload(array $type, int $wc_rating): array {
        $levels = (int) ($type['levels'] ?? 5);

        return [
            'id'           => $type['id'] ?? 'stars',
            'type'         => $type['type'] ?? 'emoji',
            'levels'       => $levels,
            'displayMode'  => $type['display_mode'] ?? 'progressive',
            'icons'        => $this->get_display_icons($type),
            'labels'       => $this->get_display_labels($type),
            'showLabel'    => $type['show_label'] ?? false,
            'displayLevel' => $this->wc_rating_to_level($wc_rating, $levels),
        ];
    }

    /**
     * Render a single rating icon for a given display level (emoji or image).
     *
     * For one-off icon labels — distribution-bar labels, rating filter buttons,
     * compact badges — where only one icon is shown next to a number, not a full
     * rating row. Returns just the icon markup; callers keep their own wrapper.
     *
     * @param array $type  Rating type configuration
     * @param int   $level Display level (1..levels); defaults to the top level
     * @return string Icon HTML (emoji text or <img>)
     */
    public function render_single_icon(array $type, int $level = 0): string {
        $icons = $this->get_display_icons($type);

        if ($level < 1) {
            $level = $this->correct_levels((int) ($type['levels'] ?? 5));
        }

        return $this->render_icon_markup($icons[$level] ?? '⭐');
    }

    /**
     * Render rating HTML with fractional support
     *
     * @param float  $rating     Rating value (can be fractional like 3.7)
     * @param array  $type       Rating type configuration
     * @param string $css_class  Base CSS class (default: yayrev-rating)
     * @return string HTML
     */
    public function render_rating_html(float $rating, array $type, string $css_class = 'yayrev-rating'): string {
        if ($rating <= 0) {
            return '';
        }

        $levels = $this->correct_levels((int) ($type['levels'] ?? 5));
        $display_mode = $type['display_mode'] ?? 'progressive';

        $rating_int = (int) round($rating);
        $rating_int = max(1, min(5, $rating_int));

        // Convert WC rating to display level (for single mode)
        $display_level = $this->wc_rating_to_level($rating_int, $levels);

        // Get fill percentages for each position (for progressive mode partial fill)
        $fill_percentages = $this->get_fill_percentages($rating, $levels);

        // Get the icons and labels for display
        $display_icons = $this->get_display_icons($type);
        $display_labels = $this->get_display_labels($type);

        $show_label = $type['show_label'] ?? false;
        $show_tooltip = !$show_label;
        $label = $display_labels[$display_level] ?? '';

        $html = '<span class="' . esc_attr($css_class) . ' ' . esc_attr($css_class) . '--' . esc_attr($type['id'] ?? 'stars') . ' ' . esc_attr($css_class) . '--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the icon matching the rounded rating
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $selected_label = $display_labels[$display_level] ?? '';
            $tooltip_attr = ($show_tooltip && $selected_label !== '') ? 'data-tooltip="' . esc_attr($selected_label) . '"' : '';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s"%s>%s</span>',
                esc_attr($selected_label),
                $tooltip_attr,
                $this->render_icon_markup($selected_icon)
            );
        } else {
            // Progressive mode: show all icons with filled/partial/empty states
            for ($level = 1; $level <= $levels; $level++) {
                $fill_percent = $fill_percentages[$level] ?? 0;
                $current_icon = $display_icons[$level] ?? '⭐';
                $current_label = $display_labels[$level] ?? '';
                $icon_markup = $this->render_icon_markup($current_icon);

                if ($fill_percent === 100) {
                    // Fully filled
                    $html .= sprintf(
                        '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s">%s</span>',
                        esc_attr($current_label),
                        $icon_markup
                    );
                } elseif ($fill_percent > 0) {
                    // Partial fill - use CSS clip technique
                    $html .= sprintf(
                        '<span class="yayrev-rating-icon yayrev-rating-icon--partial" title="%s">
                            <span class="yayrev-icon-base">%s</span>
                            <span class="yayrev-icon-fill" style="--yayrev-icon-fill: %d%%;">%s</span>
                        </span>',
                        esc_attr($current_label),
                        $icon_markup,
                        $fill_percent,
                        $icon_markup
                    );
                } else {
                    // Empty
                    $html .= sprintf(
                        '<span class="yayrev-rating-icon yayrev-rating-icon--empty" title="%s">%s</span>',
                        esc_attr($current_label),
                        $icon_markup
                    );
                }
            }
        }

        if ($show_label && $label) {
            $html .= '<span class="yayrev-rating-label">' . esc_html($label) . '</span>';
        }

        $html .= '</span>';

        return $html;
    }
}
