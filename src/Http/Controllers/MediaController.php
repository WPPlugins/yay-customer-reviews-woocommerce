<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Services\MediaService;
use YayRev\Repositories\ReviewRepository;
use YayRev\Services\ReviewAccessService;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * MediaController - REST API for review media
 */
class MediaController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'media';

    private MediaService $media_service;
    private ReviewRepository $review_repository;

    public function __construct(MediaService $media_service, ReviewRepository $review_repository) {
        $this->media_service = $media_service;
        $this->review_repository = $review_repository;
    }

    /**
     * Public unless the "require login to view reviews" setting is on.
     *
     * @return true|\WP_Error
     */
    public function view_permission() {
        return yayrev_container()->get(ReviewAccessService::class)->rest_can_view_product_reviews();
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // GET /yayrev/v1/reviews/{id}/media
        register_rest_route($this->namespace, '/reviews/(?P<id>\d+)/media', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_review_media'],
                'permission_callback' => [$this, 'view_permission'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);

        // GET /yayrev/v1/products/{id}/media
        register_rest_route($this->namespace, '/products/(?P<id>\d+)/media', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_product_media'],
                'permission_callback' => [$this, 'view_permission'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'type' => [
                        'type' => 'string',
                        'enum' => ['all', 'image', 'video'],
                        'default' => 'all',
                    ],
                    'rating' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 5,
                    ],
                    'page' => [
                        'type' => 'integer',
                        'default' => 1,
                        'minimum' => 1,
                    ],
                    'per_page' => [
                        'type' => 'integer',
                        'default' => 20,
                        'minimum' => 1,
                        'maximum' => 100,
                    ],
                ],
            ],
        ]);

        // DELETE /yayrev/v1/reviews/{id}/media/{media_id} (admin only)
        register_rest_route($this->namespace, '/reviews/(?P<id>\d+)/media/(?P<media_id>\d+)', [
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'delete_media'],
                'permission_callback' => [$this, 'admin_permissions_check'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'media_id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Admin permission check
     */
    public function admin_permissions_check(): bool {
        return Capabilities::can(Capabilities::MANAGE_REVIEWS);
    }

    /**
     * Get media for a single review
     */
    public function get_review_media(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');
        $review = $this->review_repository->find($review_id);

        if (!$review) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Review not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $media = $this->media_service->get_review_media($review_id);

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'review_id' => $review_id,
                'media' => $media,
                'count' => count($media),
            ],
        ], 200);
    }

    /**
     * Get all media for a product's reviews
     */
    public function get_product_media(WP_REST_Request $request): WP_REST_Response {
        $product_id = $request->get_param('id');
        $type_filter = $request->get_param('type');
        $rating_filter = $request->get_param('rating');
        $page = $request->get_param('page');
        $per_page = $request->get_param('per_page');

        // Get product
        $product = wc_get_product($product_id);
        if (!$product) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Product not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        // Build query args
        $args = [
            'number' => 100, // Get enough reviews to filter
        ];

        if ($rating_filter) {
            $args['meta_query'] = [
                [
                    'key' => 'rating',
                    'value' => $rating_filter,
                    'compare' => '=',
                ],
            ];
        }

        // Get reviews with media
        $reviews = $this->review_repository->get_with_media_for_product($product_id, $args);

        // Collect all media
        $all_media = [];

        foreach ($reviews as $review) {
            $review_media = $this->media_service->get_review_media($review->get_id());

            foreach ($review_media as $media) {
                // Apply type filter
                if ($type_filter !== 'all' && $media['type'] !== $type_filter) {
                    continue;
                }

                $media['review_id'] = $review->get_id();
                $media['review'] = [
                    'id' => $review->get_id(),
                    'author' => yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class)->get_review_display_name($review->get_id()),
                    'rating' => $review->get_rating(),
                    'title' => $review->get_title(),
                    'content' => wp_trim_words($review->get_content(), 20),
                    'date' => $review->get_date(),
                    'verified' => $review->is_verified_purchase(),
                ];

                $all_media[] = $media;
            }
        }

        // Calculate pagination
        $total = count($all_media);
        $total_pages = ceil($total / $per_page);
        $offset = ($page - 1) * $per_page;

        // Slice for pagination
        $paginated_media = array_slice($all_media, $offset, $per_page);

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'product_id' => $product_id,
                'media' => $paginated_media,
                'total' => $total,
                'total_pages' => $total_pages,
                'page' => $page,
                'per_page' => $per_page,
            ],
        ], 200);
    }

    /**
     * Delete a media item (admin only)
     */
    public function delete_media(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');
        $media_id = $request->get_param('media_id');

        $review = $this->review_repository->find($review_id);

        if (!$review) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Review not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        // Verify media belongs to review
        $stored_review_id = get_post_meta($media_id, MediaService::META_REVIEW_ID, true);

        if ((int) $stored_review_id !== $review_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Media does not belong to this review.', 'yay-customer-reviews-woocommerce'),
            ], 400);
        }

        // Delete
        $this->media_service->delete_review_media($review_id, [$media_id]);

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Media deleted successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }
}
