<?php
/**
 * Review Form Widget - Sidebar Mode
 *
 * A fixed pull-tab on the right edge of the page that slides in a panel.
 * The panel HTML is rendered inline but moved to body via JavaScript.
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
 * @var array                                 $purchase_options  Purchase variation options
 * @var bool                                  $purchase_required Whether purchase selection is required
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$button_text = !empty($atts['button_text']) ? $atts['button_text'] : __('Start write your review', 'yay-customer-reviews-woocommerce');
$sidebar_id  = $instance_id . '-sidebar';
$prompt_title = $product->get_review_count() > 0
    ? __('Add your review', 'yay-customer-reviews-woocommerce')
    /* translators: %s: product name */
    : sprintf(__('Be the first to review "%s"', 'yay-customer-reviews-woocommerce'), $product->get_name());
?>

<div id="<?php echo esc_attr($instance_id); ?>"
     class="yayrev-widget yayrev-review-form-widget yayrev-review-form--sidebar"
     data-config="<?php echo esc_attr(wp_json_encode($config)); ?>"
     data-sidebar-id="<?php echo esc_attr($sidebar_id); ?>">

    <div class="yayrev-form-prompt">
        <h3 class="yayrev-form-prompt__title"><?php echo esc_html($prompt_title); ?></h3>
        <p class="yayrev-form-prompt__desc"><?php esc_html_e('Write a review to share your experience with other customers.', 'yay-customer-reviews-woocommerce'); ?></p>
        <button type="button"
                class="button yayrev-sidebar-trigger yayrev-form-prompt__button"
                aria-haspopup="dialog"
                aria-expanded="false"
                aria-controls="<?php echo esc_attr($sidebar_id); ?>">
            <span><?php echo esc_html($button_text); ?></span>
        </button>
    </div>

    <?php // Sidebar panel - moved to body by JS for correct stacking context ?>
    <template class="yayrev-sidebar-template">
        <div id="<?php echo esc_attr($sidebar_id); ?>"
             class="yayrev-sidebar-overlay"
             aria-hidden="true"
             role="dialog"
             aria-modal="true"
             aria-labelledby="<?php echo esc_attr($sidebar_id); ?>-title"
             data-widget-id="<?php echo esc_attr($instance_id); ?>">

            <div class="yayrev-sidebar">
                <div class="yayrev-sidebar__header">
                    <div class="yayrev-sidebar__title-wrap">
                        <h3 id="<?php echo esc_attr($sidebar_id); ?>-title" class="yayrev-sidebar__title">
                            <?php esc_html_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>
                        </h3>
                        <div class="yayrev-sidebar__product">
                            <?php echo wp_kses_post($product->get_image('woocommerce_gallery_thumbnail')); ?>
                            <span class="yayrev-sidebar__product-name"><?php echo esc_html($product->get_name()); ?></span>
                        </div>
                    </div>
                    <button type="button"
                            class="yayrev-sidebar-close"
                            aria-label="<?php esc_attr_e('Close', 'yay-customer-reviews-woocommerce'); ?>">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="yayrev-sidebar__body">
                    <?php
                    yayrev_get_template('widgets/review-form/form.php', [
                        'product'                 => $product,
                        'config'                  => $config,
                        'show_title'              => $show_title,
                        'show_media'              => $show_media,
                        'is_guest'                => $is_guest,
                        'guest_allowed'           => $guest_allowed,
                        'guest_name_required'     => $guest_name_required ?? true,
                        'guest_email_required'    => $guest_email_required ?? true,
                        'review_service'          => $review_service,
                        'display_service'         => $display_service,
                        'media_service'           => $media_service,
                        'purchase_options'        => $purchase_options ?? [],
                        'purchase_required'       => $purchase_required ?? false,
                        'selected_order_item_id'  => absint($selected_order_item_id ?? 0),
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
