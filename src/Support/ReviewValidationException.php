<?php
namespace YayRev\Support;

use WP_Error;

defined('ABSPATH') || exit;

/**
 * Thrown by ReviewFormHooks::die_with_validation_error(s)() instead of the classic
 * wc_add_notice()+redirect+exit, when yayrev_review_ajax_submit_context() is true -
 * i.e. the submission came from NewReviewPageHooks::submit_review() and needs a
 * structured JSON error response instead of a page redirect. See that flag's
 * docblock (includes/functions.php) for why it's scoped this narrowly.
 */
class ReviewValidationException extends \Exception {
    private WP_Error $errors;

    public function __construct(WP_Error $errors) {
        parent::__construct($errors->get_error_message());
        $this->errors = $errors;
    }

    public function get_errors(): WP_Error {
        return $this->errors;
    }
}
