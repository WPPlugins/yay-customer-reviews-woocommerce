<?php
/**
 * Rating Input Component
 *
 * Reusable rating selector supporting progressive and single display modes.
 *
 * @var array  $rating_type  Rating type config (levels, displayMode, icons, labels, showLabel)
 * @var string $name         Input name (default: 'rating')
 * @var bool   $required     Is rating required
 * @var string $instance_id  Unique instance ID
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$levels = $rating_type['levels'] ?? 5;
$display_mode = $rating_type['displayMode'] ?? 'progressive';
$icons = $rating_type['icons'] ?? [];
$labels = $rating_type['labels'] ?? [];
$show_label = $rating_type['showLabel'] ?? false;
$name = $name ?? 'rating';
$required = $required ?? true;
$instance_id = $instance_id ?? uniqid('rating-');
?>

<div class="yayrev-rating-input yayrev-rating-input--<?php echo esc_attr($display_mode); ?>"
     id="<?php echo esc_attr($instance_id); ?>"
     data-levels="<?php echo esc_attr($levels); ?>"
     data-display-mode="<?php echo esc_attr($display_mode); ?>"
     data-icons="<?php echo esc_attr(wp_json_encode($icons)); ?>"
     data-labels="<?php echo esc_attr(wp_json_encode($labels)); ?>"
     data-show-label="<?php echo $show_label ? 'true' : 'false'; ?>"
     role="radiogroup"
     aria-label="<?php esc_attr_e('Rating', 'yay-customer-reviews-woocommerce'); ?>">

    <?php for ($i = 1; $i <= $levels; $i++) :
        $icon = $icons[$i] ?? '⭐';
        $label = $labels[$i] ?? '';
    ?>
        <button type="button"
                class="yayrev-rating-input__option"
                data-value="<?php echo esc_attr($i); ?>"
                data-label="<?php echo esc_attr($label); ?>"
                role="radio"
                tabindex="<?php echo $i === 1 ? '0' : '-1'; ?>"
                aria-checked="false"
                aria-label="<?php echo esc_attr($label ?: sprintf(__('Rating %d of %d', 'yay-customer-reviews-woocommerce'), $i, $levels)); ?>">
            <span class="yayrev-rating-input__icon"><?php echo esc_html($icon); ?></span>
        </button>
    <?php endfor; ?>

    <?php if ($display_mode === 'single') : ?>
        <button type="button" class="yayrev-rating-input__change" style="display: none;">
            <?php esc_html_e('Change', 'yay-customer-reviews-woocommerce'); ?>
        </button>
    <?php endif; ?>

    <input type="hidden" name="<?php echo esc_attr($name); ?>" value="" <?php echo $required ? 'required' : ''; ?>>
</div>

<?php if ($show_label) : ?>
    <span class="yayrev-rating-input__selected-label" aria-live="polite"></span>
<?php endif; ?>
