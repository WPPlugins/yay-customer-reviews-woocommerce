<?php
namespace YayRev\Http\Controllers;

use YayRev\Contracts\SettingsInterface;
use WP_Error;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

/**
 * QnaVoteController - REST API for Q&A helpful voting on questions and answers (Premium)
 */
class QnaVoteController {

    private QnaVoteService $vote_service;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(QnaVoteService $vote_service) {
        $this->vote_service = $vote_service;
    }

    /**
     * Votes are accepted only while Q&A and Q&A voting are switched on; the
     * buttons are hidden by the display hooks, this keeps the endpoint in step.
     *
     * @return true|\WP_Error
     */
    public function vote_permission() {
        $settings = yayrev_container()->get(SettingsInterface::class);
        if (!(bool) $settings->get('qna.enable_qna', true) || !(bool) $settings->get('qna.enable_qna_vote', false)) {
            return new WP_Error('yayrev_voting_disabled', __('Voting is disabled.', 'yay-customer-reviews-woocommerce'), ['status' => 403]);
        }
        return true;
    }

    /** "no" is only a valid vote while the downvote button is shown. */
    public function validate_vote_type($value): bool {
        return $value === 'yes'
            || ($value === 'no' && (bool) yayrev_container()->get(SettingsInterface::class)->get('qna.qna_vote_downvote', false));
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        $id_arg = [
            'id' => [
                'type'              => 'integer',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];

        $vote_args = $id_arg + [
            'type' => [
                'type'              => 'string',
                'required'          => true,
                'enum'              => ['yes', 'no'],
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => [$this, 'validate_vote_type'],
            ],
        ];

        foreach (['question' => 'questions', 'answer' => 'answers'] as $entity_type => $path) {
            register_rest_route(self::NAMESPACE, "/qna/{$path}/(?P<id>\\d+)/vote", [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => fn (WP_REST_Request $request) => $this->handle_cast($request, $entity_type),
                'permission_callback' => [$this, 'vote_permission'],
                'args'                => $vote_args,
            ]);

            register_rest_route(self::NAMESPACE, "/qna/{$path}/(?P<id>\\d+)/vote", [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => fn (WP_REST_Request $request) => $this->handle_remove($request, $entity_type),
                'permission_callback' => [$this, 'vote_permission'],
                'args'                => $id_arg,
            ]);
        }
    }

    /**
     * Cast or toggle a vote on a question or answer.
     */
    private function handle_cast(WP_REST_Request $request, string $entity_type): WP_REST_Response {
        $entity_id = (int) $request->get_param('id');
        $type = $request->get_param('type');
        $user_id = get_current_user_id();

        $result = $this->vote_service->cast_vote($entity_type, $entity_id, $type, $user_id);

        if (!$result['success']) {
            $status = $this->get_error_status($result['error'] ?? 'unknown');
            return new WP_REST_Response($result, $status);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Remove the current caller's vote on a question or answer.
     */
    private function handle_remove(WP_REST_Request $request, string $entity_type): WP_REST_Response {
        $entity_id = (int) $request->get_param('id');
        $user_id = get_current_user_id();

        $result = $this->vote_service->remove_vote($entity_type, $entity_id, $user_id);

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
            'rate_limited'         => 429,
            'invalid_entity'       => 404,
            'entity_not_available' => 403,
            'self_vote'            => 403,
            'no_vote'              => 404,
            'db_error'             => 500,
        ];

        return $map[$error] ?? 400;
    }
}
