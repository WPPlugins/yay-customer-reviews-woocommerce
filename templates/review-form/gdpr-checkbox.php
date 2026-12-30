<?php
/**
 * Review form GDPR checkbox template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/gdpr-checkbox.php
 *
 * @var bool   $required Whether consent is required
 * @var string $text     Checkbox label text
 * @var bool   $checked  Whether checkbox is checked
 */

defined('ABSPATH') || exit;

$required_attr = $required ? 'required="required"' : '';
$required_class = $required ? 'required' : '';
$checked_attr = $checked ? 'checked="checked"' : '';
?>

<p class="yayrev-gdpr-consent-field comment-form-gdpr <?php echo esc_attr($required_class); ?>" data-yayrev-step="confirm">
    <label for="yayrev_gdpr_consent" class="yayrev-gdpr-label">
        <input
            type="checkbox"
            id="yayrev_gdpr_consent"
            name="yayrev_gdpr_consent"
            class="yayrev-gdpr-checkbox"
            value="1"
            <?php echo $required_attr; ?>
            <?php echo $checked_attr; ?>
        />
        <span class="yayrev-gdpr-text">
            <?php echo wp_kses_post($text); ?>
            <?php if ($required) : ?>
                <span class="required" aria-hidden="true">*</span>
            <?php endif; ?>
        </span>
    </label>
    <span class="yayrev-error-message" style="display: none;"></span>
</p>
