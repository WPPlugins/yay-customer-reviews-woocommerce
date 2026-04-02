<?php
/**
 * Rating Summary Template
 *
 * Displays overall rating summary with breakdown bars above reviews
 *
 * @var array $summary         Summary data from RatingSummaryService
 * @var int   $product_id      Product ID
 * @var bool  $show_recommendation  Whether to show recommendation percentage
 * @var bool  $filter_enabled  Whether clicking bars filters reviews
 * @var int   $current_filter  Current rating filter (0 = none)
 */

defined('ABSPATH') || exit;

$average = $summary['average_rating'];
$total = $summary['total_reviews'];
$distribution = $summary['distribution'];
$percentages = $summary['percentages'];
$recommendation_pct = $summary['recommendation_pct'];
$rating_type = $summary['rating_type'];
$display_icons = $summary['display_icons'];
$fill_percentages = $summary['fill_percentages'] ?? [];
$levels = $summary['levels'];
$display_mode = $rating_type['display_mode'] ?? 'progressive';

// Get the primary icon for average display
$primary_icon = $display_icons[$levels] ?? '⭐';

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
            '<img src="%s" alt="" class="yayrev-rating-summary__icon-image" />',
            esc_url($icon)
        );
    }

    return esc_html($icon);
};
?>

<div class="yayrev-rating-summary" data-product-id="<?php echo esc_attr($product_id); ?>">
    <!-- Average Score Section -->
    <div class="yayrev-rating-summary__average">
        <div class="yayrev-rating-summary__score-wrapper">
            <span class="yayrev-rating-summary__score"><?php echo esc_html(number_format($average, 1)); ?></span>
            <div class="yayrev-rating-summary__stars yayrev-rating-summary__stars--<?php echo esc_attr($display_mode); ?>">
                <?php
                // Show filled icons based on average rating
                $rounded_rating = (int) round($average);
                $display_level = $levels === 5 ? $rounded_rating : ceil($rounded_rating * $levels / 5);
                $display_level = max(1, min($levels, $display_level));

                if ($display_mode === 'single') {
                    // Single mode: show only the icon matching the average
                    $icon = $display_icons[$display_level] ?? '⭐';
                    printf(
                        '<span class="yayrev-rating-summary__star yayrev-rating-summary__star--filled">%s</span>',
                        $render_icon_markup($icon)
                    );
                } else {
                    // Progressive mode: show all icons with filled/partial/empty states
                    for ($i = 1; $i <= $levels; $i++) {
                        $fill_percent = $fill_percentages[$i] ?? 0;
                        $icon = $display_icons[$i] ?? '⭐';
                        $icon_markup = $render_icon_markup($icon);

                        if ($fill_percent === 100) {
                            // Fully filled
                            printf(
                                '<span class="yayrev-rating-summary__star yayrev-rating-summary__star--filled">%s</span>',
                                $icon_markup
                            );
                        } elseif ($fill_percent > 0) {
                            // Partial fill - use CSS clip technique
                            printf(
                                '<span class="yayrev-rating-summary__star yayrev-rating-summary__star--partial">
                                    <span class="yayrev-star-base">%s</span>
                                    <span class="yayrev-star-fill" style="width: %d%%;">%s</span>
                                </span>',
                                $icon_markup,
                                $fill_percent,
                                $icon_markup
                            );
                        } else {
                            // Empty
                            printf(
                                '<span class="yayrev-rating-summary__star yayrev-rating-summary__star--empty">%s</span>',
                                $icon_markup
                            );
                        }
                    }
                }
                ?>
            </div>
        </div>
        <span class="yayrev-rating-summary__count">
            <?php
            printf(
                esc_html(_n('Based on %s review', 'Based on %s reviews', $total, 'yay-customer-reviews-woocommerce')),
                number_format_i18n($total)
            );
            ?>
        </span>
    </div>

    <!-- Rating Bars Section -->
    <div class="yayrev-rating-summary__bars" role="group" aria-label="<?php esc_attr_e('Rating distribution', 'yay-customer-reviews-woocommerce'); ?>">
        <?php
        // Display bars from highest to lowest
        $levels_array = range($levels, 1);
        $bar_tag = $filter_enabled ? 'button' : 'div';
        foreach ($levels_array as $level) :
            $count = $distribution[$level] ?? 0;
            $percentage = $percentages[$level] ?? 0;
            $icon = $display_icons[$level] ?? '⭐';

            // Check if this level is currently filtered
            $is_active = $current_filter === $level;

            // ARIA label for accessibility
            $aria_label = sprintf(
                __('Filter by %d-star reviews (%d reviews)', 'yay-customer-reviews-woocommerce'),
                $level,
                $count
            );
        ?>
            <<?php echo $bar_tag; ?>
                class="yayrev-rating-bar <?php echo $is_active ? 'yayrev-rating-bar--active' : ''; ?> <?php echo $count === 0 ? 'yayrev-rating-bar--empty' : ''; ?>"
                <?php if ($filter_enabled && $count > 0) : ?>
                    data-level="<?php echo esc_attr($level); ?>"
                    data-levels="<?php echo esc_attr($levels); ?>"
                    type="button"
                    aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
                    aria-label="<?php echo esc_attr($aria_label); ?>"
                <?php endif; ?>
            >
                <span class="yayrev-rating-bar__label">
                    <span class="yayrev-rating-bar__number"><?php echo esc_html($level); ?></span>
                    <span class="yayrev-rating-bar__icon"><?php echo $render_icon_markup($icon); ?></span>
                </span>
                <div class="yayrev-rating-bar__track">
                    <div class="yayrev-rating-bar__fill" style="width: <?php echo esc_attr($percentage); ?>%"></div>
                </div>
                <span class="yayrev-rating-bar__count"><?php echo esc_html(number_format_i18n($count)); ?></span>
            </<?php echo $bar_tag; ?>>
        <?php endforeach; ?>
    </div>

    <?php if ($show_recommendation && $total > 0) : ?>
    <!-- Recommendation Section -->
    <div class="yayrev-rating-summary__recommend">
        <span class="yayrev-rating-summary__recommend-pct"><?php echo esc_html($recommendation_pct); ?>%</span>
        <span class="yayrev-rating-summary__recommend-text"><?php esc_html_e('of customers recommend the product', 'yay-customer-reviews-woocommerce'); ?></span>
    </div>
    <?php endif; ?>
</div>
