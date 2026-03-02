<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * RateLimiter - Simple rate limiting using transients
 */
class RateLimiter {
    /**
     * Check if action is rate limited
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @param int $max_attempts Maximum attempts allowed
     * @param int $window_seconds Time window in seconds
     * @return bool True if rate limited (should block)
     */
    public static function is_limited(
        string $action,
        string $identifier,
        int $max_attempts = 5,
        int $window_seconds = 60
    ): bool {
        $key = self::get_key($action, $identifier);
        $attempts = get_transient($key);

        if ($attempts === false) {
            return false;
        }

        return (int) $attempts >= $max_attempts;
    }

    /**
     * Record an attempt
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @param int $window_seconds Time window in seconds
     * @return int Current attempt count
     */
    public static function hit(
        string $action,
        string $identifier,
        int $window_seconds = 60
    ): int {
        $key = self::get_key($action, $identifier);
        $attempts = get_transient($key);

        if ($attempts === false) {
            $attempts = 0;
        }

        $attempts = (int) $attempts + 1;
        set_transient($key, $attempts, $window_seconds);

        return $attempts;
    }

    /**
     * Check and record in one call
     *
     * Note: This has a small TOCTOU window — two concurrent requests can both pass
     * is_limited() before either calls hit(), allowing up to 2× the limit in a burst.
     * Acceptable for transient-backed WordPress environments with typical traffic.
     * For high-concurrency environments, use an atomic backend (Redis INCR).
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @param int $max_attempts Maximum attempts allowed
     * @param int $window_seconds Time window in seconds
     * @return bool True if rate limited (should block)
     */
    public static function check(
        string $action,
        string $identifier,
        int $max_attempts = 5,
        int $window_seconds = 60
    ): bool {
        if (self::is_limited($action, $identifier, $max_attempts, $window_seconds)) {
            return true;
        }

        self::hit($action, $identifier, $window_seconds);
        return false;
    }

    /**
     * Reset rate limit for identifier
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @return void
     */
    public static function reset(string $action, string $identifier): void {
        delete_transient(self::get_key($action, $identifier));
    }

    /**
     * Get remaining attempts
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @param int $max_attempts Maximum attempts allowed
     * @return int Remaining attempts
     */
    public static function remaining(
        string $action,
        string $identifier,
        int $max_attempts = 5
    ): int {
        $key = self::get_key($action, $identifier);
        $attempts = get_transient($key);

        if ($attempts === false) {
            return $max_attempts;
        }

        return max(0, $max_attempts - (int) $attempts);
    }

    /**
     * Get client IP address
     *
     * @return string
     */
    public static function get_client_ip(): string {
        // Only trust proxy headers when explicitly opted-in (site behind Cloudflare/load balancer)
        $ip_keys = ['REMOTE_ADDR'];

        if (defined('YAYREV_TRUST_PROXY_HEADERS') && YAYREV_TRUST_PROXY_HEADERS) {
            $ip_keys = [
                'HTTP_CF_CONNECTING_IP', // Cloudflare
                'HTTP_X_FORWARDED_FOR',
                'HTTP_X_REAL_IP',
                'REMOTE_ADDR',
            ];
        }

        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER[$key]));
                // Handle comma-separated IPs (X-Forwarded-For)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }

    /**
     * Get user identifier (user ID or IP)
     *
     * @return string
     */
    public static function get_identifier(): string {
        if (is_user_logged_in()) {
            return 'user_' . get_current_user_id();
        }

        return 'ip_' . self::get_client_ip();
    }

    /**
     * Generate transient key
     *
     * @param string $action Action identifier
     * @param string $identifier User/IP identifier
     * @return string
     */
    private static function get_key(string $action, string $identifier): string {
        return 'yayrev_rl_' . md5($action . '_' . $identifier);
    }
}
