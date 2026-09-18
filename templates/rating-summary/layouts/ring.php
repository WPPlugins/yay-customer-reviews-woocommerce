<?php
/**
 * Rating Summary — ring gauge layout
 *
 * SVG ring filled to average/levels with the score inside, stars and
 * review count under it, distribution bars on the right.
 *
 * @var array  $summary              Summary data from RatingSummaryService
 * @var int    $product_id           Product ID (0 for the aggregated widget)
 * @var bool   $show_recommendation  Whether to show recommendation percentage
 * @var bool   $filter_enabled       Whether clicking bars filters reviews
 * @var int    $current_filter       Current rating filter (0 = none)
 * @var string $layout               Layout key
 */

defined('ABSPATH') || exit;

$average       = (float) $summary['average_rating'];
$rating_type   = $summary['rating_type'];
$display_mode  = $rating_type['display_mode'] ?? 'progressive';

// Geometry is inline so the fill is right even before the stylesheet loads.
// The average is on the WC 1..5 scale for every rating type, hence /5.
$radius        = 44;
$circumference = round(2 * M_PI * $radius, 2);
$ratio         = min(1, max(0, $average / 5));
$dash_offset   = round($circumference * (1 - $ratio), 2);
?>
    <div class="yayrev-rating-summary__average">
        <div class="yayrev-rating-summary__ring">
            <svg class="yayrev-rating-summary__ring-svg" aria-hidden="true" viewBox="0 0 100 100" focusable="false">
                <circle class="yayrev-rating-summary__ring-track" cx="50" cy="50" r="<?php echo esc_attr($radius); ?>" />
                <circle class="yayrev-rating-summary__ring-fill" cx="50" cy="50" r="<?php echo esc_attr($radius); ?>" stroke-dasharray="<?php echo esc_attr($circumference); ?>" stroke-dashoffset="<?php echo esc_attr($dash_offset); ?>" />
            </svg>
            <span class="yayrev-rating-summary__score"><?php echo esc_html(number_format($average, 1)); ?></span>
        </div>
        <div class="yayrev-rating-summary__stars yayrev-rating-summary__stars--<?php echo esc_attr($display_mode); ?>">
            <?php echo yayrev_rating_html($average, $rating_type, 'yayrev-rating-summary__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
<?php yayrev_get_template('rating-summary/partials/count-line.php', ['summary' => $summary]); ?>
    </div>

    <?php yayrev_get_template('rating-summary/partials/bars-block.php', ['summary' => $summary, 'filter_enabled' => $filter_enabled, 'current_filter' => $current_filter]); ?>

<?php yayrev_get_template('rating-summary/partials/recommend-line.php', ['summary' => $summary, 'show_recommendation' => $show_recommendation]); ?>
