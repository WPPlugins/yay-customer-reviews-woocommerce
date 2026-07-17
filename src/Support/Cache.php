<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Cache - Simple caching wrapper using WordPress transients
 */
class Cache {
    /**
     * Default cache expiration (1 hour)
     */
    private const DEFAULT_EXPIRATION = 3600;

    /**
     * Cache key prefix
     */
    private const PREFIX = 'yayrev_';

    /**
     * Get cached value or compute and cache
     *
     * @param string $key Cache key
     * @param callable $callback Function to compute value
     * @param int $expiration Cache expiration in seconds
     * @return mixed
     */
    public static function remember(string $key, callable $callback, int $expiration = self::DEFAULT_EXPIRATION) {
        $cached = self::get($key);

        if ($cached != null) {
            return $cached;
        }

        $value = $callback();
        self::set($key, $value, $expiration);

        return $value;
    }

    /**
     * Get cached value
     *
     * @param string $key Cache key
     * @return mixed|null Null if not found
     */
    public static function get(string $key) {
        $value = get_transient(self::PREFIX . $key);

        if ($value === false) {
            return null;
        }

        return $value;
    }

    /**
     * Set cached value
     *
     * @param string $key Cache key
     * @param mixed $value Value to cache
     * @param int $expiration Cache expiration in seconds
     * @return bool
     */
    public static function set(string $key, $value, int $expiration = self::DEFAULT_EXPIRATION): bool {
        return set_transient(self::PREFIX . $key, $value, $expiration);
    }

    /**
     * Delete cached value
     *
     * @param string $key Cache key
     * @return bool
     */
    public static function delete(string $key): bool {
        return delete_transient(self::PREFIX . $key);
    }

    /**
     * Delete multiple cached values by pattern
     *
     * @param string $pattern Key pattern (e.g., 'product_*')
     * @return int Number of deleted entries
     */
    public static function delete_pattern(string $pattern): int {
        global $wpdb;

        $pattern = self::PREFIX . str_replace('*', '%', $pattern);

        // Get matching transients
        $results = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options}
                WHERE option_name LIKE %s",
                '_transient_' . $pattern
            )
        );

        $deleted = 0;
        foreach ($results as $option_name) {
            $transient_name = str_replace('_transient_', '', $option_name);
            if (delete_transient($transient_name)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Flush all plugin cache
     *
     * @return int Number of deleted entries
     */
    public static function flush(): int {
        return self::delete_pattern('*');
    }

    /**
     * Generate cache key from arguments
     *
     * @param string $prefix Key prefix
     * @param mixed ...$args Arguments to hash
     * @return string
     */
    public static function key(string $prefix, ...$args): string {
        $hash = md5(serialize($args));
        return $prefix . '_' . $hash;
    }

    /**
     * Cache product rating data
     *
     * @param int $product_id Product ID
     * @param array $data Rating data
     * @param int $expiration Cache expiration
     * @return bool
     */
    public static function set_product_rating(int $product_id, array $data, int $expiration = 3600): bool {
        return self::set('product_rating_' . $product_id, $data, $expiration);
    }

    /**
     * Get cached product rating
     *
     * @param int $product_id Product ID
     * @return array|null
     */
    public static function get_product_rating(int $product_id): ?array {
        $value = self::get('product_rating_' . $product_id);
        return is_array($value) ? $value : null;
    }

    /**
     * Invalidate product rating cache
     *
     * @param int $product_id Product ID
     * @return bool
     */
    public static function invalidate_product_rating(int $product_id): bool {
        return self::delete('product_rating_' . $product_id);
    }

    /**
     * Cache analytics data
     *
     * @param string $type Analytics type
     * @param array $data Analytics data
     * @param int $expiration Cache expiration
     * @return bool
     */
    public static function set_analytics(string $type, array $data, int $expiration = 1800): bool {
        return self::set('analytics_' . $type, $data, $expiration);
    }

    /**
     * Get cached analytics data
     *
     * @param string $type Analytics type
     * @return array|null
     */
    public static function get_analytics(string $type): ?array {
        $value = self::get('analytics_' . $type);
        return is_array($value) ? $value : null;
    }

    /**
     * Invalidate all analytics cache
     *
     * @return int
     */
    public static function invalidate_analytics(): int {
        return self::delete_pattern('analytics_*');
    }

    /**
     * Invalidate email stats cache (dashboard counters)
     *
     * Call this when email queue changes (create/sent/failed/cancelled)
     * or when tracking events occur (open/click)
     *
     * @return int Number of deleted entries
     */
    public static function invalidate_email_stats(): int {
        return self::delete_pattern('dashboard_*');
    }

    /**
     * Invalidate all caches feeding the dashboard (overview, review overview,
     * rating distribution). `get_dashboard_data()` wraps these in its own
     * `dashboard_*` cache, but also reads their cached sub-results directly,
     * so all four patterns must be cleared together or the dashboard keeps
     * serving stale nested data even after its own wrapper is busted.
     *
     * @return int Number of deleted entries
     */
    public static function invalidate_dashboard(): int {
        $deleted = self::invalidate_analytics();
        $deleted += self::delete_pattern('dashboard_*');
        $deleted += self::delete_pattern('review_overview_*');
        $deleted += self::delete_pattern('rating_dist_*');

        return $deleted;
    }

    /**
     * Invalidate media overview cache
     *
     * Call this when media is uploaded or deleted
     *
     * @return bool
     */
    public static function invalidate_media_overview(): bool {
        return self::delete('analytics_media_overview');
    }
}
