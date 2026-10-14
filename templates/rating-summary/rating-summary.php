<?php
/**
 * Rating Summary Template
 *
 * Wrapper for the rating summary shown above product reviews and by the
 * Review Overall widget. The body is one of templates/rating-summary/layouts/
 * {classic,ring,badge,hero,histogram}.php, chosen by $layout — unknown values
 * fall back to classic (RatingSummaryService::normalize_layout()).
 *
 * @var array  $summary              Summary data from RatingSummaryService
 * @var int    $product_id           Product ID (0 for the aggregated widget)
 * @var bool   $show_recommendation  Whether to show recommendation percentage
 * @var bool   $filter_enabled       Whether clicking bars filters reviews
 * @var int    $current_filter       Current rating filter (0 = none)
 * @var string $layout               Optional layout key, default 'classic'
 * @var array  $colors               Optional ['bg'|'text'|'accent' => hex] overriding the colour tokens (widget only)
 */

use YayRev\Services\RatingSummaryService;

defined('ABSPATH') || exit;

$layout = RatingSummaryService::normalize_layout((string) ($layout ?? 'classic'));
$style  = RatingSummaryService::color_style(is_array($colors ?? null) ? $colors : [], $layout);
?>

<div class="yayrev-rating-summary yayrev-rating-summary--<?php echo esc_attr($layout); ?>" data-product-id="<?php echo esc_attr($product_id); ?>"<?php if ($style !== '') : ?> style="<?php echo esc_attr($style); ?>"<?php endif; ?>>
<?php
yayrev_get_template('rating-summary/layouts/' . $layout . '.php', [
    'summary'             => $summary,
    'product_id'          => $product_id,
    'show_recommendation' => $show_recommendation,
    'filter_enabled'      => $filter_enabled,
    'current_filter'      => $current_filter,
    'layout'              => $layout,
]);

/**
 * Fires inside the rating summary wrapper, after the layout body.
 *
 * @param array  $summary    Summary data from RatingSummaryService
 * @param int    $product_id Product ID (0 for the aggregated Review Overall widget)
 * @param string $layout     Normalized layout key
 */
do_action('yayrev_rating_summary_after', $summary, (int) $product_id, $layout);
?>
</div>
