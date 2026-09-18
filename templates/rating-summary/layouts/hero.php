<?php
/**
 * Rating Summary — hero band layout
 *
 * Full-width band on the accent colour: score block left, bars right,
 * recommendation line underneath. Same DOM as classic, different styling.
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
    <div class="yayrev-rating-summary__hero-copy">
    <?php yayrev_get_template('rating-summary/partials/score-block.php', ['summary' => $summary]); ?>
    </div>

    <?php yayrev_get_template('rating-summary/partials/bars-block.php', ['summary' => $summary, 'filter_enabled' => $filter_enabled, 'current_filter' => $current_filter]); ?>

<?php yayrev_get_template('rating-summary/partials/recommend-line.php', ['summary' => $summary, 'show_recommendation' => $show_recommendation]); ?>
