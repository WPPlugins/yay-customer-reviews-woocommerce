<?php
/**
 * Review form custom fields wrapper template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/fields.php
 *
 * @var array $fields Array of field data
 */

defined('ABSPATH') || exit;

do_action('yayrev_before_review_form_fields');

// Title field is rendered via hook
// GDPR field is rendered via hook

do_action('yayrev_after_review_form_fields');
