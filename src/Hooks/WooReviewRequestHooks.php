<?php
namespace YayRev\Hooks;

defined('ABSPATH') || exit;

/**
 * WooReviewRequestHooks - turns off WooCommerce's own "Review request" email
 * (WC 10.8+, behind the `customer_review_request` feature) while YayReviews is
 * active, so customers never get two review requests for one order.
 *
 * WC_Email::is_enabled() is checked both when WooCommerce schedules the email
 * and when it sends it, so jobs queued before activation send nothing either.
 */
class WooReviewRequestHooks {
    private const EMAIL_ID = 'customer_review_request';

    public function register(): void {
        add_filter('woocommerce_email_enabled_' . self::EMAIL_ID, [$this, 'disable_woo_review_request_email']);
        add_filter('woocommerce_settings_api_form_fields_' . self::EMAIL_ID, [$this, 'annotate_settings_fields']);
    }

    public function disable_woo_review_request_email(): bool {
        return false;
    }

    public function annotate_settings_fields(array $fields): array {
        if (!isset($fields['enabled']) || !is_array($fields['enabled'])) {
            return $fields;
        }

        $note = __('YayReviews sends review requests on this store, so this email is turned off while YayReviews is active.', 'yay-customer-reviews-woocommerce');

        $fields['enabled']['description'] = trim(($fields['enabled']['description'] ?? '') . ' ' . $note);

        return $fields;
    }
}
