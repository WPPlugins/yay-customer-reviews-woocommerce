<?php
/**
 * Rating Summary — distribution bars block.
 *
 * One call site for the shared bars partial with the summary's standard args;
 * layouts only choose the orientation and an extra container class.
 *
 * @var array  $summary          Summary data from RatingSummaryService
 * @var bool   $filter_enabled   Whether clicking bars filters reviews
 * @var int    $current_filter   Current rating filter (0 = none)
 * @var string $orientation      'horizontal' (default) or 'vertical'
 * @var string $extra_class      Extra container class. Default ''.
 */

defined('ABSPATH') || exit;

yayrev_distribution_bars([
    'container_class' => trim('yayrev-rating-summary__bars ' . ($extra_class ?? '')),
    'container_aria'  => __('Rating distribution', 'yay-customer-reviews-woocommerce'),
    'distribution'    => $summary['distribution'],
    'percentages'     => $summary['percentages'],
    'levels'          => $summary['levels'],
    'data_mode'       => 'levels',
    'filter_enabled'  => $filter_enabled,
    'current_filter'  => $current_filter,
    'rating_type'     => $summary['rating_type'],
    'orientation'     => $orientation ?? 'horizontal',
]);
