<?php
/**
 * A review's edit form (rating and text), saved through the reviews REST route by review-actions.js.
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/edit-review.php
 *
 * @var WP_Comment $comment            The review
 * @var bool       $open               Show it at once instead of behind the Edit button
 * @var int        $current_level      Current rating, as a level of the rating type
 * @var int        $levels             Levels of the rating type
 * @var array      $rating_type_config Rating input settings
 */

defined('ABSPATH') || exit;
?>
<div class="yayrev-form yayrev-edit-form"
     <?php echo $open ? '' : 'style="display:none;"'; ?>
     data-current-level="<?php echo esc_attr($current_level); ?>"
     data-rating-levels="<?php echo esc_attr($levels); ?>">
    <div class="yayrev-form-header">
        <h4><?php esc_html_e('Edit Your Review', 'yay-customer-reviews-woocommerce'); ?></h4>
    </div>
    <div class="yayrev-form-body">
        <div class="yayrev-form-field yayrev-rating-field">
            <label><?php esc_html_e('Rating', 'yay-customer-reviews-woocommerce'); ?></label>
            <?php yayrev_get_template('components/rating-input.php', [
                'rating_type' => $rating_type_config,
                'name'        => 'rating',
                'required'    => false,
                'instance_id' => 'edit-rating-' . $comment->comment_ID,
            ]); ?>
        </div>
        <div class="yayrev-form-field">
            <label for="yayrev-edit-content-<?php echo esc_attr($comment->comment_ID); ?>">
                <?php esc_html_e('Review', 'yay-customer-reviews-woocommerce'); ?>
            </label>
            <textarea
                id="yayrev-edit-content-<?php echo esc_attr($comment->comment_ID); ?>"
                name="content"
                rows="4"
                class="yayrev-textarea"
            ><?php echo esc_textarea($comment->comment_content); ?></textarea>
        </div>
    </div>
    <div class="yayrev-form-actions">
        <button type="button" class="yayrev-btn yayrev-btn-cancel" data-action="cancel">
            <?php esc_html_e('Cancel', 'yay-customer-reviews-woocommerce'); ?>
        </button>
        <button type="button" class="yayrev-btn yayrev-btn-submit yayrev-btn-primary" data-action="submit-edit">
            <?php esc_html_e('Save Changes', 'yay-customer-reviews-woocommerce'); ?>
        </button>
    </div>
    <div class="yayrev-form-error" style="display:none;"></div>
</div>
