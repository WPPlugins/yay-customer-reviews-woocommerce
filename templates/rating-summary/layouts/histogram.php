<?php
/**
 * Rating Summary — histogram layout
 *
 * Score block above a row of vertical columns — one per rating level —
 * with the count under each column.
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

    <?php yayrev_get_template('rating-summary/partials/bars-block.php', ['summary' => $summary, 'filter_enabled' => $filter_enabled, 'current_filter' => $current_filter, 'orientation' => 'vertical', 'extra_class' => 'yayrev-rating-summary__bars--histogram']); ?>

<?php yayrev_get_template('rating-summary/partials/recommend-line.php', ['summary' => $summary, 'show_recommendation' => $show_recommendation]); ?>
