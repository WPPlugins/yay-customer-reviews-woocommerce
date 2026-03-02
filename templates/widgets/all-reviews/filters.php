<?php
/**
 * All Reviews Widget - Filter Bar
 *
 * @var array $atts Shortcode attributes
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

// Get current filter state from URL params (set by shortcode)
$filters = $atts['current_filters'] ?? [];
$current_search = $filters['search'] ?? '';
$shortcode_min_rating = 0;
$current_rating = max($shortcode_min_rating, min(5, $filters['min_rating'] ?? 0));
$current_verified = !empty($filters['verified']);
$current_media = !empty($filters['has_media']);
$current_sort = $filters['sort'] ?: $atts['sort_default'];
?>

<div class="yayrev-widget__filters">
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

        <?php if ($atts['filter_rating']) : ?>
            <div class="yayrev-widget__filter yayrev-widget__filter--rating">
                <label for="yayrev-rating" class="screen-reader-text">
                    <?php esc_html_e('Filter by rating', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-rating" class="yayrev-widget__select">
                    <?php if ( $shortcode_min_rating < 5 ) :  ?>
                        <option value="<?php echo esc_attr( $shortcode_min_rating ); ?>"><?php esc_html_e('All ratings', 'yay-customer-reviews-woocommerce'); ?></option>
                    <?php endif; ?>
                    <?php if ( $shortcode_min_rating <= 5 ) : ?>
                        <option <?php selected($current_rating, 5); ?> value="5">&#9733;&#9733;&#9733;&#9733;&#9733; (5)</option>
                    <?php endif; ?>
                    <?php if ( $shortcode_min_rating <= 4 ) : ?>
                        <option <?php selected($current_rating, 4); ?> value="4">&#9733;&#9733;&#9733;&#9733;&#9734; (4+)</option>
                    <?php endif; ?>
                    <?php if ( $shortcode_min_rating <= 3 ) : ?>
                        <option <?php selected($current_rating, 3); ?> value="3">&#9733;&#9733;&#9733;&#9734;&#9734; (3+)</option>
                    <?php endif; ?>
                    <?php if ( $shortcode_min_rating <= 2 ) : ?>
                        <option <?php selected($current_rating, 2); ?> value="2">&#9733;&#9733;&#9734;&#9734;&#9734; (2+)</option>
                    <?php endif; ?>
                    <?php if ( $shortcode_min_rating <= 1 ) : ?>
                        <option <?php selected($current_rating, 1); ?> value="1">&#9733;&#9734;&#9734;&#9734;&#9734; (1+)</option>
                    <?php endif; ?>
                </select>
            </div>
        <?php endif; ?>
    </div>

    <div class="yayrev-widget__filters-row yayrev-widget__filters-row--secondary">
        <?php if ($atts['filter_verified']) : ?>
            <label class="yayrev-widget__checkbox">
                <input type="checkbox" id="yayrev-verified" class="yayrev-widget__checkbox-input" <?php checked($current_verified); ?>>
                <span class="yayrev-widget__checkbox-label">
                    <?php esc_html_e('Verified only', 'yay-customer-reviews-woocommerce'); ?>
                </span>
            </label>
        <?php endif; ?>

        <?php if ($atts['filter_media']) : ?>
            <label class="yayrev-widget__checkbox">
                <input type="checkbox" id="yayrev-media" class="yayrev-widget__checkbox-input" <?php checked($current_media); ?>>
                <span class="yayrev-widget__checkbox-label">
                    <?php esc_html_e('With photos/videos', 'yay-customer-reviews-woocommerce'); ?>
                </span>
            </label>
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
