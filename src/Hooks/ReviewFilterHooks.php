<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\ReviewFilterService;
use YayRev\Http\Requests\ReviewFilterRequest;

defined('ABSPATH') || exit;

/**
 * ReviewFilterHooks - Enqueue assets for AJAX review filtering
 *
 * Handles script/style enqueuing and localization for the
 * frontend review filter manager. Also applies URL-based filters
 * on initial page load to avoid double queries.
 */
class ReviewFilterHooks {
    private SettingsInterface $settings;
    private ReviewFilterService $filter_service;

    public function __construct(SettingsInterface $settings, ReviewFilterService $filter_service) {
        $this->settings = $settings;
        $this->filter_service = $filter_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Apply URL filters early, before reviews are rendered
        add_action('template_redirect', [$this, 'apply_url_filters_on_product_page']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Apply URL-based filters on product page initial load
     * This avoids double queries when page loads with filter params
     */
    public function apply_url_filters_on_product_page(): void {
        if (!is_product()) {
            return;
        }

        $product = yayrev_get_current_product();
        if (!$product) {
            return;
        }

        $per_page = (int) $this->settings->get('general.reviews_per_page', 10);
        $this->filter_service->apply_url_filters($product->get_id(), $per_page);
    }

    /**
     * Enqueue filter manager assets on product pages
     */
    public function enqueue_assets(): void {
        if (!is_product()) {
            return;
        }

        $product = yayrev_get_current_product();
        if (!$product) {
            return;
        }

        // CSS (will be created in Phase 3)
        if (file_exists(YAYREV_PLUGIN_DIR . 'assets/css/frontend/review-filters.css')) {
            wp_enqueue_style(
                'yayrev-review-filters',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/review-filters.css',
                [],
                YAYREV_VERSION
            );
        }

        // JavaScript
        wp_enqueue_script(
            'yayrev-review-filters',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/review-filters.js',
            ['jquery'],
            YAYREV_VERSION,
            true
        );

        // Localize script with config data
        wp_localize_script('yayrev-review-filters', 'yayrevFilterManager', [
            'restUrl' => rest_url('yayrev/v1/reviews/filter'),
            'nonce' => wp_create_nonce('wp_rest'),
            'productId' => $product->get_id(),
            'perPage' => (int) $this->settings->get('general.reviews_per_page', 10),
            'debounceMs' => 300,
            // Skip initial AJAX if server already rendered filtered reviews
            'initialFiltersApplied' => $this->filter_service->has_active_url_filters(),
            'i18n' => [
                'loading' => __('Loading reviews...', 'yay-customer-reviews-woocommerce'),
                'error' => __('Error loading reviews. Please try again.', 'yay-customer-reviews-woocommerce'),
                'retry' => __('Try Again', 'yay-customer-reviews-woocommerce'),
                'noResults' => __('No reviews match your filters.', 'yay-customer-reviews-woocommerce'),
                'showingResults' => __('Showing %d reviews', 'yay-customer-reviews-woocommerce'),
                'showingFiltered' => __('Showing %d of %d reviews', 'yay-customer-reviews-woocommerce'),
                'clearAll' => __('Clear all filters', 'yay-customer-reviews-woocommerce'),
                'filterApplied' => __('%d filter applied', 'yay-customer-reviews-woocommerce'),
                'filtersApplied' => __('%d filters applied', 'yay-customer-reviews-woocommerce'),
            ],
            'selectors' => [
                'container' => '#reviews',
                'reviewsList' => '.commentlist',
                'pagination' => '.woocommerce-pagination',
                'filterBar' => '.yayrev-filter-bar',
                'liveRegion' => '.yayrev-filter-live-region',
            ],
        ]);
    }
}
