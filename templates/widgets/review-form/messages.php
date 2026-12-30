<?php
/**
 * Review Form Widget - Status Messages
 *
 * @var string     $type       Message type: success, login_required, purchase_required,
 *                             already_reviewed, error
 * @var string     $message    Custom message (optional)
 * @var WC_Product $product    Product object
 * @var array      $atts       Shortcode attributes (optional)
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

// SVG icons for each message type
$icons = [
    'login_required' => '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
        <polyline points="10 17 15 12 10 7"></polyline>
        <line x1="15" y1="12" x2="3" y2="12"></line>
    </svg>',
    'purchase_required' => '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="9" cy="21" r="1"></circle>
        <circle cx="20" cy="21" r="1"></circle>
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
    </svg>',
    'already_reviewed' => '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path>
    </svg>',
    'error' => '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"></circle>
        <line x1="12" y1="8" x2="12" y2="12"></line>
        <line x1="12" y1="16" x2="12.01" y2="16"></line>
    </svg>',
];
// Product-level gate
$icons['reviews_disabled'] = $icons['already_reviewed'];

// Default messages for each type
$default_messages = [
    'success'              => __('Thank you for your review!', 'yay-customer-reviews-woocommerce'),
    'success_subtext'      => __('Your feedback helps other customers make informed decisions.', 'yay-customer-reviews-woocommerce'),
    'login_required'       => __('Please log in to write a review.', 'yay-customer-reviews-woocommerce'),
    'purchase_required'    => __('Only verified buyers can review this product.', 'yay-customer-reviews-woocommerce'),
    'already_reviewed'     => __('You have already reviewed this product.', 'yay-customer-reviews-woocommerce'),
    'reviews_disabled'     => __('Reviews are closed for this product.', 'yay-customer-reviews-woocommerce'),
    'error'                => __('Something went wrong. Please try again.', 'yay-customer-reviews-woocommerce'),
];

$icon = $icons[$type] ?? $icons['error'];
$display_message = !empty($message) ? $message : ($default_messages[$type] ?? $default_messages['error']);

// Success uses the shared success card (partials/success-state.php)
if ($type === 'success') {
    yayrev_success_state([
        'title' => $display_message,
        'text'  => !empty($atts['success_subtext']) ? $atts['success_subtext'] : $default_messages['success_subtext'],
    ]);
    return;
}

$class_modifier = esc_attr(str_replace('_', '-', $type));
?>

<div class="yayrev-message yayrev-message--<?php echo $class_modifier; ?>">
    <div class="yayrev-message__icon">
        <?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <div class="yayrev-message__content">
        <p class="yayrev-message__text"><?php echo esc_html($display_message); ?></p>

        <?php if ($type === 'login_required') : ?>
            <a href="<?php echo esc_url(yayrev_container()->get(\YayRev\Services\ReviewAccessService::class)->get_login_url()); ?>" class="button yayrev-message__action">
                <?php esc_html_e('Log In', 'yay-customer-reviews-woocommerce'); ?>
            </a>

        <?php elseif ($type === 'purchase_required') : ?>
            <a href="<?php echo esc_url($product->get_permalink()); ?>" class="button yayrev-message__action">
                <?php esc_html_e('Buy Now', 'yay-customer-reviews-woocommerce'); ?>
            </a>

        <?php endif; ?>
    </div>
</div>
