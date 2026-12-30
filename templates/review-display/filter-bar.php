<?php
/**
 * Review Filter Bar Template
 *
 * Amazon-style filter bar with dropdowns and checkboxes; the panel is open at every width.
 * Renders filter groups conditionally based on admin settings.
 *
 * @var int   $product_id       Product ID
 * @var array $summary          Rating summary data
 * @var array $current          Current filter state
 * @var array $filter_settings  Enabled filter criteria from settings
 * @var string $default_sort    Sort the list loads in when the URL names none
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$default_sort = $default_sort ?? 'recent';

$current = $current ?? [
    'ratings' => [],
    'content_length' => '',
    'time_period' => '',
    'verified_only' => false,
    'has_media' => false,
    'has_reply' => false,
    'sort_by' => 'recent',
];

// Filter settings with defaults (all enabled)
$filter_settings = $filter_settings ?? [
    'sort_by' => true,
    'time_period' => true,
    'content_length' => true,
    'verified_only' => true,
    'has_media' => true,
    'has_reply' => true,
    ];

// Check if any boolean filter is enabled
$has_boolean_filters = $filter_settings['verified_only'] || $filter_settings['has_media'] || $filter_settings['has_reply']
    ;

$sort_options = [
    'recent' => __('Most recent', 'yay-customer-reviews-woocommerce'),
    'highest' => __('Highest rated', 'yay-customer-reviews-woocommerce'),
    'lowest' => __('Lowest rated', 'yay-customer-reviews-woocommerce'),
];

// Show "Most Helpful" only when helpful voting is enabled
if (yayrev_get_setting('reviews.helpful_voting.enabled', true)) {
    // Insert after 'recent' to keep logical ordering
    $sort_options = array_slice($sort_options, 0, 1, true)
        + ['helpful' => __('Most helpful', 'yay-customer-reviews-woocommerce')]
        + array_slice($sort_options, 1, null, true);
}

$time_options = [
    '' => __('All time', 'yay-customer-reviews-woocommerce'),
    'month' => __('Past month', 'yay-customer-reviews-woocommerce'),
    '6months' => __('Past 6 months', 'yay-customer-reviews-woocommerce'),
    'year' => __('Past year', 'yay-customer-reviews-woocommerce'),
];

$length_options = [
    '' => __('Any length', 'yay-customer-reviews-woocommerce'),
    'brief' => __('Brief (<25 words)', 'yay-customer-reviews-woocommerce'),
    'detailed' => __('Detailed (>75 words)', 'yay-customer-reviews-woocommerce'),
];

$has_active = !empty($current['ratings']) ||
              !empty($current['content_length']) ||
              !empty($current['time_period']) ||
              $current['verified_only'] ||
              $current['has_media'] ||
              $current['has_reply'] ||
              $current['sort_by'] !== $default_sort;
?>

<div class="yayrev-filter-bar" role="search" aria-label="<?php esc_attr_e('Filter reviews', 'yay-customer-reviews-woocommerce'); ?>">
    <!-- Filter Panel -->
    <div id="yayrev-filter-panel" class="yayrev-filter-panel">
        <div class="yayrev-filter-selects">
            <?php if ($filter_settings['sort_by']): ?>
            <!-- Sort Dropdown --> 
            <div class="yayrev-filter-group yayrev-filter-sort">
                <label for="yayrev-sort" class="yayrev-filter-label">
                    <?php esc_html_e('Sort by', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-sort" class="yayrev-filter-select" data-filter="sort_by">
                    <?php foreach ($sort_options as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($current['sort_by'], $value); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if ($filter_settings['time_period']): ?>
            <!-- Time Period Dropdown -->
            <div class="yayrev-filter-group yayrev-filter-time">
                <label for="yayrev-time" class="yayrev-filter-label">
                    <?php esc_html_e('Time', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-time" class="yayrev-filter-select" data-filter="time_period">
                    <?php foreach ($time_options as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($current['time_period'], $value); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if ($filter_settings['content_length']): ?>
            <!-- Content Length Dropdown -->
            <div class="yayrev-filter-group yayrev-filter-length">
                <label for="yayrev-length" class="yayrev-filter-label">
                    <?php esc_html_e('Length', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-length" class="yayrev-filter-select" data-filter="content_length">
                    <?php foreach ($length_options as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($current['content_length'], $value); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($has_boolean_filters): ?>
        <!-- Boolean Filters -->
        <div class="yayrev-filter-group yayrev-filter-toggles">
            <span class="yayrev-filter-label">
                <?php esc_html_e('Show only', 'yay-customer-reviews-woocommerce'); ?>
            </span>
            <div class="yayrev-filter-checkboxes">
                <?php if ($filter_settings['verified_only']): ?>
                <label class="yayrev-filter-checkbox">
                    <input type="checkbox"
                           data-filter="verified_only"
                           <?php checked($current['verified_only']); ?>>
                    <span><?php esc_html_e('Verified purchase', 'yay-customer-reviews-woocommerce'); ?></span>
                </label>
                <?php endif; ?>
                <?php if ($filter_settings['has_media']): ?>
                <label class="yayrev-filter-checkbox">
                    <input type="checkbox"
                           data-filter="has_media"
                           <?php checked($current['has_media']); ?>>
                    <span><?php esc_html_e('With photos/videos', 'yay-customer-reviews-woocommerce'); ?></span>
                </label>
                <?php endif; ?>
                <?php if ($filter_settings['has_reply']): ?>
                <label class="yayrev-filter-checkbox">
                    <input type="checkbox"
                           data-filter="has_reply"
                           <?php checked($current['has_reply']); ?>>
                    <span><?php esc_html_e('With store reply', 'yay-customer-reviews-woocommerce'); ?></span>
                </label>
                <?php endif; ?>
                <?php ?>
            </div>
        </div>
        <?php endif; ?>

        <?php
        /**
         * Fires inside the filter panel, after the "Show only" checkboxes.
         * Review Topics puts its "What customers mention" chips here.
         *
         * @param int $product_id The product whose reviews are filtered.
         */
        do_action('yayrev_filter_bar_after_toggles', $product_id ?? 0);
        ?>

        <!-- Clear All: review-filters.js shows the whole row only while a filter is active -->
        <div class="yayrev-filter-group yayrev-filter-actions" <?php echo $has_active ? '' : 'style="display:none"'; ?>>
            <button type="button" class="yayrev-clear-all">
                <?php esc_html_e('Clear all filters', 'yay-customer-reviews-woocommerce'); ?>
            </button>
        </div>
    </div>

    <!-- Live Region for Screen Readers -->
    <div class="yayrev-filter-live-region screen-reader-text" aria-live="polite" aria-atomic="true"></div>
</div>
