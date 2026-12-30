<?php
namespace YayRev\Http\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YayRev\Hooks\MediaUploadHooks;
use YayRev\Services\RatingLinkService;
use YayRev\Support\RateLimiter;
use YayRev\Support\RestGuards;
use YayRev\Support\ReviewValidationException;

defined('ABSPATH') || exit;

/**
 * Public REST routes behind the one-click rating links in review request emails.
 *
 * @since 1.5.0
 */
class RatingLinkController {

    private const NAMESPACE = 'yayrev/v1';

    private const RATE_LIMIT_MAX    = 20;
    private const RATE_LIMIT_WINDOW = 900;

    private RatingLinkService $links;

    /**
     * @param RatingLinkService $links Signed rating links.
     */
    public function __construct(RatingLinkService $links) {
        $this->links = $links;
    }

    /**
     * Register the rating-link routes.
     *
     * @since 1.5.0
     */
    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/rating-links/save', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'save'],
            'permission_callback' => [$this, 'can_use_link'],
            'args'                => $this->link_args(true),
        ]);

        register_rest_route(self::NAMESPACE, '/rating-links/update', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'update'],
            'permission_callback' => [$this, 'can_write_with_link'],
            'args'                => $this->link_args(false),
        ]);
    }

    /**
     * permission_callback: a REST nonce and a valid, unexpired link for a product the customer bought.
     *
     * @param WP_REST_Request $request Request.
     * @return bool|\WP_Error
     * @since 1.5.0
     */
    public function can_use_link(WP_REST_Request $request) {
        return $this->check_link($request, true);
    }

    /**
     * permission_callback for the update route: as can_use_link(), but the link may carry no star.
     *
     * @param WP_REST_Request $request Request.
     * @return bool|\WP_Error
     * @since 1.5.0
     */
    public function can_write_with_link(WP_REST_Request $request) {
        return $this->check_link($request, false);
    }

    /**
     * @return bool|\WP_Error
     */
    private function check_link(WP_REST_Request $request, bool $needs_star) {
        if (!RestGuards::verify_nonce()) {
            return false;
        }

        if ($this->links->verify($request->get_params(), $needs_star) === null) {
            return new \WP_Error('invalid_link', __('This rating link has expired. You can still write a review below.', 'yay-customer-reviews-woocommerce'), ['status' => 403]);
        }

        return true;
    }

    /**
     * Save the link's rating as the customer's review of the product.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     * @since 1.5.0
     */
    public function save(WP_REST_Request $request): WP_REST_Response {
        if (RateLimiter::check('rating_link_save', RateLimiter::get_identifier(), self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW)) {
            return RestGuards::error_response('rate_limited', __('Too many submissions. Please try again later.', 'yay-customer-reviews-woocommerce'), 429);
        }

        nocache_headers();

        $link = $this->links->verify($request->get_params());
        if ($link === null) {
            return RestGuards::error_response('invalid_link', __('This rating link has expired. You can still write a review below.', 'yay-customer-reviews-woocommerce'), 403);
        }

        try {
            $result = $this->links->save_rating($link);
        } catch (ReviewValidationException $e) {
            return RestGuards::validation_error_response($e->get_errors());
        }

        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            return RestGuards::error_response(
                $result->get_error_code() ?: 'save_failed',
                __("We couldn't save your rating. Choose your stars and press Submit review.", 'yay-customer-reviews-woocommerce'),
                (int) ($data['status'] ?? 400)
            );
        }

        $response = new WP_REST_Response([
            'success' => true,
            'data'    => $result + ['rating' => (int) $link['rating']],
        ], $result['created'] ? 201 : 200);
        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');

        return $response;
    }

    /**
     * Add the shopper's title, text, photos and rating to the review the link saved.
     *
     * @param WP_REST_Request $request Multipart request: the link args plus comment, yayrev_title, yayrev_gdpr_consent, rating, yayrev_media[].
     * @return WP_REST_Response
     * @since 1.5.0
     */
    public function update(WP_REST_Request $request): WP_REST_Response {
        if (RateLimiter::check('rating_link_update', RateLimiter::get_identifier(), self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW)) {
            return RestGuards::error_response('rate_limited', __('Too many submissions. Please try again later.', 'yay-customer-reviews-woocommerce'), 429);
        }

        nocache_headers();

        $link = $this->links->verify($request->get_params(), false);
        if ($link === null) {
            return RestGuards::error_response('invalid_link', __('This rating link has expired. You can still write a review below.', 'yay-customer-reviews-woocommerce'), 403);
        }

        $file_params = $request->get_file_params();
        $files       = !empty($file_params['yayrev_media']['name']) ? MediaUploadHooks::reorganize_files($file_params['yayrev_media']) : [];

        try {
            $result = $this->links->update_review($link, $request->get_params(), $files);
        } catch (ReviewValidationException $e) {
            return RestGuards::validation_error_response($e->get_errors());
        }
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            return isset($data['status'])
                ? RestGuards::error_response($result->get_error_code(), $result->get_error_message(), (int) $data['status'])
                : RestGuards::validation_error_response($result);
        }

        $response = new WP_REST_Response([
            'success' => true,
            'message' => $result['status'] === 'approved'
                ? __('Thank you for your review!', 'yay-customer-reviews-woocommerce')
                : __('Thank you! Your review is pending approval.', 'yay-customer-reviews-woocommerce'),
            'data'    => $result,
        ], 200);
        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');

        return $response;
    }

    /**
     * The signed link's arguments, shared by both routes.
     */
    private function link_args(bool $needs_star): array {
        $int = ['required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint'];

        return [
            RatingLinkService::ARG_PRODUCT => $int,
            RatingLinkService::ARG_STAR    => ['required' => $needs_star, 'minimum' => 1, 'maximum' => 5] + $int,
            RatingLinkService::ARG_ORDER   => $int,
            RatingLinkService::ARG_EXPIRES => $int,
            RatingLinkService::ARG_TOKEN   => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key'],
        ];
    }
}
