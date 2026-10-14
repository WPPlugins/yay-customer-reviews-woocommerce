<?php
/**
 * Rating Input Component
 *
 * Reusable rating selector supporting progressive, single, and dropdown display modes.
 *
 * @var array  $rating_type  Rating type config (levels, displayMode, icons, labels, showLabel)
 * @var string $name         Input name (default: 'rating')
 * @var bool   $required     Is rating required
 * @var string $instance_id  Unique instance ID
 * @var string $aria_label   Accessible name of the rating group (default: 'Rating')
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$levels = $rating_type['levels'] ?? 5;
$display_mode = $rating_type['displayMode'] ?? 'progressive';
$icons = $rating_type['icons'] ?? [];
$labels = $rating_type['labels'] ?? [];
$show_label = $rating_type['showLabel'] ?? false;
$show_tooltip = !$show_label;
$name = $name ?? 'rating';
$required = $required ?? true;
$instance_id = $instance_id ?? uniqid('rating-');
$aria_label = $aria_label ?? __('Rating', 'yay-customer-reviews-woocommerce');

/**
 * Render icon as emoji text or image markup.
 *
 * @param string $icon Icon value.
 * @return string
 */
$render_icon_markup = static function(string $icon): string {
    $icon = trim($icon);
    $is_image = $icon !== '' && (
        preg_match('/^(https?:\/\/|\/\/|\/)/', $icon) === 1
    );

    if ($is_image) {
        return sprintf(
            '<img src="%s" alt="" class="yayrev-rating-input__icon-image" />',
            esc_url($icon)
        );
    }

    return esc_html($icon);
};
?>

<div class="yayrev-rating-input yayrev-rating-input--<?php echo esc_attr($display_mode); ?>"
     id="<?php echo esc_attr($instance_id); ?>"
     data-levels="<?php echo esc_attr($levels); ?>"
     data-display-mode="<?php echo esc_attr($display_mode); ?>"
     data-icons="<?php echo esc_attr(wp_json_encode($icons)); ?>"
     data-labels="<?php echo esc_attr(wp_json_encode($labels)); ?>"
     data-show-label="<?php echo $show_label ? 'true' : 'false'; ?>"
     <?php if ($display_mode !== 'dropdown') : ?>role="radiogroup"<?php endif; ?>
     aria-label="<?php echo esc_attr($aria_label); ?>">

    <?php if ($display_mode === 'dropdown') : ?>

        <div class="yayrev-rating-input__trigger"
             tabindex="0"
             role="combobox"
             aria-haspopup="listbox"
             aria-expanded="false"
             aria-label="<?php esc_attr_e('Select a rating', 'yay-customer-reviews-woocommerce'); ?>">
            <span class="yayrev-rating-input__trigger-value">
                <span class="yayrev-rating-input__placeholder"><?php esc_html_e('Select a rating...', 'yay-customer-reviews-woocommerce'); ?></span>
            </span>
            <svg class="yayrev-rating-input__chevron" width="12" height="12" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M6 9L1 4H11L6 9Z" fill="currentColor"></path></svg>
        </div>
        <ul class="yayrev-rating-input__options" role="listbox" aria-label="<?php esc_attr_e('Rating options', 'yay-customer-reviews-woocommerce'); ?>">
            <?php for ($i = 1; $i <= $levels; $i++) :
                $icon = $icons[$i] ?? '⭐';
                $label = $labels[$i] ?? '';
                $option_aria = $label ?: sprintf(__('Level %d', 'yay-customer-reviews-woocommerce'), $i);
            ?>
                <li class="yayrev-rating-input__dropdown-item"
                    role="option"
                    data-value="<?php echo esc_attr($i); ?>"
                    aria-selected="false"
                    aria-label="<?php echo esc_attr($option_aria); ?>"
                    tabindex="-1">
                    <span class="yayrev-rating-input__icon"><?php echo $render_icon_markup($icon); ?></span>
                    <?php if ($show_label && $label !== '') : ?>
                        <span class="yayrev-rating-input__option-label"><?php echo esc_html($label); ?></span>
                    <?php endif; ?>
                </li>
            <?php endfor; ?>
        </ul>

    <?php else : ?>

        <?php for ($i = 1; $i <= $levels; $i++) :
            $icon = $icons[$i] ?? '⭐';
            $label = $labels[$i] ?? '';
            $tooltip = ($show_tooltip && $label !== '' && $display_mode !== 'progressive') ? 'data-tooltip="' . esc_attr($label) . '"' : '';
        ?>
            <button type="button"
                    class="yayrev-rating-input__option"
                    data-value="<?php echo esc_attr($i); ?>"
                    data-label="<?php echo esc_attr($label); ?>"
                    role="radio"
                    tabindex="<?php echo $i === 1 ? '0' : '-1'; ?>"
                    aria-checked="false"
                    aria-label="<?php echo esc_attr($label ?: sprintf(__('Rating %d of %d', 'yay-customer-reviews-woocommerce'), $i, $levels)); ?>"
                    <?php echo $tooltip ?>>
                <span class="yayrev-rating-input__icon"><?php echo $render_icon_markup($icon); ?></span>
            </button>
        <?php endfor; ?>

        <?php if ($display_mode === 'single') : ?>
            <button type="button" class="yayrev-rating-input__change" style="display: none;">
                <?php esc_html_e('Change', 'yay-customer-reviews-woocommerce'); ?>
            </button>
        <?php endif; ?>

    <?php endif; ?>

    <input type="hidden" name="<?php echo esc_attr($name); ?>" value="" <?php echo $required ? 'required' : ''; ?>>
</div>

<?php if ($show_label && $display_mode !== 'dropdown') : ?>
    <span class="yayrev-rating-input__selected-label" aria-live="polite"></span>
<?php endif; ?>
