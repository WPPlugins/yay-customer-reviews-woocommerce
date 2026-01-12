<?php
namespace YayRev\Services;

use YayRev\Contracts\AIClientInterface;

defined('ABSPATH') || exit;

/**
 * ProxyClient - Calls YayReviews proxy API for AI summarization
 *
 * Used for default API mode. Benefits:
 * - Your Gemini API key never exposed to plugin code
 * - Server-side quota enforcement (unhackable)
 * - License validation per request
 * - Can rotate API key without plugin update
 * - Can ban abusive sites
 */
class ProxyClient implements AIClientInterface {
    private string $base_url;
    private string $license_key;
    private string $site_url;
    private int $timeout;

    public function __construct() {
        $this->base_url = defined('YAYREV_PROXY_API_URL')
            ? YAYREV_PROXY_API_URL
            : 'https://api.yayreviews.com/v1';
        $this->license_key = get_option('yayrev_license_key', '');
        $this->site_url = home_url();
        $this->timeout = defined('YAYREV_PROXY_TIMEOUT') ? YAYREV_PROXY_TIMEOUT : 45;
    }

    /**
     * Generate review summary via proxy
     */
    public function generate_summary(string $product_name, array $reviews, string $language = 'en'): array {
        if (empty($reviews)) {
            return [
                'success' => false,
                'error' => 'no_reviews',
                'message' => __('No reviews provided.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        $reviews_data = $this->format_reviews($reviews);

        return $this->call_proxy('/ai/summarize', [
            'license_key' => $this->license_key,
            'site_url' => $this->site_url,
            'product_name' => $product_name,
            'reviews' => $reviews_data,
            'language' => $language,
        ]);
    }

    /**
     * Test proxy connection
     */
    public function test_connection(): array {
        return $this->call_proxy('/ai/test', [
            'license_key' => $this->license_key,
            'site_url' => $this->site_url,
        ]);
    }

    /**
     * Get current quota status from proxy
     */
    public function get_quota(): array {
        $response = $this->call_proxy('/ai/quota', [
            'license_key' => $this->license_key,
            'site_url' => $this->site_url,
        ]);

        if (!$response['success']) {
            return [
                'used' => 0,
                'limit' => 10,
                'remaining' => 10,
                'resets_at' => '',
            ];
        }

        return $response['quota'] ?? [
            'used' => 0,
            'limit' => 10,
            'remaining' => 10,
            'resets_at' => '',
        ];
    }

    /**
     * Format reviews for proxy API
     */
    private function format_reviews(array $reviews): array {
        $formatted = [];

        foreach ($reviews as $index => $review) {
            // Limit to 50 reviews for token efficiency
            if ($index >= 50) {
                break;
            }

            $rating = (int) get_comment_meta($review->comment_ID, 'rating', true);
            $content = wp_strip_all_tags($review->comment_content);
            $title = get_comment_meta($review->comment_ID, '_yayrev_title', true);

            // Truncate long reviews to save tokens
            if (strlen($content) > 500) {
                $content = substr($content, 0, 500) . '...';
            }

            $formatted[] = [
                'rating' => $rating,
                'title' => $title ?: '',
                'content' => $content,
                'date' => $review->comment_date_gmt,
            ];
        }

        return $formatted;
    }

    /**
     * Call proxy API endpoint
     */
    private function call_proxy(string $endpoint, array $data): array {
        $url = $this->base_url . $endpoint;

        $response = wp_remote_post($url, [
            'timeout' => $this->timeout,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Plugin-Version' => defined('YAYREV_VERSION') ? YAYREV_VERSION : '1.0.0',
            ],
            'body' => wp_json_encode($data),
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => 'network_error',
                'message' => $response->get_error_message(),
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            // Include debug info for troubleshooting
            $debug_body = substr($body, 0, 200);
            return [
                'success' => false,
                'error' => 'invalid_response',
                'message' => sprintf(
                    __('Invalid response from server (HTTP %d). Check proxy URL configuration. Response: %s', 'yay-customer-reviews-woocommerce'),
                    $status_code,
                    $debug_body
                ),
                'debug' => [
                    'url' => $url,
                    'status_code' => $status_code,
                    'body_preview' => $debug_body,
                ],
            ];
        }

        // Handle HTTP errors
        if ($status_code !== 200) {
            return $this->handle_error($status_code, $result);
        }

        return $result;
    }

    /**
     * Handle proxy API errors
     */
    private function handle_error(int $status_code, ?array $data): array {
        $error_map = [
            400 => [
                'error' => 'bad_request',
                'message' => __('Invalid request.', 'yay-customer-reviews-woocommerce'),
            ],
            401 => [
                'error' => 'invalid_license',
                'message' => __('Invalid or expired license key.', 'yay-customer-reviews-woocommerce'),
            ],
            403 => [
                'error' => 'domain_mismatch',
                'message' => __('License not valid for this domain.', 'yay-customer-reviews-woocommerce'),
            ],
            429 => [
                'error' => 'quota_exceeded',
                'message' => __('Daily summary limit reached. Add your own API key for unlimited summaries.', 'yay-customer-reviews-woocommerce'),
            ],
            500 => [
                'error' => 'server_error',
                'message' => __('Server error. Please try again later.', 'yay-customer-reviews-woocommerce'),
            ],
            503 => [
                'error' => 'unavailable',
                'message' => __('Service temporarily unavailable.', 'yay-customer-reviews-woocommerce'),
            ],
        ];

        $error = $error_map[$status_code] ?? [
            'error' => 'api_error',
            'message' => $data['message'] ?? __('Unknown error.', 'yay-customer-reviews-woocommerce'),
        ];

        // Include quota info if available (for quota_exceeded errors)
        if (isset($data['quota'])) {
            $error['quota'] = $data['quota'];
        }

        return array_merge(['success' => false, 'status_code' => $status_code], $error);
    }
}
