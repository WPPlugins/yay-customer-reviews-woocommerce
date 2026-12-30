<?php
/**
 * Customers Say Template
 *
 * Amazon-style summary paragraph + clickable topic chips for the storefront.
 *
 * @var int        $product_id Product ID
 * @var array|null $summary    Cached ['summary' => string, 'sentiment' => string] or null
 * @var array      $chips      Topic chip rows from AssignmentAnalyticsRepository::get_product_topic_chips()
 * @var bool       $in_filter_bar Whether this prints inside the review filter bar (no box of its own)
 */

defined('ABSPATH') || exit;

if (empty($summary) && empty($chips)) {
    return;
}

$summary_text = $summary['summary'] ?? '';
?>

<div class="yayrev-customers-say<?php echo !empty($in_filter_bar) ? ' yayrev-customers-say--in-filter-bar' : ''; ?>" data-product-id="<?php echo esc_attr($product_id); ?>">
    <?php if (!empty($summary_text)) : ?>
        <div class="yayrev-customers-say__summary">
            <p class="yayrev-customers-say__text"><?php echo wp_kses_post($summary_text); ?></p>
            <p class="yayrev-customers-say__disclosure">
                <?php esc_html_e('Generated from the topics customers tag in their reviews', 'yay-customer-reviews-woocommerce'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!empty($chips)) : ?>
        <span class="yayrev-customers-say__label"><?php esc_html_e('What customers mention', 'yay-customer-reviews-woocommerce'); ?></span>
        <div class="yayrev-customers-say__chips" role="group" aria-label="<?php esc_attr_e('Review topics', 'yay-customer-reviews-woocommerce'); ?>">
            <?php yayrev_get_template('review-topics/chip-buttons.php', ['chips' => $chips, 'in_filter_bar' => !empty($in_filter_bar)]); ?>
        </div>
    <?php endif; ?>
</div>
