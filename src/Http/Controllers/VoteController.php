<?php
namespace YayRev\Http\Controllers;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

/**
 * VoteController - REST API for review helpful voting (Premium)
 */
class VoteController {

    private VoteService $vote_service;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(VoteService $vote_service) {
        $this->vote_service = $vote_service;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Cast or toggle a vote
        register_rest_route(self::NAMESPACE, '/reviews/(?P<id>\d+)/vote', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'cast_vote'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
                'type' => [
                    'type'              => 'string',
                    'required'          => true,
                    'enum'              => ['yes', 'no'],
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function ($value) {
                        return in_array($value, ['yes', 'no'], true);
                    },
                ],
            ],
        ]);

        // Get vote counts + user's current vote
        register_rest_route(self::NAMESPACE, '/reviews/(?P<id>\d+)/votes', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_votes'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        // Remove current user's vote
        register_rest_route(self::NAMESPACE, '/reviews/(?P<id>\d+)/vote', [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'delete_vote'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);
    }

    /**
     * Cast or toggle a vote
     */
    public function cast_vote(WP_REST_Request $request): WP_REST_Response {
        $review_id = (int) $request->get_param('id');
        $type = $request->get_param('type');
        $user_id = get_current_user_id();

        $result = $this->vote_service->cast_vote($review_id, $type, $user_id);

        if (!$result['success']) {
            $status = $this->get_error_status($result['error'] ?? 'unknown');
            return new WP_REST_Response($result, $status);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Get vote counts and user's current vote
     */
    public function get_votes(WP_REST_Request $request): WP_REST_Response {
        $review_id = (int) $request->get_param('id');
        $user_id = get_current_user_id();

        $summary = $this->vote_service->get_summary($review_id, $user_id);

        return new WP_REST_Response($summary, 200);
    }

    /**
     * Remove current user's vote
     */
    public function delete_vote(WP_REST_Request $request): WP_REST_Response {
        $review_id = (int) $request->get_param('id');
        $user_id = get_current_user_id();

        $result = $this->vote_service->remove_vote($review_id, $user_id);

        if (!$result['success']) {
            $status = $this->get_error_status($result['error'] ?? 'unknown');
            return new WP_REST_Response($result, $status);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Map error codes to HTTP status codes
     */
    private function get_error_status(string $error): int {
        $map = [
            'rate_limited'        => 429,
            'invalid_review'      => 404,
            'review_not_approved' => 403,
            'self_vote'           => 403,
            'login_required'      => 401,
            'purchase_required'   => 403,
            'no_vote'             => 404,
            'db_error'            => 500,
        ];

        return $map[$error] ?? 400;
    }
}
