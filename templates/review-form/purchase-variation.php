<?php
/**
 * Review form purchased variation dropdown
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/purchase-variation.php
 *
 * @var array  $options          Dropdown options (reviewed and review_id mark an option the customer already reviewed)
 * @var int    $selected         Selected order item ID
 * @var bool   $required         Whether the field is required
 * @var string $label            Field label
 * @var string $placeholder      Placeholder option text
 * @var string $required_message Message when selection is required
 */

defined('ABSPATH') || exit;

if (empty($options)) : ?>
    <?php return; ?>
<?php endif;

$required_label = $required ? '' : sprintf(
    ' <span class="optional">(%s)</span>',
    esc_html__('optional', 'yay-customer-reviews-woocommerce')
);
?>

<div class="yayrev-purchase-variation" data-yayrev-step="about">
    <p class="yayrev-purchase-variation-field">
        <label for="yayrev_purchase_order_item_id">
            <?php echo esc_html($label); ?>
            <?php if ($required) : ?>
                <span class="required" aria-hidden="true">*</span>
            <?php else : ?>
                <?php echo $required_label; ?>
            <?php endif; ?>
        </label>
        <select
            id="yayrev_purchase_order_item_id"
            class="yayrev-purchase-variation-select"
            name="yayrev_purchase_order_item_id"
            <?php if ($required) : ?>
                required="required"
                data-required="true"
            <?php endif; ?>
            data-required-message="<?php echo esc_attr($required_message); ?>"
        >
            <option value=""><?php echo esc_html($placeholder); ?></option>
            <?php foreach ($options as $option) : ?>
                <option
                    value="<?php echo esc_attr($option['order_item_id']); ?>"
                    data-item-ids="<?php echo esc_attr(implode(',', array_map('absint', $option['item_ids'] ?? []))); ?>"
                    data-product-name="<?php echo esc_attr($option['product_name'] ?? ''); ?>"
                    data-attributes-label="<?php echo esc_attr($option['attributes_label'] ?? ''); ?>"
                    data-image-url="<?php echo esc_attr($option['image_url'] ?? ''); ?>"
                    data-reviewed="<?php echo !empty($option['reviewed']) ? '1' : '0'; ?>"
                    data-review-id="<?php echo esc_attr((int) ($option['review_id'] ?? 0)); ?>"
                    <?php selected($selected, (int) $option['order_item_id']); ?>
                >
                    <?php echo esc_html($option['label']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <span class="yayrev-error-message" style="display: none;"></span>
    </p>
    <div class="yayrev-variation-details">
        <div class="yayrev-variation-details-image">
            <img src="" alt="" loading="lazy" />
        </div>
        <div class="yayrev-variation-details-content">
            <div class="yayrev-variation-details-name"></div>
            <div class="yayrev-variation-details-attributes"></div>
        </div>
    </div>
</div>
