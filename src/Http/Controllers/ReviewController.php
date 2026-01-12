<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Services\ReviewReplyService;
use YayRev\Services\RatingTypeService;
use YayRev\Repositories\ReviewRepository;

defined('ABSPATH') || exit;

/**
 * ReviewController - REST API for review edit/reply
 */
class ReviewController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'reviews';

    private ReviewReplyService $reply_service;
    private ReviewRepository $review_repository;
    private RatingTypeService $rating_type_service;

    public function __construct(
        ReviewReplyService $reply_service,
        ReviewRepository $review_repository,
        RatingTypeService $rating_type_service
    ) {
        $this->reply_service = $reply_service;
        $this->review_repository = $review_repository;
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // PUT /yayrev/v1/reviews/{id} - Update review (customer edit)
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)', [
            [
                'methods' => 'PUT',
                'callback' => [$this, 'update_review'],
                'permission_callback' => [$this, 'update_review_permission'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'content' => [
                        'type' => 'string',
                        'sanitize_callback' => 'wp_kses_post',
                    ],
                    'rating' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 5,
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_review'],
                'permission_callback' => '__return_true',
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);

        // POST /yayrev/v1/reviews/{id}/reply - Create store reply
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/reply', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'create_reply'],
                'permission_callback' => [$this, 'reply_permission'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'content' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'wp_kses_post',
                    ],
                ],
            ],
        ]);

        // GET /yayrev/v1/reviews/{id}/actions - Get action permissions for review
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/actions', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_actions'],
                'permission_callback' => '__return_true',
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);

        // GET /yayrev/v1/reviews/{id}/can-edit - Check if can edit (AJAX check)
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/can-edit', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'check_can_edit'],
                'permission_callback' => '__return_true',
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Permission check for updating review
     */
    public function update_review_permission(WP_REST_Request $request): bool {
        // Must be logged in
        return is_user_logged_in();
    }

    /**
     * Permission check for replying
     */
    public function reply_permission(): bool {
        return current_user_can('manage_woocommerce');
    }

    /**
     * Get single review
     */
    public function get_review(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');
        $review = $this->review_repository->find($review_id);

        if (!$review) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Review not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $data = $review->to_array();
        $data['actions'] = $this->reply_service->get_review_action_data($review_id);
        $data['replies'] = $this->get_replies_data($review_id);

        return new WP_REST_Response([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    /**
     * Update review (customer edit)
     */
    public function update_review(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');
        $data = [];

        if ($request->has_param('content')) {
            $data['content'] = $request->get_param('content');
        }

        if ($request->has_param('rating')) {
            $data['rating'] = $request->get_param('rating');
        }

        if (empty($data)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('No data to update.', 'yay-customer-reviews-woocommerce'),
            ], 400);
        }

        $result = $this->reply_service->update_review($review_id, $data);

        if (is_wp_error($result)) {
            $status = $result->get_error_code() === 'not_found' ? 404 : 400;
            return new WP_REST_Response([
                'success' => false,
                'message' => $result->get_error_message(),
                'code' => $result->get_error_code(),
            ], $status);
        }

        // Get updated review HTML for DOM replacement
        $comment = get_comment($review_id);
        $html = $this->render_review_html($comment);

        // Get updated rating HTML
        $product_id = (int) $comment->comment_post_ID;
        $rating = (int) get_comment_meta($review_id, 'rating', true);
        $rating_html = $this->render_rating_html($rating, $product_id);

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Review updated successfully.', 'yay-customer-reviews-woocommerce'),
            'data' => [
                'review_id' => $review_id,
                'html' => $html,
            ],
            'rating_html' => $rating_html,
        ], 200);
    }

    /**
     * Create store reply
     */
    public function create_reply(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');
        $content = $request->get_param('content');

        $result = $this->reply_service->create_reply($review_id, $content);

        if (is_wp_error($result)) {
            $status = $result->get_error_code() === 'not_found' ? 404 : 400;
            return new WP_REST_Response([
                'success' => false,
                'message' => $result->get_error_message(),
                'code' => $result->get_error_code(),
            ], $status);
        }

        // Get reply HTML for DOM insertion
        $reply = get_comment($result);
        $html = $this->render_reply_html($reply);

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Reply posted successfully.', 'yay-customer-reviews-woocommerce'),
            'data' => [
                'reply_id' => $result,
                'review_id' => $review_id,
                'html' => $html,
            ],
        ], 200);
    }

    /**
     * Get action permissions for a review
     */
    public function get_actions(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');

        $comment = get_comment($review_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Review not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $data = $this->reply_service->get_review_action_data($review_id);

        return new WP_REST_Response([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    /**
     * Check if user can edit a review
     */
    public function check_can_edit(WP_REST_Request $request): WP_REST_Response {
        $review_id = $request->get_param('id');

        $can_edit = $this->reply_service->can_edit_review($review_id);

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'can_edit' => $can_edit === true,
                'reason' => is_wp_error($can_edit) ? $can_edit->get_error_message() : null,
                'code' => is_wp_error($can_edit) ? $can_edit->get_error_code() : null,
            ],
        ], 200);
    }

    /**
     * Get replies data for a review
     */
    private function get_replies_data(int $review_id): array {
        $replies = $this->reply_service->get_store_replies($review_id);
        $data = [];

        foreach ($replies as $reply) {
            $data[] = [
                'id' => $reply->comment_ID,
                'author' => $reply->comment_author,
                'content' => $reply->comment_content,
                'date' => $reply->comment_date,
            ];
        }

        return $data;
    }

    /**
     * Render review HTML for DOM replacement
     */
    private function render_review_html(\WP_Comment $review): string {
        // WooCommerce templates expect global $comment variable
        global $comment, $product;
        $original_comment = $comment;
        $comment = $review;

        if ( ! $product ) {
            $comment_product = wc_get_product($comment->comment_post_ID);
            if ( $comment_product && ( $comment_product instanceof \WC_Product ) ) {
                $product = $comment_product;
            }
        }

        ob_start();

        // Use WooCommerce's review template structure
        $args = [
            'comment' => $review,
            'review_id' => $review->comment_ID,
        ];

        // Load template
        if (file_exists(YAYREV_PLUGIN_DIR . 'templates/single-review.php')) {
            extract($args);
            include YAYREV_PLUGIN_DIR . 'templates/single-review.php';
        } else {
            wc_get_template('single-product/review.php', $args);
        }

        $html = ob_get_clean();

        // Restore original global
        $comment = $original_comment;

        return $html;
    }

    /**
     * Render reply HTML for DOM insertion
     */
    private function render_reply_html(\WP_Comment $reply): string {
        ob_start();

        $args = [
            'reply' => $reply,
            'reply_id' => $reply->comment_ID,
        ];

        if (file_exists(YAYREV_PLUGIN_DIR . 'templates/review-display/store-reply.php')) {
            extract($args);
            include YAYREV_PLUGIN_DIR . 'templates/review-display/store-reply.php';
        } else {
            // Fallback inline template
            ?>
            <li class="review yayrev-store-reply" id="comment-<?php echo esc_attr($reply->comment_ID); ?>">
                <div class="yayrev-reply-badge"><?php esc_html_e('Store Response', 'yay-customer-reviews-woocommerce'); ?></div>
                <div class="comment_container">
                    <div class="comment-text">
                        <p class="meta">
                            <strong class="woocommerce-review__author"><?php echo esc_html($reply->comment_author); ?></strong>
                            <span class="woocommerce-review__dash">&ndash;</span>
                            <time class="woocommerce-review__published-date" datetime="<?php echo esc_attr(get_comment_date('c', $reply)); ?>">
                                <?php echo esc_html(get_comment_date(wc_date_format(), $reply)); ?>
                            </time>
                        </p>
                        <div class="description">
                            <?php echo wp_kses_post($reply->comment_content); ?>
                        </div>
                    </div>
                </div>
            </li>
            <?php
        }

        return ob_get_clean();
    }

    /**
     * Render rating HTML using custom rating type
     */
    private function render_rating_html(int $rating, int $product_id): string {
        if ($rating <= 0) {
            return '';
        }

        $type = $this->rating_type_service->get_for_product($product_id);
        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Convert WC rating to display level
        $display_level = $this->rating_type_service->wc_rating_to_level($rating, $levels);

        // Get icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        $label = $display_labels[$display_level] ?? '';
        $show_label = $type['show_label'] ?? false;

        $html = '<span class="yayrev-rating yayrev-rating--' . esc_attr($type['id']) . ' yayrev-rating--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the selected icon
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s" data-value="%s">%s</span>',
                esc_attr($label),
                esc_attr($display_level),
                esc_html($selected_icon)
            );
        } else {
            // Progressive mode: show all icons with filled/empty states
            for ($level = 1; $level <= $levels; $level++) {
                $is_filled = $level <= $display_level;
                $current_icon = $display_icons[$level] ?? '⭐';
                $current_label = $display_labels[$level] ?? '';

                $html .= sprintf(
                    '<span class="yayrev-rating-icon %s" title="%s" data-value="%s">%s</span>',
                    $is_filled ? 'yayrev-rating-icon--filled' : 'yayrev-rating-icon--empty',
                    esc_attr($current_label),
                    esc_attr($level),
                    esc_html($current_icon)
                );
            }
        }

        if ($show_label && $label) {
            $html .= '<span class="yayrev-rating-label">' . esc_html($label) . '</span>';
        }

        $html .= '</span>';

        return $html;
    }
}
