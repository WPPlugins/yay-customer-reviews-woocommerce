<?php
namespace YayRev\Http\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YayRev\Models\Review;
use YayRev\Models\ReviewMeta;
use YayRev\Repositories\ReviewRepository;
use YayRev\Services\ReviewReplyService;
use YayRev\Support\Cache;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * AdminReviewController - REST API for admin-created reviews.
 *
 * Routes (all under yayrev/v1, permission: yayrev_manage_reviews):
 *   POST /admin/reviews                           → create review
 *   GET  /admin/products/search?q=               → search WC products
 *   GET  /admin/customers/search?q=              → search WC users
 *   GET  /admin/reviews/check-duplicate          → advisory duplicate check
 *   GET  /admin/reviews/{id}/reply-context       → data for the Reply to review popup
 */
class AdminReviewController {
    private const NAMESPACE = 'yayrev/v1';

    private ReviewRepository $review_repository;
    private ReviewReplyService $reply_service;

    public function __construct(ReviewRepository $review_repository, ReviewReplyService $reply_service) {
        $this->review_repository = $review_repository;
        $this->reply_service     = $reply_service;
    }

    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/admin/reviews', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'create_review'],
            'permission_callback' => [$this, 'check_permission'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/products/search', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'search_products'],
            'permission_callback' => [$this, 'check_permission'],
            'args'                => [
                'q' => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/customers/search', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'search_customers'],
            'permission_callback' => [$this, 'check_permission'],
            'args'                => [
                'q' => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/reviews/check-duplicate', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'check_duplicate'],
            'permission_callback' => [$this, 'check_permission'],
            'args'                => [
                'product_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                'email'      => ['type' => 'string', 'required' => true, 'format' => 'email'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/reviews/(?P<id>\d+)/reply-context', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_reply_context'],
            'permission_callback' => [$this, 'check_permission'],
            'args'                => [
                'id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    public function create_review(WP_REST_Request $request): WP_REST_Response {
        $params = (array) $request->get_json_params();

        $product_id  = absint($params['product_id'] ?? 0);
        $rating      = absint($params['rating'] ?? 0);
        $title       = sanitize_text_field($params['title'] ?? '');
        $content     = wp_kses_post($params['content'] ?? '');
        $anonymous   = !empty($params['anonymous']);
        $media_ids   = array_map('absint', (array) ($params['media_ids'] ?? []));
        $user_id      = absint($params['user_id'] ?? 0);
        $author_name  = sanitize_text_field($params['author_name'] ?? '');
        $author_email = sanitize_email($params['author_email'] ?? '');
        $review_date  = sanitize_text_field($params['review_date'] ?? '');

        // Validate required fields
        if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
            return new WP_REST_Response(['code' => 'invalid_product', 'message' => 'Invalid product.'], 422);
        }

        if ($rating < 1 || $rating > 5) {
            return new WP_REST_Response(['code' => 'invalid_rating', 'message' => 'Rating must be 1–5.'], 422);
        }

        if ($title === '' && $content === '') {
            return new WP_REST_Response(['code' => 'missing_content', 'message' => 'Title or content is required.'], 422);
        }

        // Resolve author from WC user or guest fields
        if ($user_id > 0) {
            $user = get_userdata($user_id);
            if (!$user) {
                return new WP_REST_Response(['code' => 'invalid_user', 'message' => 'User not found.'], 422);
            }
            $author_name  = $user->display_name;
            $author_email = $user->user_email;
        } else {
            $yayrev_settings = get_option('yayrev_settings', []);
            $required_fields = $yayrev_settings['general']['guest_required_fields'] ?? 'name_email';
            $email_required  = in_array($required_fields, ['name_email', 'email_only'], true);
            $name_required   = in_array($required_fields, ['name_email', 'name_only'], true);

            if ($email_required && $author_email === '') {
                return new WP_REST_Response(['code' => 'missing_email', 'message' => 'Author email is required for guest reviews.'], 422);
            }
            if ($name_required && $author_name === '') {
                return new WP_REST_Response(['code' => 'missing_name', 'message' => 'Author name is required for guest reviews.'], 422);
            }
            if ($author_name === '') {
                $author_name = 'Guest';
            }
        }

        // Determine verified purchase
        $is_purchase_verified = $user_id > 0
            && function_exists('wc_customer_bought_product')
            && wc_customer_bought_product($author_email, $user_id, $product_id);

        // Resolve comment date: use admin-supplied local time or fall back to now.
        $comment_data = [
            'comment_post_ID'      => $product_id,
            'comment_author'       => $author_name,
            'comment_author_email' => $author_email,
            'comment_content'      => $content,
            'comment_type'         => 'review',
            'comment_approved'     => 1,
            'user_id'              => $user_id,
            'comment_meta'         => [
                'rating' => $rating,
            ],
        ];

        // Frontend sends a UTC ISO 8601 string (browser-local time converted via Date.toISOString()).
        // Parse as UTC, then derive WP local time for comment_date.
        if ($review_date !== '') {
            try {
                $utc_dt = new \DateTimeImmutable($review_date, new \DateTimeZone('UTC'));
                $comment_data['comment_date_gmt'] = $utc_dt->format('Y-m-d H:i:s');
                $comment_data['comment_date']     = $utc_dt->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // Unparseable date — fall through and let WP use current time.
            }
        }

        $comment_id = wp_insert_comment($comment_data);

        if (!$comment_id || is_wp_error($comment_id)) {
            return new WP_REST_Response(['code' => 'insert_failed', 'message' => 'Failed to create review.'], 500);
        }

        $meta = ReviewMeta::for_review($comment_id);
        if ($title !== '') {
            $meta->set_title($title);
        }
        $meta->set_anonymous($anonymous);
        if (!empty($media_ids)) {
            $meta->set_media_ids($media_ids);
        }
        $meta->set_purchase_verified($is_purchase_verified);
        $meta->set_admin_created(true);

        // Refresh WC product rating cache: WooCommerce recounts on wp_update_comment_count, now that the rating meta is saved.
        wp_update_comment_count_now($product_id);

        // wp_insert_comment() doesn't fire the `comment_post` hook (unlike wp_new_comment()),
        // so RatingSummaryHooks' cache invalidation never runs for admin-created reviews.
        // Bust the same caches here so the dashboard reflects the new review immediately.
        $this->review_repository->invalidate_rating_cache($product_id);
        Cache::invalidate_dashboard();

        return new WP_REST_Response([
            'id'                   => $comment_id,
            'is_purchase_verified' => $is_purchase_verified,
        ], 201);
    }

    public function search_products(WP_REST_Request $request): WP_REST_Response {
        $q = sanitize_text_field($request->get_param('q'));

        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'relevance',
        ];

        if ($q !== '') {
            $args['s'] = $q;
        }

        $query    = new \WP_Query($args);
        $products = [];

        foreach ($query->posts as $post) {
            $products[] = [
                'id'    => $post->ID,
                'name'  => $post->post_title,
                'image' => get_the_post_thumbnail_url($post->ID, 'thumbnail') ?: null,
            ];
        }

        return new WP_REST_Response($products, 200);
    }

    public function search_customers(WP_REST_Request $request): WP_REST_Response {
        $q = sanitize_text_field($request->get_param('q'));

        $args = [
            'number'  => 10,
            'orderby' => 'display_name',
        ];

        if ($q !== '') {
            $args['search']         = '*' . $q . '*';
            $args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        $user_query = new \WP_User_Query($args);
        $users      = [];

        foreach ($user_query->get_results() as $user) {
            $users[] = [
                'id'     => $user->ID,
                'name'   => $user->display_name,
                'email'  => $user->user_email,
                'avatar' => get_avatar_url($user->ID, ['size' => 32]),
            ];
        }

        return new WP_REST_Response($users, 200);
    }

    public function check_duplicate(WP_REST_Request $request): WP_REST_Response {
        $product_id = absint($request->get_param('product_id'));
        $email      = sanitize_email($request->get_param('email'));

        $count = get_comments([
            'post_id'      => $product_id,
            'author_email' => $email,
            'type'         => 'review',
            'count'        => true,
        ]);

        return new WP_REST_Response(['exists' => $count > 0], 200);
    }

    /**
     * Product card, review thread and existing store replies for the Reply to
     * review popup (WooCommerce review screens and the SPA dashboard).
     */
    public function get_reply_context(WP_REST_Request $request): WP_REST_Response {
        $comment = get_comment((int) $request->get_param('id'));
        if (!$comment || 'review' !== $comment->comment_type || (int) $comment->comment_parent !== 0) {
            return new WP_REST_Response([
                'success' => false,
                'code'    => 'not_found',
                'message' => __('Review not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $review      = Review::from_comment($comment);
        $product_id  = (int) $comment->comment_post_ID;
        $product     = wc_get_product($product_id);
        // mysql2date, not get_comment_date(): other plugins filter that into relative dates
        $date_format = get_option('date_format') . ' ' . get_option('time_format');

        $status = 'pending';
        if ('1' === (string) $comment->comment_approved) {
            $status = 'approved';
        } elseif ('spam' === $comment->comment_approved) {
            $status = 'spam';
        } elseif ('trash' === $comment->comment_approved) {
            $status = 'trash';
        }

        $replies = [];
        foreach ($this->reply_service->get_store_replies((int) $comment->comment_ID) as $reply) {
            $replies[] = [
                'id'           => (int) $reply->comment_ID,
                'author'       => wp_specialchars_decode($reply->comment_author, ENT_QUOTES),
                'content'      => wp_kses_post(wpautop($reply->comment_content)),
                'date_display' => mysql2date($date_format, $reply->comment_date),
            ];
        }

        $author = wp_specialchars_decode($comment->comment_author, ENT_QUOTES);

        return new WP_REST_Response([
            'review'     => [
                'id'           => (int) $comment->comment_ID,
                'author'       => $author,
                'initials'     => self::initials($author),
                'rating'       => $review->get_rating(),
                'title'        => $review->get_title(),
                'content'      => wp_kses_post(wpautop($comment->comment_content)),
                'date'         => mysql_to_rfc3339($comment->comment_date_gmt),
                'date_display' => mysql2date($date_format, $comment->comment_date),
                'status'       => $status,
            ],
            'product'    => [
                'id'             => $product_id,
                'name'           => $product ? $product->get_name() : __('Unknown Product', 'yay-customer-reviews-woocommerce'),
                'image'          => $product ? (get_the_post_thumbnail_url($product_id, 'thumbnail') ?: null) : null,
                'permalink'      => $product ? get_permalink($product_id) : null,
                'average_rating' => $product ? round((float) $product->get_average_rating(), 2) : 0,
                'review_count'   => $product ? (int) $product->get_review_count() : 0,
            ],
            'store'      => [
                'name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            ],
            'replies'    => $replies,
            'max_length' => ReviewReplyService::MAX_REPLY_LENGTH,
        ], 200);
    }

    /**
     * First letter of the first and last word, e.g. "Trace ne" → "TN".
     */
    private static function initials(string $name): string {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) {
            return '?';
        }
        $first = mb_substr($words[0], 0, 1);
        $last  = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';
        return mb_strtoupper($first . $last);
    }

    // -------------------------------------------------------------------------

    public function check_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_REVIEWS);
    }
}
