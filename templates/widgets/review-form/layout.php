<?php
/**
 * Review Form Widget - Main Layout (Inline Mode)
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
?>

<div id="<?php echo esc_attr($instance_id); ?>"
     class="yayrev-widget yayrev-review-form-widget yayrev-review-form--inline"
     data-config="<?php echo esc_attr(wp_json_encode($config)); ?>">

    <div class="yayrev-review-form__header">
        <h3 class="yayrev-review-form__title">
            <?php esc_html_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>
        </h3>
        <div class="yayrev-review-form__product">
            <?php echo wp_kses_post($product->get_image('woocommerce_gallery_thumbnail')); ?>
            <span class="yayrev-review-form__product-name"><?php echo esc_html($product->get_name()); ?></span>
        </div>
    </div>

    <?php
    yayrev_get_template('widgets/review-form/other-reviews-notice.php', [
        'product' => $product,
        'atts'    => $atts,
    ]);
    ?>

    <div class="yayrev-review-form__body">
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
            'purchase_options'  => $purchase_options,
            'purchase_required' => $purchase_required,
            'selected_order_item_id' => absint($selected_order_item_id ?? 0),
        ]);
        ?>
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
