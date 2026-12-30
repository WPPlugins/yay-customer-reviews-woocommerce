<?php
/**
 * Widget Controller - REST API endpoints for widget operations
 *
 * @package YayReviews
 */

namespace YayRev\Http\Controllers;

use WP_Error;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use YayRev\Hooks\NewReviewPageHooks;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\WidgetReviewService;
use YayRev\Support\RateLimiter;
use YayRev\Support\RatingFilter;
use YayRev\Support\RestGuards;

defined('ABSPATH') || exit;

/**
 * WidgetController class
 */
class WidgetController {
    /**
     * Widget review service
     *
     * @var WidgetReviewService
     */
    private WidgetReviewService $review_service;

    private NewReviewPageHooks $new_review_page_hooks;

    /**
     * REST API namespace
     */
    private const NAMESPACE = 'yayrev/v1';

    // Render endpoint is a read-only UI convenience (no comment is inserted), so it
    // can afford a looser limit than a submit endpoint while still being tighter
    // than unlimited.
    private const RATE_LIMIT_RENDER_MAX = 30;
    private const RATE_LIMIT_RENDER_WINDOW = 60; // 1 minute

    /**
     * Constructor
     *
     * @param WidgetReviewService $review_service         Widget review service
     * @param NewReviewPageHooks  $new_review_page_hooks   Renders the review form for /reviews/new
     */
    public function __construct(WidgetReviewService $review_service, NewReviewPageHooks $new_review_page_hooks) {
        $this->review_service = $review_service;
        $this->new_review_page_hooks = $new_review_page_hooks;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Filter reviews endpoint
        register_rest_route(self::NAMESPACE, '/widgets/all-reviews/filter', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'filter_reviews'],
            'permission_callback' => [$this, 'check_permission'], // Public unless login-required setting is on
            'args'                => $this->get_filter_args(),
        ]);

        // Search products endpoint
        register_rest_route(self::NAMESPACE, '/widgets/products/search', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'search_products'],
            'permission_callback' => '__return_true',
            'args'                => [
                'term' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'product_id' => [
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'ids' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 20,
                    'minimum'           => 1,
                    'maximum'           => 50,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        // Server-rendered review-form HTML for a product - the same
        // comment_form() + ReviewFormHooks/MediaUploadHooks/RatingDisplayHooks
        // decorations used on the product page. Used by the /reviews/new product
        // picker to swap in a fully configured form after a product is selected.
        register_rest_route(self::NAMESPACE, '/widgets/review-form/render', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'render_review_form'],
            'permission_callback' => [RestGuards::class, 'verify_nonce'],
            'args'                => [
                'product_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        // AJAX submission for /reviews/new's classic comment_form() - see
        // NewReviewPageHooks::submit_review(). No 'args' schema: it reads $_POST
        // directly (mirrors wp-comments-post.php exactly, since the form's field
        // set already varies by settings - title/media/gdpr/purchase-variation
        // may or may not be present).
        register_rest_route(self::NAMESPACE, '/widgets/review-form/submit-new-review', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this->new_review_page_hooks, 'submit_review'],
            'permission_callback' => [RestGuards::class, 'verify_nonce'],
        ]);
    }


    /**
     * Return server-rendered review-form HTML for a product. GET, idempotent, no
     * side effects - eligibility (verified-buyer, guest rules, already-reviewed,
     * reviews-disabled) is enforced the same way it is for every other embed of
     * this form (comments_open() + our Hooks classes' own filters), and again at
     * submit time via the classic WP comment pipeline - this endpoint is a UI
     * convenience, not a security boundary.
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function render_review_form(WP_REST_Request $request): WP_REST_Response {
        $identifier = RateLimiter::get_identifier();
        if (RateLimiter::check('review_form_render', $identifier, self::RATE_LIMIT_RENDER_MAX, self::RATE_LIMIT_RENDER_WINDOW)) {
            return new WP_REST_Response([
                'success' => false,
                'code'    => 'rate_limited',
                'message' => __('Too many requests. Please try again later.', 'yay-customer-reviews-woocommerce'),
            ], 429);
        }

        $product_id = $request->get_param('product_id');
        $html = $this->new_review_page_hooks->render_review_form_html($product_id);

        if ($html === '') {
            return new WP_REST_Response([
                'success' => false,
                'code'    => 'invalid_product',
                'message' => __('Product not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $response = new WP_REST_Response([
            'success' => true,
            'data'    => [
                'html'       => $html,
                'product_id' => $product_id,
            ],
        ], 200);

        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->header('Pragma', 'no-cache');
        $response->header('Expires', '0');

        return $response;
    }

    /**
     * Get filter endpoint argument definitions
     *
     * @return array
     */
    private function get_filter_args(): array {
        return [
            'page' => [
                'type'              => 'integer',
                'default'           => 1,
                'minimum'           => 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'type'              => 'integer',
                'default'           => 10,
                'minimum'           => 1,
                'maximum'           => 50,
                'sanitize_callback' => 'absint',
            ],
            'min_rating' => [
                'type'              => 'integer',
                'default'           => 0,
                'minimum'           => 0,
                'maximum'           => 5,
                'sanitize_callback' => 'absint',
            ],
            // The shopper's exact rating choice (filter_rating_mode="exact"); 0 = none.
            'rating' => [
                'type'              => 'integer',
                'default'           => 0,
                'minimum'           => 0,
                'maximum'           => 5,
                'sanitize_callback' => 'absint',
            ],
            'product_id' => [
                'type'              => 'integer',
                'default'           => null,
                'sanitize_callback' => function ($value) {
                    return $value ? absint($value) : null;
                },
            ],
            'verified' => [
                'default'           => null,
                'sanitize_callback' => function ($value) {
                    if ($value === '' || $value === null || $value === false) {
                        return null;
                    }
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? true : null;
                },
            ],
            'has_media' => [
                'default'           => null,
                'sanitize_callback' => function ($value) {
                    if ($value === '' || $value === null || $value === false) {
                        return null;
                    }
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? true : null;
                },
            ],
            'search' => [
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'sort' => [
                'type'    => 'string',
                'default' => 'date',
                'enum'    => ['date', 'rating', 'helpful'],
            ],
            // Display control attributes
            'show_product' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_author' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_date' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_verified' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_badges' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_media' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_topics' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_replies' => [
                'type'              => 'boolean',
                'default'           => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            ];
    }

    /**
     * Permission callback - blocks guests when "reviews login required" is enabled
     *
     * @return bool|WP_Error
     */
    public function check_permission() {
        return yayrev_container()->get(ReviewAccessService::class)->rest_can_view_product_reviews();
    }

    /**
     * Handle filter reviews request
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function filter_reviews(WP_REST_Request $request): WP_REST_Response {
        // Rate limiting - check() both checks and records the attempt
        $identifier = RateLimiter::get_identifier();
        if (RateLimiter::check('widget_filter', $identifier, 60, 60)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Too many requests. Please try again later.', 'yay-customer-reviews-woocommerce'),
            ], 429);
        }

        // Map sort to orderby
        $sort = $request->get_param('sort');
        switch ($sort) {
            case 'rating':
            case 'helpful':
                $orderby = 'meta_value_num';
                break;
            default:
                $orderby = 'comment_date_gmt';
        }

        // Get filtered reviews
        $rating_args = RatingFilter::to_query_args(
            (int) $request->get_param('min_rating'),
            RatingFilter::MODE_MIN,
            (int) $request->get_param('rating')
        );
        $result = $this->review_service->get_all_reviews([
            'min_rating'  => $rating_args['min_rating'],
            'rating'      => $rating_args['rating'],
            'product_id'  => $request->get_param('product_id'),
            'verified'    => $request->get_param('verified'),
            'has_media'   => $request->get_param('has_media'),
            'search'      => $request->get_param('search'),
            'orderby'     => $orderby,
            'order'       => 'DESC',
            'per_page'    => $request->get_param('per_page'),
            'page'        => $request->get_param('page'),
            'sort'        => $sort,
            'with_replies' => (bool) $request->get_param('show_replies'),
        ]);

        // Render HTML
        $reviews_html = $this->render_reviews_html($result['reviews'], $request);
        $pagination_html = $this->render_pagination_html(
            $result['total'],
            $result['pages'],
            $result['current_page']
        );

        $response = new WP_REST_Response([
            'success' => true,
            'data'    => [
                'html'            => $reviews_html,
                'pagination_html' => $pagination_html,
                'count_html'      => yayrev_get_template_html('widgets/all-reviews/count.php', [
                    'total'    => $result['total'],
                    'current'  => $result['current_page'],
                    'per_page' => $request->get_param('per_page'),
                    'shown'    => count($result['reviews']),
                ]),
                'total'           => $result['total'],
                'pages'           => $result['pages'],
                'current_page'    => $result['current_page'],
            ],
        ], 200);

        // Prevent object cache plugins from caching filtered results
        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->header('Pragma', 'no-cache');
        $response->header('Expires', '0');

        return $response;
    }

    /**
     * Handle product search request
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function search_products(WP_REST_Request $request): WP_REST_Response {
        // Rate limiting - this endpoint is public/unauthenticated and, since the
        // /reviews/new product picker calls it on (debounced) keystrokes, is now
        // more exposed than the admin-only combobox it originally served. Mirrors
        // the sibling filter route's limit above.
        $identifier = RateLimiter::get_identifier();
        if (RateLimiter::check('widget_product_search', $identifier, 60, 60)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Too many requests. Please try again later.', 'yay-customer-reviews-woocommerce'),
            ], 429);
        }

        $term = $request->get_param('term');
        $limit = $request->get_param('limit');
        $product_id = $request->get_param('product_id');
        $ids_param = $request->get_param('ids');

        // ids=/product_id= need draft/private products for the admin-settings app's
        // config chips, but permission_callback is __return_true (term= must stay
        // public) - so gate the broader status list by capability instead.
        $can_view_all_statuses = current_user_can('edit_products');
        $allowed_statuses = $can_view_all_statuses ? ['publish', 'private', 'draft'] : ['publish'];

        // Precedence when multiple params are sent: ids -> product_id -> term
        // If a batch of ids is requested, resolve them all in one round trip
        if (!empty($ids_param)) {
            $valid_ids = array_values(array_unique(array_filter(
                array_map('absint', explode(',', $ids_param))
            )));

            if (empty($valid_ids)) {
                return new WP_REST_Response([
                    'success' => true,
                    'data'    => [],
                ], 200);
            }

            $products = wc_get_products([
                'include' => $valid_ids,
                'orderby' => 'title',
                'order'   => 'ASC',
                'status'  => $allowed_statuses,
            ]);

            return new WP_REST_Response([
                'success' => true,
                'data'    => array_map(function ($product) {
                    return [
                        'id'    => $product->get_id(),
                        'name'  => $product->get_name(),
                        'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: '',
                    ];
                }, $products),
            ], 200);
        }

        // If specific product_id requested, return just that product
        if ($product_id) {
            $product = wc_get_product($product_id);
            if ($product && in_array($product->get_status(), $allowed_statuses, true)) {
                return new WP_REST_Response([
                    'success' => true,
                    'data'    => [[
                        'id'    => $product->get_id(),
                        'name'  => $product->get_name(),
                        'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: '',
                    ]],
                ], 200);
            }
            return new WP_REST_Response([
                'success' => true,
                'data'    => [],
            ], 200);
        }

        $products = $this->review_service->search_products($term, $limit);

        return new WP_REST_Response([
            'success' => true,
            'data'    => $products,
        ], 200);
    }

    /**
     * Render reviews list as HTML
     *
     * @param array $reviews Reviews array
     * @param WP_REST_Request $request Request object
     * @return string
     */
    private function render_reviews_html(array $reviews, $request): string {
        if (empty($reviews)) {
            return yayrev_get_template_html('widgets/all-reviews/empty.php', ['filtered' => true]);
        }

        $related = null;
        $html = '';
        foreach ($reviews as $review) {
            $html .= yayrev_get_template_html('widgets/all-reviews/review-item.php', [
                'review'        => $review,
                'show_product'  => $request->get_param('show_product') ?? true,
                'show_author'   => $request->get_param('show_author') ?? true,
                'show_date'     => $request->get_param('show_date') ?? true,
                'show_verified' => $request->get_param('show_verified') ?? true,
                'show_badges'   => $request->get_param('show_badges') ?? true,
                'show_media'    => $request->get_param('show_media') ?? true,
                'show_topics'   => $request->get_param('show_topics') ?? true,
                'show_replies'  => $request->get_param('show_replies') ?? true,
                'related'       => $related,
            ]);
        }

        return $html;
    }

    /**
     * Render pagination HTML
     *
     * @param int $total Total reviews
     * @param int $pages Total pages
     * @param int $current Current page
     * @return string
     */
    private function render_pagination_html(int $total, int $pages, int $current): string {
        if ($pages <= 1) {
            return '';
        }

        return yayrev_get_template_html('widgets/all-reviews/pagination.php', [
            'total'   => $total,
            'pages'   => $pages,
            'current' => $current,
        ]);
    }

}
