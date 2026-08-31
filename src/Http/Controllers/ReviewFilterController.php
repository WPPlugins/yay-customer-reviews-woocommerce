<?php
namespace YayRev\Http\Controllers;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Http\Requests\ReviewFilterRequest;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\ReviewFilterService;

defined('ABSPATH') || exit;

/**
 * ReviewFilterController - REST API for AJAX review filtering
 *
 * Handles POST /yayrev/v1/reviews/filter endpoint for filtering
 * product reviews with multiple criteria and returning rendered HTML.
 */
class ReviewFilterController {
    private ReviewFilterService $filter_service;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(ReviewFilterService $filter_service) {
        $this->filter_service = $filter_service;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/reviews/filter', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'filter_reviews'],
            'permission_callback' => [$this, 'check_permission'], // Public unless login-required setting is on
            'args' => $this->get_filter_args(),
        ]);
    }

    /**
     * Permission callback - blocks guests when "reviews login required" is enabled
     *
     * @return bool|WP_Error
     */
    public function check_permission() {
        /** @var ReviewAccessService $review_access */
        $review_access = yayrev_container()->get(ReviewAccessService::class);

        if (!$review_access->can_view_product_reviews()) {
            return new WP_Error(
                'yayrev_login_required',
                __('Please log in to view reviews.', 'yay-customer-reviews-woocommerce'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Get endpoint argument definitions
     */
    private function get_filter_args(): array {
        return [
            'product_id' => [
                'required' => true,
                'type' => 'integer',
                'sanitize_callback' => 'absint',
                'description' => 'Product ID to filter reviews for',
            ],
            'ratings' => [
                'type' => 'array',
                'default' => [],
                'items' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 5,
                ],
                'description' => 'Array of rating levels to include',
            ],
            'rating_levels' => [
                'type' => 'integer',
                'default' => 5,
                'minimum' => 2,
                'maximum' => 5,
                'description' => 'Total number of rating levels (5 for stars, 3 for emoji, etc.)',
            ],
            'content_length' => [
                'type' => 'string',
                'enum' => ['brief', 'detailed'],
                'description' => 'Filter by content length: brief (<100 chars) or detailed (>300 chars)',
            ],
            'time_period' => [
                'type' => 'string',
                'enum' => ['month', '6months', 'year'],
                'description' => 'Filter by time period',
            ],
            'verified_only' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Only show verified purchase reviews',
            ],
            'has_media' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Only show reviews with photos/videos',
            ],
            'has_reply' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Only show reviews with store replies',
            ],
            'sort_by' => [
                'type' => 'string',
                'default' => 'recent',
                'enum' => ['recent', 'helpful', 'highest', 'lowest'],
                'description' => 'Sort order for reviews',
            ],
            'page' => [
                'type' => ['integer', 'string'],
                'default' => 1,
                'description' => 'Page number or "last" for last page (rewind pagination)',
            ],
            'per_page' => [
                'type' => 'integer',
                'default' => 10,
                'minimum' => 1,
                'maximum' => 50,
                'description' => 'Reviews per page (max 50)',
            ],
        ];
    }

    /**
     * Handle filter reviews request
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function filter_reviews(WP_REST_Request $request): WP_REST_Response {
        // Create and validate DTO
        $dto = ReviewFilterRequest::from_request($request);
        $error = $dto->validate();

        if ($error) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $error->get_error_message(),
                'code' => $error->get_error_code(),
            ], $error->get_error_data()['status'] ?? 400);
        }

        // All filtering now done at SQL level via comments_clauses hook
        $result = $this->filter_service->get_filtered_reviews($dto);

        // Render HTML using WooCommerce templates
        $html = $this->filter_service->render_reviews_html($result['comments'], $dto->product_id);
        $pagination = $result['total'] > 0
            ? $this->filter_service->render_pagination_html($result['total'], $result['pages'], $result['current_page'])
            : '';

        $response = new WP_REST_Response([
            'success' => true,
            'data' => [
                'html' => $html,
                'pagination_html' => $pagination,
                'total' => $result['total'],
                'pages' => $result['pages'],
                'current_page' => $result['current_page'],
                'filters_applied' => $dto->get_active_filters(),
                // Per-topic counts respecting every OTHER active filter, for the
                // "Customers say" chip badges (empty [] when Review Topics is off).
                'topic_facets' => $this->filter_service->get_topic_facet_counts($dto),
            ],
        ], 200);

        // Prevent object cache plugins from caching filtered results
        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->header('Pragma', 'no-cache');
        $response->header('Expires', '0');

        return $response;
    }
}
