<?php
namespace YayRev\Support;

use WP_Error;
use WP_REST_Response;

defined('ABSPATH') || exit;

/**
 * Shared REST plumbing for the public review-submission routes (the /reviews/new
 * page and the Pro review-form widget), which accept guest traffic and therefore
 * verify the wp_rest nonce themselves instead of relying on cookie auth alone.
 */
class RestGuards {
    /**
     * permission_callback: X-WP-Nonce header, falling back to a _wpnonce param.
     */
    public static function verify_nonce(): bool {
        $nonce = isset($_SERVER['HTTP_X_WP_NONCE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WP_NONCE'])) : '';

        if (!$nonce) {
            $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
        }

        return (bool) wp_verify_nonce($nonce, 'wp_rest');
    }

    /**
     * Flat error response with no field-level detail, the shape the storefront review scripts read.
     *
     * @param string $code        Machine-readable error code.
     * @param string $message     Message shown to the shopper.
     * @param int    $http_status HTTP status.
     * @return WP_REST_Response
     * @since 1.5.0
     */
    public static function error_response(string $code, string $message, int $http_status): WP_REST_Response {
        return new WP_REST_Response([
            'success' => false,
            'code'    => $code,
            'message' => $message,
            'errors'  => [],
        ], $http_status);
    }

    /**
     * 400 response with one message per WP_Error code, so the client can map
     * errors onto form fields (see review-form.js applyServerErrors()).
     */
    public static function validation_error_response(WP_Error $errors): WP_REST_Response {
        $messages = [];
        foreach ($errors->get_error_codes() as $code) {
            $messages[$code] = $errors->get_error_message($code);
        }

        return new WP_REST_Response([
            'success' => false,
            'code'    => 'validation_error',
            'message' => $errors->get_error_message(),
            'errors'  => $messages,
        ], 400);
    }
}
