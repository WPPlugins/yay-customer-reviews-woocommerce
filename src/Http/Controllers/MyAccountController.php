<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use YayRev\Services\MyAccountService;

defined('ABSPATH') || exit;

/**
 * MyAccountController - REST API for My Account reviews
 */
class MyAccountController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'my-account/reviews';

    private MyAccountService $service;

    public function __construct(MyAccountService $service) {
        $this->service = $service;
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // GET /yayrev/v1/my-account/reviews - Get paginated reviews
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_reviews'],
                'permission_callback' => [$this, 'check_permission'],
                'args' => [
                    'page' => [
                        'type' => 'integer',
                        'default' => 1,
                        'minimum' => 1,
                        'sanitize_callback' => 'absint',
                    ],
                    'per_page' => [
                        'type' => 'integer',
                        'default' => 10,
                        'minimum' => 1,
                        'maximum' => 50,
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Permission check - must be logged in
     */
    public function check_permission(): bool {
        return is_user_logged_in();
    }

    /**
     * Get paginated reviews for current user
     */
    public function get_reviews(WP_REST_Request $request): WP_REST_Response {
        $page = $request->get_param('page');
        $per_page = $request->get_param('per_page');

        $data = $this->service->get_customer_reviews($page, $per_page);

        // Add formatted amount for rewards
        foreach ($data['reviews'] as &$review) {
            if (!empty($review['reward']) && $review['reward']['type'] !== 'percent') {
                $review['reward']['amount_formatted'] = strip_tags(wc_price($review['reward']['amount']));
            }
            if (!empty($review['reward']['expires_at'])) {
                $review['reward']['expires_formatted'] = date_i18n(
                    get_option('date_format'),
                    strtotime($review['reward']['expires_at'])
                );
            }
        }

        return new WP_REST_Response([
            'reviews' => $data['reviews'],
            'total' => $data['total'],
            'has_more' => $data['has_more'],
            'page' => $page,
        ], 200);
    }
}
