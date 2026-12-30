<?php
/**
 * All Reviews Widget - Filter Bar
 *
 * @var array $atts Shortcode attributes. Reads min_rating, filter_rating,
 *                   filter_rating_mode ('min'|'exact': the shopper's choice means
 *                   N+ or exactly N) and current_filters among others.
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

// Get current filter state from URL params (set by shortcode)
$filters = $atts['current_filters'] ?? [];
$current_search = $filters['search'] ?? '';
$shortcode_min_rating = 0;
$current_rating = max($shortcode_min_rating, min(5, $filters['min_rating'] ?? 0));
$filter_rating_exact = ($atts['filter_rating_mode'] ?? 'min') === 'exact';
$current_exact_rating = (int) ($filters['rating'] ?? 0);
$current_verified = !empty($filters['verified']);
$current_media = !empty($filters['has_media']);
$current_sort = $filters['sort'] ?: $atts['sort_default'];

// Rating choices, shared by the select (mobile) and the buttons (desktop).
// "All ratings" is a select option only; on desktop it is "no button pressed".
$rating_options = [];
$rating_all_value = '';
if ($filter_rating_exact) {
    if ($shortcode_min_rating < 5) {
        $rating_all_value = '0';
    }
    for ($level = 5; $level >= max(1, $shortcode_min_rating); $level--) {
        $rating_options[] = [
            'value'        => (string) $level,
            'selected'     => $current_exact_rating === $level,
            'select_label' => str_repeat('&#9733;', $level) . str_repeat('&#9734;', 5 - $level) . ' (' . (int) $level . ')',
            'button_label' => number_format_i18n($level),
            /* translators: %d: star rating */
            'aria_label'   => sprintf(_n('%d star', '%d stars', $level, 'yay-customer-reviews-woocommerce'), $level),
            'is_all'       => false,
        ];
    }
} else {
    if ($shortcode_min_rating < 5) {
        $rating_all_value = (string) $shortcode_min_rating;
    }
    foreach ([5, 4, 3] as $level) {
        if ($shortcode_min_rating > $level) {
            continue;
        }
        $rating_options[] = [
            'value'        => (string) $level,
            'selected'     => (int) $current_rating === $level,
            'select_label' => str_repeat('&#9733;', $level) . str_repeat('&#9734;', 5 - $level) . ' (' . (int) $level . (5 === $level ? '' : '+') . ')',
            'button_label' => 5 === $level
                ? number_format_i18n($level)
                /* translators: %s: minimum star rating, e.g. "4" */
                : sprintf(__('%s+', 'yay-customer-reviews-woocommerce'), number_format_i18n($level)),
            'aria_label'   => 5 === $level
                ? __('5 stars', 'yay-customer-reviews-woocommerce')
                /* translators: %d: minimum star rating */
                : sprintf(__('%d stars & up', 'yay-customer-reviews-woocommerce'), $level),
            'is_all'       => false,
        ];
    }
}
if ('' !== $rating_all_value) {
    array_unshift($rating_options, [
        'value'        => $rating_all_value,
        'selected'     => false,
        'select_label' => esc_html__('All ratings', 'yay-customer-reviews-woocommerce'),
        'button_label' => '',
        'aria_label'   => '',
        'is_all'       => true,
    ]);
}
?>

<div class="yayrev-widget__filters">
    <?php if ($atts['show_search'] || $atts['filter_product']) : ?>
    <div class="yayrev-widget__filters-row">
        <?php if ($atts['show_search']) : ?>
            <div class="yayrev-widget__filter yayrev-widget__filter--search">
                <label for="yayrev-search" class="screen-reader-text">
                    <?php esc_html_e('Search reviews', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <input type="text"
                       id="yayrev-search"
                       class="yayrev-widget__search-input"
                       placeholder="<?php esc_attr_e('Search reviews...', 'yay-customer-reviews-woocommerce'); ?>"
                       value="<?php echo esc_attr($current_search); ?>"
                       minlength="3">
                <svg class="yayrev-widget__search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"></circle>
                    <path d="M21 21l-4.35-4.35"></path>
                </svg>
            </div>
        <?php endif; ?>

        <?php if ($atts['filter_product']) : ?>
            <div class="yayrev-widget__filter yayrev-widget__filter--product">
                <label for="yayrev-product" class="screen-reader-text">
                    <?php esc_html_e('Filter by product', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-product"
                        class="yayrev-widget__select yayrev-product-select"
                        data-placeholder="<?php esc_attr_e('All products', 'yay-customer-reviews-woocommerce'); ?>">
                    <option value=""><?php esc_html_e('All products', 'yay-customer-reviews-woocommerce'); ?></option>
                </select>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="yayrev-widget__filters-row yayrev-widget__filters-row--secondary">
        <?php if ($atts['filter_verified'] || $atts['filter_media'] || $atts['filter_rating']) : ?>
        <div class="yayrev-widget__filters-group">
            <?php if ($atts['filter_verified']) : ?>
                <button type="button"
                        id="yayrev-verified"
                        class="yayrev-widget__toggle"
                        aria-pressed="<?php echo $current_verified ? 'true' : 'false'; ?>">
                    <?php esc_html_e('Verified only', 'yay-customer-reviews-woocommerce'); ?>
                </button>
            <?php endif; ?>

            <?php if ($atts['filter_media']) : ?>
                <button type="button"
                        id="yayrev-media"
                        class="yayrev-widget__toggle"
                        aria-pressed="<?php echo $current_media ? 'true' : 'false'; ?>">
                    <?php esc_html_e('With photos/videos', 'yay-customer-reviews-woocommerce'); ?>
                </button>
            <?php endif; ?>

            <?php if ($atts['filter_rating']) : ?>
            <?php // Desktop rating control: buttons that drive #yayrev-rating (in the end group, shown on mobile). ?>
            <div class="yayrev-widget__rating-buttons"
                 role="group"
                 aria-label="<?php esc_attr_e('Filter by rating', 'yay-customer-reviews-woocommerce'); ?>"
                 data-all-value="<?php echo esc_attr($rating_all_value); ?>">
                <?php foreach ($rating_options as $option) : ?>
                    <?php if ($option['is_all']) { continue; } ?>
                    <button type="button"
                            class="yayrev-widget__toggle yayrev-widget__rating-btn"
                            data-value="<?php echo esc_attr($option['value']); ?>"
                            aria-pressed="<?php echo $option['selected'] ? 'true' : 'false'; ?>"
                            aria-label="<?php echo esc_attr($option['aria_label']); ?>">
                        <?php echo esc_html($option['button_label']); ?>
                        <span class="yayrev-widget__rating-btn-star" aria-hidden="true">&#9733;</span>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="yayrev-widget__filters-group yayrev-widget__filters-group--end">
            <?php if ($atts['filter_rating']) : ?>
                <div class="yayrev-widget__filter yayrev-widget__filter--rating">
                    <label for="yayrev-rating" class="screen-reader-text">
                        <?php esc_html_e('Filter by rating', 'yay-customer-reviews-woocommerce'); ?>
                    </label>
                    <?php // Mobile rating control, and the value the widget JS reads. ?>
                    <select id="yayrev-rating" class="yayrev-widget__select yayrev-widget__rating-select">
                        <?php foreach ($rating_options as $option) : ?>
                            <option value="<?php echo esc_attr($option['value']); ?>" <?php selected($option['selected']); ?>><?php echo $option['select_label']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static star entities and ints, or esc_html() output ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="yayrev-widget__filter yayrev-widget__filter--sort">
                <label for="yayrev-sort" class="screen-reader-text">
                    <?php esc_html_e('Sort by', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-sort" class="yayrev-widget__select">
                    <option value="date" <?php selected($current_sort, 'date'); ?>>
                        <?php esc_html_e('Most recent', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <option value="rating" <?php selected($current_sort, 'rating'); ?>>
                        <?php esc_html_e('Highest rated', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <?php ?>
                </select>
            </div>
        </div>
    </div>
</div>
