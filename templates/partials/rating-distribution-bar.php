<?php
/**
 * Rating Distribution Bar - single bar partial (shared across surfaces).
 *
 * Renders one "N ★ ▓▓▓ count" row with the shared .yayrev-rating-bar design.
 * Callers keep their own JS hook via $hook_class + $data (data-* attributes),
 * so per-surface filter handlers still bind. Icon comes from the central renderer.
 *
 * @var int    $level                Rating level (1..5) shown as the number + icon
 * @var int    $count                Review count for this level
 * @var float  $percent              Fill width percent (0-100)
 * @var array  $rating_type          Rating type config for the icon
 * @var string $tag                  'button' (clickable) or 'div' (static). Default 'button'.
 * @var string $hook_class           Extra class for JS binding (e.g. yayrev-hc__bar). Default ''.
 * @var bool   $is_active            Adds --active modifier. Default false.
 * @var bool   $is_empty             Adds --empty modifier. Default false.
 * @var array  $data                 data-* attributes, e.g. ['rating' => 5] or ['level' => 5, 'levels' => 5]. Default [].
 * @var string $aria_label           aria-label text. Default ''.
 * @var string|null $aria_pressed    'true'|'false' for aria-pressed, or null to omit. Default null.
 * @var string $orientation          'horizontal' (fill width, default) or 'vertical' (fill height).
 */

defined('ABSPATH') || exit;

$tag          = isset($tag) && $tag === 'div' ? 'div' : 'button';
$hook_class   = $hook_class ?? '';
$is_active    = !empty($is_active);
$is_empty     = !empty($is_empty);
$data         = isset($data) && is_array($data) ? $data : [];
$aria_label   = $aria_label ?? '';
$aria_pressed = $aria_pressed ?? null;
$fill_axis    = (($orientation ?? 'horizontal') === 'vertical') ? 'height' : 'width';

$classes = 'yayrev-rating-bar';
if ($hook_class !== '') {
    $classes .= ' ' . $hook_class;
}
if ($is_active) {
    $classes .= ' yayrev-rating-bar--active';
}
if ($is_empty) {
    $classes .= ' yayrev-rating-bar--empty';
}

$attrs = '';
if ($tag === 'button') {
    $attrs .= ' type="button"';
}
foreach ($data as $key => $value) {
    $attrs .= sprintf(' data-%s="%s"', esc_attr($key), esc_attr($value));
}
if ($aria_pressed !== null) {
    $attrs .= sprintf(' aria-pressed="%s"', esc_attr($aria_pressed));
}
if ($aria_label !== '') {
    $attrs .= sprintf(' aria-label="%s"', esc_attr($aria_label));
}
?>
<<?php echo $tag . $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="<?php echo esc_attr($classes); ?>">
    <span class="yayrev-rating-bar__label" aria-hidden="true">
        <span class="yayrev-rating-bar__number"><?php echo esc_html($level); ?></span>
        <span class="yayrev-rating-bar__icon"><?php echo yayrev_rating_icon($rating_type, (int) $level); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
    </span>
    <span class="yayrev-rating-bar__track" aria-hidden="true">
        <span class="yayrev-rating-bar__fill" style="<?php echo esc_attr($fill_axis); ?>: <?php echo esc_attr($percent); ?>%;"></span>
    </span>
    <span class="yayrev-rating-bar__count"><?php echo esc_html(number_format_i18n($count)); ?></span>
</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
