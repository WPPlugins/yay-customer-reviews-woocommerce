<?php
/**
 * Happy Customers Widget - Tabs + Toolbar
 *
 * Tab row (All / Product reviews / Store reviews with counts) with a right-aligned
 * toolbar: expandable search + sort select. Rating filtering is owned by the
 * distribution bars in summary.php.
 *
 * @var array      $atts        Shortcode attributes (includes current_filters)
 * @var array|null $type_counts Per-type counts under active filters (null when unavailable)
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$filters        = $atts['current_filters'] ?? [];
$default_type   = $atts['review_types'] === 'all' ? 'product' : $atts['review_types'];
$current_type   = $filters['type'] ?: $default_type;
$current_sort   = $filters['sort'] ?: $atts['sort_default'];
$current_search = $filters['search'] ?? '';
$show_tabs      = $atts['review_types'] === 'all';

$tabs = [
    'product' => __('Product reviews', 'yay-customer-reviews-woocommerce'),
    'store'   => __('Store reviews', 'yay-customer-reviews-woocommerce'),
];
$tab_counts = [
    'product' => $type_counts ? (int) $type_counts['product'] : null,
    'store'   => $type_counts ? (int) $type_counts['store'] : null,
];
?>

<div class="yayrev-hc__toolbar-row yayrev-widget__filters">
    <?php if ($show_tabs) : ?>
        <div class="yayrev-hc__tabs" role="tablist" aria-label="<?php esc_attr_e('Review type', 'yay-customer-reviews-woocommerce'); ?>">
            <?php foreach ($tabs as $type => $label) : ?>
                <button type="button"
                        class="yayrev-hc__tab<?php echo $current_type === $type ? ' yayrev-hc__tab--active' : ''; ?>"
                        data-type="<?php echo esc_attr($type); ?>"
                        role="tab"
                        aria-selected="<?php echo $current_type === $type ? 'true' : 'false'; ?>">
                    <span class="yayrev-hc__tab-label"><?php echo esc_html($label); ?></span>
                    <span class="yayrev-hc__tab-count"<?php echo null === $tab_counts[$type] ? ' hidden' : ''; ?>>(<?php echo esc_html(number_format_i18n((int) $tab_counts[$type])); ?>)</span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="yayrev-hc__toolbar">
        <?php if ($atts['show_search']) : ?>
            <div class="yayrev-hc__search<?php echo '' !== $current_search ? ' yayrev-hc__search--open' : ''; ?>">
                <button type="button"
                        class="yayrev-hc__search-toggle"
                        aria-expanded="<?php echo '' !== $current_search ? 'true' : 'false'; ?>"
                        aria-label="<?php esc_attr_e('Search reviews', 'yay-customer-reviews-woocommerce'); ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="M21 21l-4.35-4.35"></path>
                    </svg>
                </button>
                <label for="yayrev-hc-search" class="screen-reader-text">
                    <?php esc_html_e('Search reviews', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <input type="text"
                       id="yayrev-hc-search"
                       class="yayrev-hc__search-input yayrev-widget__search-input"
                       placeholder="<?php esc_attr_e('Search reviews...', 'yay-customer-reviews-woocommerce'); ?>"
                       value="<?php echo esc_attr($current_search); ?>"
                       minlength="3">
            </div>
        <?php endif; ?>

        <div class="yayrev-hc__sort">
            <label for="yayrev-hc-sort" class="screen-reader-text">
                <?php esc_html_e('Sort by', 'yay-customer-reviews-woocommerce'); ?>
            </label>
            <select id="yayrev-hc-sort" class="yayrev-hc__select yayrev-widget__select">
                <option value="date" <?php selected($current_sort, 'date'); ?>><?php esc_html_e('Most recent', 'yay-customer-reviews-woocommerce'); ?></option>
                <option value="rating" <?php selected($current_sort, 'rating'); ?>><?php esc_html_e('Highest rated', 'yay-customer-reviews-woocommerce'); ?></option>
                <option value="pictures_first" <?php selected($current_sort, 'pictures_first'); ?>><?php esc_html_e('Pictures first', 'yay-customer-reviews-woocommerce'); ?></option>
                <?php if ($current_sort === 'helpful') : // legacy sort_default="helpful" keeps working ?>
                    <option value="helpful" selected><?php esc_html_e('Most helpful', 'yay-customer-reviews-woocommerce'); ?></option>
                <?php endif; ?>
            </select>
        </div>
    </div>
</div>
