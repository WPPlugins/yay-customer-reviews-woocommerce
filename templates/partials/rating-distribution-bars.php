<?php
/**
 * Rating Distribution Bars - full block (container + one bar per level).
 *
 * Renders the whole 5-bar distribution block for a surface. Each bar is drawn by
 * partials/rating-distribution-bar.php. Callers pass their container/hook classes
 * and a percent source so the three surfaces (product / store / happy-customers)
 * share one implementation while keeping their own JS hooks + layout.
 *
 * @var array  $distribution         [level => count]
 * @var array  $rating_type          Rating type config for the icons
 * @var string $container_class      Surface container class (e.g. yayrev-hc__bars)
 * @var string $container_aria       role=group aria-label; omit for no role. Default ''.
 * @var int    $levels               Levels to iterate high→low. Default 5.
 * @var array  $percentages          Optional [level => percent]; wins over $total/$max_bucket.
 * @var int    $total                Optional denominator → percent = count/total*100.
 * @var int    $max_bucket           Optional denominator → percent = count/max_bucket*100.
 * @var string $data_mode            'rating' (data-rating) or 'levels' (data-level+data-levels). Default 'rating'.
 * @var string $bar_hook_class       Per-bar JS hook class. Default ''.
 * @var bool   $filter_enabled       Levels mode: bars clickable + button tag. Default false.
 * @var int    $current_filter       Levels mode: active level. Default 0.
 * @var int    $min_rating           Zero out bars below this level. Default 0.
 * @var string $aria_label_format    sprintf format (1: level, 2: count). Default "Filter by %d-star…".
 * @var string $orientation          'horizontal' (default) or 'vertical' (columns; fill by height).
 */

defined('ABSPATH') || exit;

$levels         = isset($levels) ? (int) $levels : 5;
$data_mode      = (($data_mode ?? 'rating') === 'levels') ? 'levels' : 'rating';
$percentages    = isset($percentages) && is_array($percentages) ? $percentages : null;
$total          = isset($total) ? (int) $total : null;
$max_bucket     = isset($max_bucket) ? max(1, (int) $max_bucket) : null;
$bar_hook_class = $bar_hook_class ?? '';
$filter_enabled = !empty($filter_enabled);
$current_filter = isset($current_filter) ? (int) $current_filter : 0;
$min_rating     = isset($min_rating) ? (int) $min_rating : 0;
$container_aria = $container_aria ?? '';
$distribution   = isset($distribution) && is_array($distribution) ? $distribution : [];
$label_format   = $aria_label_format ?? __('Filter by %1$d-star reviews (%2$d reviews)', 'yay-customer-reviews-woocommerce');
$vertical       = (($orientation ?? 'horizontal') === 'vertical');

$container_classes = 'yayrev-rating-bars' . ($vertical ? ' yayrev-rating-bars--vertical' : '') . ' ' . $container_class;
// Vertical mode lays the levels out as equal columns; the count feeds the CSS grid.
$container_style   = $vertical ? ' style="--yayrev-levels: ' . (int) $levels . ';"' : '';
?>
<div class="<?php echo esc_attr($container_classes); ?>"<?php echo $container_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- int-only CSS var built above ?><?php if ($container_aria !== '') : ?> role="group" aria-label="<?php echo esc_attr($container_aria); ?>"<?php endif; ?>>
    <?php for ($level = $levels; $level >= 1; $level--) :
        $count = ($min_rating > 0 && $level < $min_rating) ? 0 : (int) ($distribution[$level] ?? 0);

        if ($percentages !== null) {
            $percent = (float) ($percentages[$level] ?? 0);
        } elseif ($total !== null) {
            $percent = $total > 0 ? ($count / $total) * 100 : 0;
        } elseif ($max_bucket !== null) {
            $percent = ($count / $max_bucket) * 100;
        } else {
            $percent = 0;
        }

        if ($data_mode === 'levels') {
            $clickable = $filter_enabled && $count > 0;
            $bar_args  = [
                'tag'          => $filter_enabled ? 'button' : 'div',
                'is_active'    => $current_filter === $level,
                'data'         => $clickable ? ['level' => $level, 'levels' => $levels] : [],
                'aria_pressed' => $clickable ? ($current_filter === $level ? 'true' : 'false') : null,
                'aria_label'   => $clickable ? sprintf($label_format, $level, $count) : '',
            ];
        } else {
            $bar_args = [
                'tag'          => 'button',
                'data'         => ['rating' => $level],
                'aria_pressed' => 'false',
                'aria_label'   => sprintf($label_format, $level, $count),
            ];
        }

        yayrev_get_template('partials/rating-distribution-bar.php', array_merge([
            'level'       => $level,
            'count'       => $count,
            'percent'     => $percent,
            'rating_type' => $rating_type,
            'hook_class'  => $bar_hook_class,
            'is_empty'    => $count === 0,
            'orientation' => $vertical ? 'vertical' : 'horizontal',
        ], $bar_args));
    endfor; ?>
</div>
