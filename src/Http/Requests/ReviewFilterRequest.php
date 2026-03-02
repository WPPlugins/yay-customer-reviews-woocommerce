<?php
namespace YayRev\Http\Requests;

defined('ABSPATH') || exit;

/**
 * ReviewFilterRequest - DTO for review filter endpoint
 *
 * Handles validation and sanitization of filter parameters
 */
class ReviewFilterRequest {
    public int $product_id;
    public array $ratings = [];
    public int $rating_levels = 5; // Total levels (5 for stars, 3 for emoji, etc.)
    public ?string $content_length = null;
    public ?string $time_period = null;
    public bool $verified_only = false;
    public bool $has_media = false;
    public bool $has_reply = false;
    public string $sort_by = 'recent';
    public int $page = 1;
    public int $per_page = 10;
    public bool $go_to_last = false; // Go to last page (for rewind pagination UX)

    /**
     * Check if URL has any filter parameters
     */
    public static function has_url_filters(): bool {
        // Always return that it has filters
        return true;
        $filter_params = ['ratings', 'content_length', 'time_period',
                          'verified_only', 'has_media', 'has_reply',
                          'sort_by'];
        foreach ($filter_params as $param) {
            if (!empty($_GET[$param])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Create DTO from URL parameters (for initial page load)
     *
     * @param int $product_id Product ID
     * @param int $per_page Reviews per page
     * @return self|null Null if no URL filters present
     */
    public static function from_url(int $product_id, int $per_page = 10): ?self {
        if (!self::has_url_filters()) {
            return null;
        }

        $dto = new self();
        $dto->product_id = $product_id;
        $dto->ratings = isset($_GET['ratings'])
            ? array_map('absint', explode(',', sanitize_text_field(wp_unslash($_GET['ratings']))))
            : [];
        $dto->rating_levels = max(2, min(5, absint($_GET['rating_levels'] ?? 5)));
        $dto->content_length = sanitize_key($_GET['content_length'] ?? '') ?: null;
        $dto->time_period = sanitize_key($_GET['time_period'] ?? '') ?: null;
        $dto->verified_only = ($_GET['verified_only'] ?? '') === '1';
        $dto->has_media = ($_GET['has_media'] ?? '') === '1';
        $dto->has_reply = ($_GET['has_reply'] ?? '') === '1';
        $dto->sort_by = sanitize_key($_GET['sort_by'] ?? '') ?: 'recent';
        $dto->page = max(1, absint($_GET['paged'] ?? $_GET['page'] ?? 1));
        $dto->per_page = $per_page;

        return $dto;
    }

    /**
     * Create DTO from REST request
     */
    public static function from_request(\WP_REST_Request $request): self {
        $dto = new self();
        $dto->product_id = absint($request->get_param('product_id'));
        $dto->ratings = array_map('absint', (array) $request->get_param('ratings'));
        $dto->rating_levels = max(2, min(5, absint($request->get_param('rating_levels')) ?: 5));
        $dto->content_length = sanitize_key($request->get_param('content_length'));
        $dto->time_period = sanitize_key($request->get_param('time_period'));
        $dto->verified_only = (bool) $request->get_param('verified_only');
        $dto->has_media = (bool) $request->get_param('has_media');
        $dto->has_reply = (bool) $request->get_param('has_reply');
        $dto->sort_by = sanitize_key($request->get_param('sort_by')) ?: 'recent';

        // Handle 'last' page for rewind pagination UX
        $page_param = $request->get_param('page');
        if ($page_param === 'last') {
            $dto->go_to_last = true;
            $dto->page = 1; // Will be recalculated in service
        } else {
            $dto->page = max(1, absint($page_param));
        }

        $dto->per_page = min(50, max(1, absint($request->get_param('per_page'))));
        return $dto;
    }

    /**
     * Validate request data
     *
     * @return \WP_Error|null Error if invalid, null if valid
     */
    public function validate(): ?\WP_Error {
        if ($this->product_id <= 0) {
            return new \WP_Error('invalid_product', 'Product ID required', ['status' => 400]);
        }
        if (get_post_type($this->product_id) !== 'product') {
            return new \WP_Error('not_product', 'Invalid product', ['status' => 404]);
        }

        // Filter ratings to valid range based on levels
        $max_level = $this->rating_levels;
        $this->ratings = array_filter($this->ratings, fn($r) => $r >= 1 && $r <= $max_level);

        // Validate content_length enum
        if ($this->content_length && !in_array($this->content_length, ['brief', 'detailed'], true)) {
            $this->content_length = null;
        }

        // Validate time_period enum
        if ($this->time_period && !in_array($this->time_period, ['month', '6months', 'year'], true)) {
            $this->time_period = null;
        }

        // Validate sort_by enum
        if (!in_array($this->sort_by, ['recent', 'helpful', 'highest', 'lowest'], true)) {
            $this->sort_by = 'recent';
        }

        return null;
    }

    /**
     * Get list of active filter names
     */
    public function get_active_filters(): array {
        $active = [];
        if (!empty($this->ratings)) {
            $active[] = 'ratings';
        }
        if ($this->content_length) {
            $active[] = 'content_length';
        }
        if ($this->time_period) {
            $active[] = 'time_period';
        }
        if ($this->verified_only) {
            $active[] = 'verified_only';
        }
        if ($this->has_media) {
            $active[] = 'has_media';
        }
        if ($this->has_reply) {
            $active[] = 'has_reply';
        }
        if ($this->sort_by !== 'recent') {
            $active[] = 'sort_by';
        }
        return $active;
    }
}
