<?php
namespace YayRev\Services;

use YayRev\Contracts\AIClientInterface;

defined('ABSPATH') || exit;

/**
 * GeminiClient - Google Gemini API wrapper for BYOK mode
 *
 * Used when customers bring their own Gemini API key.
 * Calls Gemini API directly with no quota limits.
 */
class GeminiClient implements AIClientInterface {
    private string $api_key;
    private string $model;
    private string $base_url;
    private int $timeout;

    public function __construct(string $api_key = '') {
        $this->api_key = $api_key;
        $this->model = defined('YAYREV_GEMINI_MODEL') ? YAYREV_GEMINI_MODEL : 'gemini-2.5-flash';
        $this->base_url = defined('YAYREV_GEMINI_API_URL')
            ? YAYREV_GEMINI_API_URL
            : 'https://generativelanguage.googleapis.com/v1beta/models';
        $this->timeout = defined('YAYREV_GEMINI_TIMEOUT') ? YAYREV_GEMINI_TIMEOUT : 30;
    }

    /**
     * Generate review summary via Gemini API
     */
    public function generate_summary(string $product_name, array $reviews, string $language = 'en'): array {
        if (empty($reviews)) {
            return [
                'success' => false,
                'error' => 'no_reviews',
                'message' => __('No reviews provided.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        if (empty($this->api_key)) {
            return [
                'success' => false,
                'error' => 'no_api_key',
                'message' => __('API key not configured.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        $prompt = $this->build_prompt($product_name, $reviews, $language);

        return $this->call_api($prompt);
    }

    /**
     * Test API connection
     */
    public function test_connection(): array {
        if (empty($this->api_key)) {
            return [
                'success' => false,
                'error' => 'no_api_key',
                'message' => __('API key is required.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        $url = sprintf(
            '%s/%s:generateContent?key=%s',
            $this->base_url,
            $this->model,
            $this->api_key
        );

        $body = [
            'contents' => [
                ['parts' => [['text' => 'Reply with just: OK']]]
            ],
        ];

        $response = wp_remote_post($url, [
            'timeout' => 10,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => 'network_error',
                'message' => $response->get_error_message(),
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 200) {
            return [
                'success' => true,
                'message' => __('Connection successful.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        return $this->handle_error($status_code, wp_remote_retrieve_body($response));
    }

    /**
     * Build prompt for review summarization
     */
    private function build_prompt(string $product_name, array $reviews, string $language): string {
        $result = $this->format_reviews_for_prompt($reviews);
        $reviews_text = $result['text'];
        $review_count = $result['count'];
        $rated_count = $result['rated_count'];
        $avg_rating = $result['avg_rating'];

        // Build average info only if there are rated reviews
        $avg_info = '';
        if ($rated_count > 0) {
            $avg_info = " (avg {$avg_rating}/5 from {$rated_count} rated)";
        }

        return <<<PROMPT
Summarize these {$review_count} customer reviews for "{$product_name}"{$avg_info}.

{$reviews_text}

Summarize the common thoughts, opinions, and feedback from customers about this product. Focus on what customers frequently mention.

Return JSON only:
{"summary":"2-3 sentences, max 80 words","sentiment":"positive|mixed|negative"}

Language: {$language}. Be concise and factual.
PROMPT;
    }

    /**
     * Format reviews array for prompt
     */
    private function format_reviews_for_prompt(array $reviews): array {
        $formatted = [];
        $total_rating = 0;
        $rated_count = 0;
        $count = 0;

        foreach ($reviews as $index => $review) {
            // Limit to 50 reviews for token efficiency
            if ($index >= 50) {
                break;
            }

            $rating = (int) get_comment_meta($review->comment_ID, 'rating', true);
            $content = wp_strip_all_tags($review->comment_content);
            $title = get_comment_meta($review->comment_ID, '_yayrev_title', true);

            // Truncate long reviews
            if (strlen($content) > 500) {
                $content = substr($content, 0, 500) . '...';
            }

            // Build entry - only include rating if > 0
            $entry = '';
            if ($rating > 0) {
                $entry = "Rating: {$rating}/5";
                $total_rating += $rating;
                $rated_count++;
            }
            if (!empty($title)) {
                $entry .= ($entry ? ' | ' : '') . "Title: {$title}";
            }
            if ($entry) {
                $entry .= "\n";
            }
            $entry .= $content;

            $formatted[] = $entry;
            $count++;
        }

        return [
            'text' => implode("\n---\n", $formatted),
            'count' => $count,
            'rated_count' => $rated_count,
            'avg_rating' => $rated_count > 0 ? round($total_rating / $rated_count, 1) : 0,
        ];
    }

    /**
     * Call Gemini API
     */
    private function call_api(string $prompt): array {
        $result = $this->request_generate_content($prompt);

        if (!$result['success']) {
            return $result;
        }

        return $this->parse_response($result['text']);
    }

    /**
     * Send prompt to Gemini generateContent endpoint and extract the raw text part.
     * Shared HTTP/extraction step for both summary and classification calls.
     */
    private function request_generate_content(string $prompt): array {
        $url = sprintf(
            '%s/%s:generateContent?key=%s',
            $this->base_url,
            $this->model,
            $this->api_key
        );

        $body = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'topK' => 40,
                'topP' => 0.95,
                'maxOutputTokens' => 4096,
                'responseMimeType' => 'application/json',
            ],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ],
        ];

        $response = wp_remote_post($url, [
            'timeout' => $this->timeout,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($body),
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

        if ($status_code !== 200) {
            return $this->handle_error($status_code, $body);
        }

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'error' => 'invalid_json',
                'message' => __('Failed to parse API response.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        $candidates = $data['candidates'] ?? [];
        if (empty($candidates)) {
            return [
                'success' => false,
                'error' => 'no_candidates',
                'message' => __('No response generated.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        $text = $candidates[0]['content']['parts'][0]['text'] ?? '';

        if (empty($text)) {
            return [
                'success' => false,
                'error' => 'empty_response',
                'message' => __('Empty response from API.', 'yay-customer-reviews-woocommerce'),
            ];
        }

        return ['success' => true, 'text' => $text];
    }

    /**
     * Decode JSON from model text, falling back to markdown-fenced or embedded JSON
     */
    private function decode_json_from_text(string $text): ?array {
        $decoded = json_decode($text, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        if (preg_match('/```json\s*(.*?)\s*```/s', $text, $matches)) {
            $decoded = json_decode($matches[1], true);
        } elseif (preg_match('/\{[\s\S]*\}/s', $text, $matches)) {
            $decoded = json_decode($matches[0], true);
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Parse API response
     */
    private function parse_response(string $text): array {
        $summary_data = $this->decode_json_from_text($text);

        if (!$summary_data || !isset($summary_data['summary'])) {
            return [
                'success' => false,
                'error' => 'invalid_format',
                'message' => __('Invalid response format.', 'yay-customer-reviews-woocommerce'),
                'raw' => $text,
            ];
        }

        return [
            'success' => true,
            'data' => [
                'summary' => sanitize_text_field($summary_data['summary']),
                'sentiment' => in_array($summary_data['sentiment'] ?? '', ['positive', 'mixed', 'negative'], true)
                    ? $summary_data['sentiment']
                    : 'mixed',
            ],
        ];
    }

    /**
     * Handle API errors
     */
    private function handle_error(int $status_code, string $body): array {
        $data = json_decode($body, true);
        $error_message = $data['error']['message'] ?? __('Unknown error.', 'yay-customer-reviews-woocommerce');

        $error_map = [
            400 => [
                'error' => 'bad_request',
                'message' => __('Invalid request.', 'yay-customer-reviews-woocommerce'),
            ],
            401 => [
                'error' => 'unauthorized',
                'message' => __('Invalid API key.', 'yay-customer-reviews-woocommerce'),
            ],
            403 => [
                'error' => 'forbidden',
                'message' => __('API key lacks permission.', 'yay-customer-reviews-woocommerce'),
            ],
            404 => [
                'error' => 'not_found',
                'message' => __('Model not found.', 'yay-customer-reviews-woocommerce'),
            ],
            429 => [
                'error' => 'quota_exceeded',
                'message' => $error_message ?: __('API quota exceeded. Check your Google Cloud billing or try a different model.', 'yay-customer-reviews-woocommerce'),
            ],
            500 => [
                'error' => 'server_error',
                'message' => __('Gemini API server error.', 'yay-customer-reviews-woocommerce'),
            ],
            503 => [
                'error' => 'unavailable',
                'message' => __('Gemini API temporarily unavailable.', 'yay-customer-reviews-woocommerce'),
            ],
        ];

        $error = $error_map[$status_code] ?? [
            'error' => 'api_error',
            'message' => $error_message,
        ];

        return array_merge(['success' => false, 'status_code' => $status_code], $error);
    }
}
