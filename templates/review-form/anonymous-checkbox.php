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
?>

<p class="yayrev-anonymous-field comment-form-anonymous">
    <label for="yayrev_anonymous" class="yayrev-anonymous-label">
        <input
            type="checkbox"
            id="yayrev_anonymous"
            name="yayrev_anonymous"
            class="yayrev-anonymous-checkbox"
            value="1"
        />
        <span class="yayrev-anonymous-text">
            <?php
            printf(
                /* translators: %s: anonymous display text */
                esc_html__('Post this review anonymously (your name will be shown as "%s")', 'yay-customer-reviews-woocommerce'),
                esc_html($anonymous_text)
            );
            ?>
        </span>
    </label>
</p>
