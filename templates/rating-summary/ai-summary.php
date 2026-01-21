<?php
/**
 * AI Summary Template
 *
 * Displays AI-generated review summary with pros and cons
 *
 * @var array $summary    AI summary data from AISummaryService
 * @var int   $product_id Product ID
 */

defined('ABSPATH') || exit;

// Use display_text (custom if set, else AI-generated)
$display_text = $summary['display_text'] ?? $summary['summary_text'] ?? '';
if (empty($summary) || empty($display_text)) {
    return;
}

$pros = $summary['pros'] ?? [];
$cons = $summary['cons'] ?? [];
$review_count = $summary['review_count'] ?? 0;
$sentiment = $summary['sentiment'] ?? 'mixed';

// Decode JSON if stored as string
if (is_string($pros)) {
    $pros = json_decode($pros, true) ?: [];
}
if (is_string($cons)) {
    $cons = json_decode($cons, true) ?: [];
}
?>

<div class="yayrev-ai-summary yayrev-ai-summary--<?php echo esc_attr($sentiment); ?>">
    <div class="yayrev-ai-summary__header">
        <span class="yayrev-ai-summary__badge">
            <svg class="yayrev-ai-summary__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/>
            </svg>
            <?php esc_html_e('AI Summary', 'yay-customer-reviews-woocommerce'); ?>
        </span>
        <span class="yayrev-ai-summary__count">
            <?php
            printf(
                /* translators: %s: number of reviews */
                esc_html(_n('Based on %s review', 'Based on %s reviews', $review_count, 'yay-customer-reviews-woocommerce')),
                number_format_i18n($review_count)
            );
            ?>
        </span>
    </div>

    <div class="yayrev-ai-summary__content">
        <p class="yayrev-ai-summary__text">
            <?php echo esc_html($display_text); ?>
        </p>
    </div>
</div>
