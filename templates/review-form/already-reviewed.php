<?php
/**
 * "You already reviewed" panel, shown in place of the review form when the review limit is used up.
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/already-reviewed.php
 *
 * @var WP_Comment $review        The customer's review
 * @var string     $title         Panel title
 * @var string     $edit_url      Link to edit the review, '' when editing isn't allowed
 * @var int        $order_item_id Option this panel belongs to (0 for the product); hidden until that option is picked
 */

defined('ABSPATH') || exit;

$rating       = (int) get_comment_meta((int) $review->comment_ID, 'rating', true);
$review_title = \YayRev\Models\ReviewMeta::for_review((int) $review->comment_ID)->get_title();
?>
<div class="yayrev-already-reviewed" data-yayrev-step="about" data-order-item-id="<?php echo esc_attr((int) $order_item_id); ?>"<?php echo $order_item_id > 0 ? ' hidden' : ''; ?>>
    <h3 class="yayrev-already-reviewed__title"><?php echo esc_html($title); ?></h3>
    <div class="yayrev-already-reviewed__review">
        <?php if ($rating > 0) : ?>
            <?php echo yayrev_rating_html((float) $rating, yayrev_container()->get(\YayRev\Services\RatingTypeService::class)->get_for_product((int) $review->comment_post_ID)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped markup ?>
        <?php endif; ?>
        <?php if ($review_title !== '') : ?>
            <p class="yayrev-already-reviewed__review-title"><?php echo esc_html($review_title); ?></p>
        <?php endif; ?>
        <?php if (trim($review->comment_content) !== '') : ?>
            <p class="yayrev-already-reviewed__excerpt"><?php echo esc_html(wp_trim_words($review->comment_content, 30)); ?></p>
        <?php endif; ?>
        <p class="yayrev-already-reviewed__meta">
            <?php echo esc_html(yayrev_format_date($review->comment_date_gmt, 'absolute')); ?>
            <?php if ((string) $review->comment_approved === '0') : ?>
                · <?php esc_html_e('Awaiting approval', 'yay-customer-reviews-woocommerce'); ?>
            <?php endif; ?>
        </p>
    </div>
    <?php if ($edit_url !== '') : ?>
        <a class="button yayrev-already-reviewed__edit" href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Edit your review', 'yay-customer-reviews-woocommerce'); ?></a>
    <?php endif; ?>
</div>
