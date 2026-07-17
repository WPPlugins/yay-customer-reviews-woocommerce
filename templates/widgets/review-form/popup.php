<?php
/**
 * Review Form Widget - Popup Mode
 *
 * Note: The modal HTML is rendered inline but will be moved to body via JavaScript
 * for better stacking context. This follows the "append to body" strategy decided
 * during plan validation.
 *
 * @var WC_Product                         $product          Product object
 * @var array                              $atts             Shortcode attributes
 * @var array                              $config           JS config for the form
 * @var bool                               $show_title       Show title field (from admin settings)
 * @var bool                               $show_media       Show media upload (from admin settings)
 * @var bool                               $is_guest         Is the current user a guest
 * @var bool                               $guest_allowed    Are guest reviews allowed
 * @var string                             $instance_id      Unique instance ID
 * @var \YayRev\Services\ReviewService     $review_service   Review service instance
 * @var \YayRev\Services\ReviewDisplayService $display_service Display service instance
 * @var \YayRev\Services\MediaService         $media_service   Media service instance
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$button_text = !empty($atts['button_text']) ? $atts['button_text'] : __('Start write your review', 'yay-customer-reviews-woocommerce');
$button_classes = 'button yayrev-popup-trigger yayrev-form-prompt__button';
$prompt_title = $product->get_review_count() > 0
    ? __('Add your review', 'yay-customer-reviews-woocommerce')
    /* translators: %s: product name */
    : sprintf(__('Be the first to review "%s"', 'yay-customer-reviews-woocommerce'), $product->get_name());
if (!empty($atts['button_class'])) {
    $button_classes .= ' ' . sanitize_html_class($atts['button_class']);
}
$modal_id = $instance_id . '-modal';
?>

<div id="<?php echo esc_attr($instance_id); ?>"
     class="yayrev-widget yayrev-review-form-widget yayrev-review-form--popup"
     data-config="<?php echo esc_attr(wp_json_encode($config)); ?>"
     data-modal-id="<?php echo esc_attr($modal_id); ?>">

    <div class="yayrev-form-prompt">
        <h3 class="yayrev-form-prompt__title"><?php echo esc_html($prompt_title); ?></h3>
        <p class="yayrev-form-prompt__desc"><?php esc_html_e('Write a review to share your experience with other customers.', 'yay-customer-reviews-woocommerce'); ?></p>
        <?php
        yayrev_get_template('widgets/review-form/button.php', [
            'button_text'    => $button_text,
            'button_classes' => $button_classes,
            'modal_id'       => $modal_id,
        ]);
        ?>
    </div>

    <?php // Modal - will be moved to body by JavaScript for better stacking context ?>
    <template class="yayrev-popup-template">
        <div id="<?php echo esc_attr($modal_id); ?>"
             class="yayrev-popup-overlay"
             aria-hidden="true"
             role="dialog"
             aria-modal="true"
             aria-labelledby="<?php echo esc_attr($modal_id); ?>-title"
             data-widget-id="<?php echo esc_attr($instance_id); ?>">

            <div class="yayrev-popup">
                <button type="button"
                        class="yayrev-popup-close"
                        aria-label="<?php esc_attr_e('Close', 'yay-customer-reviews-woocommerce'); ?>">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>

                <div class="yayrev-popup__header">
                    <h3 id="<?php echo esc_attr($modal_id); ?>-title" class="yayrev-popup__title">
                        <?php esc_html_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>
                    </h3>
                    <div class="yayrev-popup__product">
                        <?php echo wp_kses_post($product->get_image('woocommerce_gallery_thumbnail')); ?>
                        <span class="yayrev-popup__product-name"><?php echo esc_html($product->get_name()); ?></span>
                    </div>
                </div>

                <div class="yayrev-popup__body">
                    <?php
                    yayrev_get_template('widgets/review-form/form.php', [
                        'product'         => $product,
                        'config'          => $config,
                        'show_title'      => $show_title,
                        'show_media'      => $show_media,
                        'is_guest'             => $is_guest,
                        'guest_allowed'        => $guest_allowed,
                        'guest_name_required'  => $guest_name_required ?? true,
                        'guest_email_required' => $guest_email_required ?? true,
                        'review_service'       => $review_service,
                        'display_service' => $display_service,
                        'media_service'   => $media_service,
                        'purchase_options'  => $purchase_options ?? [],
                        'purchase_required' => $purchase_required ?? false,
                        'selected_order_item_id' => absint($selected_order_item_id ?? 0),
                    ]);
                    ?>
                </div>

                <div class="yayrev-review-form__loading" style="display: none;">
                    <div class="yayrev-review-form__spinner"></div>
                    <span><?php esc_html_e('Submitting...', 'yay-customer-reviews-woocommerce'); ?></span>
                </div>

                <div class="yayrev-review-form__success" style="display: none;">
                    <?php
                    yayrev_get_template('widgets/review-form/messages.php', [
                        'type'    => 'success',
                        'message' => '',
                        'product' => $product,
                        'atts'    => $atts,
                    ]);
                    ?>
                </div>
            </div>
        </div>
    </template>
</div>
