<?php
/**
 * "Also Mentioned" Template
 *
 * Lists the topics assigned to a single review, right after its content/media.
 *
 * @var string[] $topic_names Topic names assigned to this review
 */

defined('ABSPATH') || exit;

if (empty($topic_names)) {
    return;
}
?>
<p class="yayrev-also-mentioned">
    <span class="yayrev-also-mentioned__label"><?php esc_html_e('Also mentioned:', 'yay-customer-reviews-woocommerce'); ?></span>
    <?php echo esc_html(implode(', ', $topic_names)); ?>
</p>
