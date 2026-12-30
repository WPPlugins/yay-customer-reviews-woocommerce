<?php
/**
 * Review form anonymous checkbox template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/anonymous-checkbox.php
 *
 * @var string $anonymous_text Text shown when posting anonymously
 */

defined('ABSPATH') || exit;

$tooltip_text = sprintf(
    /* translators: %s: anonymous display name */
    esc_attr__('Your name will be shown as "%s"', 'yay-customer-reviews-woocommerce'),
    esc_attr($anonymous_text)
);
?>

<p class="yayrev-anonymous-field comment-form-anonymous" data-yayrev-step="confirm">
    <label for="yayrev_anonymous" class="yayrev-anonymous-label">
        <input
            type="checkbox"
            id="yayrev_anonymous"
            name="yayrev_anonymous"
            class="yayrev-anonymous-checkbox"
            value="1"
        />
        <span class="yayrev-anonymous-text">
            <?php esc_html_e('Post this review anonymously', 'yay-customer-reviews-woocommerce'); ?>
            <span
                class="yayrev-anonymous-help"
                tabindex="0"
                data-tooltip="<?php echo esc_attr($tooltip_text); ?>"
                aria-label="<?php echo esc_attr($tooltip_text); ?>"
            >
                <span class="yayrev-anonymous-help__icon" aria-hidden="true">?</span>
            </span>
        </span>
    </label>
</p>
