<?php
/**
 * Rating Summary — trust badge layout
 *
 * Compact seal: score, stars, word grade and review count. No distribution
 * bars, so it is offered on the widget only (see RatingSummaryService::PRODUCT_PAGE_LAYOUTS).
 *
 * @var array  $summary              Summary data from RatingSummaryService
 * @var int    $product_id           Product ID (0 for the aggregated widget)
 * @var bool   $show_recommendation  Whether to show recommendation percentage
 * @var bool   $filter_enabled       Whether clicking bars filters reviews
 * @var int    $current_filter       Current rating filter (0 = none)
 * @var string $layout               Layout key
 */

defined('ABSPATH') || exit;

use YayRev\Services\RatingSummaryService;

$average      = (float) $summary['average_rating'];
$rating_type  = $summary['rating_type'];
$display_mode = $rating_type['display_mode'] ?? 'progressive';
$grade        = RatingSummaryService::grade_label($average);
?>
    <div class="yayrev-rating-summary__badge">
        <span class="yayrev-rating-summary__score"><?php echo esc_html(number_format($average, 1)); ?></span>
        <div class="yayrev-rating-summary__stars yayrev-rating-summary__stars--<?php echo esc_attr($display_mode); ?>">
            <?php echo yayrev_rating_html($average, $rating_type, 'yayrev-rating-summary__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <span class="yayrev-rating-summary__grade"><?php echo esc_html($grade); ?></span>
<?php yayrev_get_template('rating-summary/partials/count-line.php', ['summary' => $summary]); ?>
    </div>
