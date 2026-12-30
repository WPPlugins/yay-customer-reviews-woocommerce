<?php
/**
 * "You already reviewed" panels of a customer with several reviews still open for editing,
 * with a dropdown to pick which one to edit (reviewed-picker.js switches the panel).
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/reviewed-picker.php
 *
 * @var int   $product_id Product the reviews are for
 * @var array $choices    Reviews, newest first: review_id, label and panel (the review's already-reviewed.php HTML)
 */

defined('ABSPATH') || exit;

$select_id = wp_unique_id('yayrev-reviewed-picker-' . absint($product_id) . '-');
?>
<div class="yayrev-reviewed-picker">
    <div class="yayrev-purchase-variation">
        <p class="yayrev-purchase-variation-field">
            <label for="<?php echo esc_attr($select_id); ?>"><?php esc_html_e('Which review do you want to edit?', 'yay-customer-reviews-woocommerce'); ?></label>
            <select id="<?php echo esc_attr($select_id); ?>" class="yayrev-purchase-variation-select yayrev-reviewed-picker__select" autocomplete="off">
                <?php foreach ($choices as $choice) : ?>
                    <option value="<?php echo esc_attr($choice['review_id']); ?>"><?php echo esc_html($choice['label']); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
    </div>
    <?php foreach ($choices as $index => $choice) : ?>
        <div class="yayrev-reviewed-picker__panel" data-review-id="<?php echo esc_attr($choice['review_id']); ?>"<?php echo $index > 0 ? ' hidden' : ''; ?>>
            <?php echo $choice['panel']; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in already-reviewed.php ?>
        </div>
    <?php endforeach; ?>
</div>
