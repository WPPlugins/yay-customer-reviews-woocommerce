<?php
/**
 * Review form title field template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/title-field.php
 *
 * @var bool   $required    Whether the field is required
 * @var int    $max_length  Maximum characters allowed (0 = unlimited)
 * @var string $placeholder Placeholder text
 * @var string $value       Current value
 */

defined('ABSPATH') || exit;

$required_attr = $required ? 'required="required"' : '';
// $required_class = $required ? 'required' : '';
$maxlength_attr = $max_length > 0 ? sprintf('maxlength="%d"', $max_length) : '';
?>

<p class="yayrev-review-title-field comment-form-title" data-yayrev-step="write">
    <label for="yayrev_title">
        <?php esc_html_e('Review Title', 'yay-customer-reviews-woocommerce'); ?>
        <?php if ($required) : ?>
            <span class="required" aria-hidden="true">*</span>
        <?php else : ?>
            <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
        <?php endif; ?>
    </label>
    <input
        type="text"
        id="yayrev_title"
        name="yayrev_title"
        class="yayrev-title-input"
        value="<?php echo esc_attr($value); ?>"
        placeholder="<?php echo esc_attr($placeholder); ?>"
        <?php echo $required_attr; ?>
        <?php echo $maxlength_attr; ?>
        data-max-length="<?php echo esc_attr($max_length); ?>"
    />
    <?php if ($max_length > 0) : ?>
        <span class="yayrev-char-count">
            <span class="yayrev-current-count">0</span> / <?php echo esc_html($max_length); ?>
        </span>
    <?php endif; ?>
    <span class="yayrev-error-message" style="display: none;"></span>
</p>
