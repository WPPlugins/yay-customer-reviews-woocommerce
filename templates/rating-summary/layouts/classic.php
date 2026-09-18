<?php
/**
 * Rating Summary — classic layout (score card + horizontal bars)
 *
 * The original look. Composed from the shared partials; output is unchanged.
 *
 * @var array  $summary              Summary data from RatingSummaryService
 * @var int    $product_id           Product ID (0 for the aggregated widget)
 * @var bool   $show_recommendation  Whether to show recommendation percentage
 * @var bool   $filter_enabled       Whether clicking bars filters reviews
 * @var int    $current_filter       Current rating filter (0 = none)
 * @var string $layout               Layout key
 */

defined('ABSPATH') || exit;

?>
<?php yayrev_get_template('rating-summary/partials/score-block.php', ['summary' => $summary]); ?>

    <!-- Rating Bars Section -->
    <?php yayrev_get_template('rating-summary/partials/bars-block.php', ['summary' => $summary, 'filter_enabled' => $filter_enabled, 'current_filter' => $current_filter]); ?>

<?php yayrev_get_template('rating-summary/partials/recommend-line.php', ['summary' => $summary, 'show_recommendation' => $show_recommendation]); ?>
