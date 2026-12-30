<?php
/**
 * All Reviews Shortcode - Displays reviews from all products
 *
 * @package YayReviews
 */

namespace YayRev\Shortcodes;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\MediaService;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\WidgetReviewService;
use YayRev\Support\RatingFilter;

defined('ABSPATH') || exit;

/**
 * AllReviewsShortcode class
 */
class AllReviewsShortcode {
    /**
     * Settings repository
     *
     * @var SettingsInterface
     */
    private SettingsInterface $settings;

    /**
     * Widget review service
     *
     * @var WidgetReviewService
     */
    private WidgetReviewService $review_service;

    /**
     * Media service
     *
     * @var MediaService
     */
    private MediaService $media_service;

    /**
     * Default shortcode attributes
     */
    private const DEFAULTS = [
        'per_page'        => 10,
        'min_rating'      => 0,
        'show_filters'    => 'true',
        'show_search'     => 'true',
        'filter_rating'   => 'true',
        'filter_rating_mode' => 'min', // shopper's rating filter: 'min' = N+ (yayrev_rating), 'exact' = exactly N (yayrev_stars)
        'filter_verified' => 'true',
        'filter_media'    => 'true',
        'filter_product'  => 'true',
        'sort_default'    => 'date',
        'layout'          => 'list',
        'show_product'    => 'true',
        'show_author'     => 'true',
        'show_date'       => 'true',
        'show_verified'   => 'true',
        'show_badges'     => 'true',
        'show_media'      => 'true',
        'show_media_wall' => 'false',
        'show_topics'     => 'true',
        'show_replies'    => 'true',
        ];

    /**
     * Constructor
     *
     * @param SettingsInterface $settings Settings repository
     * @param WidgetReviewService $review_service Widget review service
     * @param MediaService $media_service Media service
     */
    public function __construct(
        SettingsInterface $settings,
        WidgetReviewService $review_service,
        MediaService $media_service
    ) {
        $this->settings = $settings;
        $this->review_service = $review_service;
        $this->media_service = $media_service;
    }

    /**
     * Render the shortcode
     *
     * @param array $atts Shortcode attributes
     * @return string
     */
    public function render(array $atts = []): string {
        /** @var ReviewAccessService $review_access */
        $review_access = yayrev_container()->get(ReviewAccessService::class);
        if (!$review_access->can_view_product_reviews()) {
            return $review_access->render_login_gate();
        }

        $atts = shortcode_atts(self::DEFAULTS, $atts, 'yayrev_all_reviews');
        $atts = $this->normalize_atts($atts);

        // Get URL filter state (for server-side rendering)
        $url_filters = $this->get_url_filters($atts);

        // Merge URL filters into atts for template use
        $atts['current_filters'] = $url_filters;

        // Enqueue assets with initial state
        $this->enqueue_assets($atts, $url_filters);

        // Determine effective filter values (URL params override shortcode defaults)
        $effective_min_rating = 0;
        $effective_rating     = $url_filters['rating'];

        $effective_sort = $url_filters['sort'] ?: $atts['sort_default'];

        // Get reviews with URL filters applied
        $result = $this->review_service->get_all_reviews([
            'min_rating'  => $effective_min_rating,
            'rating'      => $effective_rating,
            'product_id'  => $url_filters['product_id'],
            'verified'    => $url_filters['verified'],
            'has_media'   => $url_filters['has_media'],
            'search'      => $url_filters['search'],
            'per_page'    => $atts['per_page'],
            'page'        => $url_filters['page'],
            'orderby'     => $this->get_orderby($effective_sort),
            'order'       => 'DESC',
            'sort'        => $effective_sort,
            'with_replies' => $atts['show_replies'],
        ]);

        // Media wall: cross-product photos/videos via the shared aggregation API
        // (product context with id 0 = all products), only when enabled + media is
        // on. Full pool (50) feeds the lightbox.
        $wall_data = ($atts['show_media_wall'] && $this->media_service->is_enabled())
            ? $this->media_service->get_aggregated_media('product', 0, [
                'limit'      => 50,
                'min_rating' => $effective_min_rating,
                'rating'     => $effective_rating,
            ])
            : ['media' => [], 'counts' => ['total' => 0, 'images' => 0, 'videos' => 0]];

        // Render template
        $output = yayrev_get_template_html('widgets/all-reviews/layout.php', [
            'atts'               => $atts,
            'reviews'            => $result['reviews'],
            'total'              => $result['total'],
            'pages'              => $result['pages'],
            'current_page'       => $url_filters['page'],
            'wall_media'         => $wall_data['media'],
            'wall_counts'        => $wall_data['counts'],
            'wall_preview_count' => (int) $this->settings->get('display.product_media_preview_count', 6),
        ]);

        return str_replace("\n", '', $output); // Disable auto-formatting by WordPress
    }

    /**
     * Get filter values from URL parameters
     *
     * @param array $atts Shortcode attributes for defaults
     * @return array
     */
    private function get_url_filters(array $atts): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['yayrev_page']) ? absint($_GET['yayrev_page']) : 1;
        $min_rating = isset($_GET['yayrev_rating']) ? absint($_GET['yayrev_rating']) : 0;
        $rating = isset($_GET['yayrev_stars']) ? absint($_GET['yayrev_stars']) : 0;
        $product_id = isset($_GET['yayrev_product']) ? absint($_GET['yayrev_product']) : null;
        $verified = isset($_GET['yayrev_verified']) ? true : null;
        $has_media = isset($_GET['yayrev_media']) ? true : null;
        $search = isset($_GET['yayrev_search']) ? sanitize_text_field(wp_unslash($_GET['yayrev_search'])) : '';
        $sort = isset($_GET['yayrev_sort']) ? sanitize_text_field(wp_unslash($_GET['yayrev_sort'])) : '';
        // phpcs:enable

        // Validate values
        $page = max(1, $page);
        $min_rating = max(0, min(5, $min_rating));
        // The filter offers only 3+, 4+ and 5; an old 1+ or 2+ link reads as 3+.
        if ($min_rating > 0 && $min_rating < 3) {
            $min_rating = 3;
        }
        // The shopper's rating filter reads one param: yayrev_stars when it matches exactly,
        // yayrev_rating otherwise.
        if ($atts['filter_rating_mode'] === RatingFilter::MODE_EXACT) {
            $min_rating = 0;
            $rating     = max(0, min(5, $rating));
        } else {
            $rating = 0;
        }

        $valid_sorts = ['date', 'rating', 'helpful'];
        if (!in_array($sort, $valid_sorts, true)) {
            $sort = '';
        }

        return [
            'page'       => $page,
            'min_rating' => $min_rating,
            'rating'     => $rating,
            'product_id' => $product_id,
            'verified'   => $verified,
            'has_media'  => $has_media,
            'search'     => $search,
            'sort'       => $sort,
        ];
    }

    /**
     * Normalize shortcode attributes
     *
     * @param array $atts Attributes
     * @return array
     */
    private function normalize_atts(array $atts): array {
        // Convert string booleans to actual booleans
        $bool_keys = [
            'show_filters',
            'show_search',
            'filter_rating',
            'filter_verified',
            'filter_media',
            'filter_product',
            'show_product',
            'show_author',
            'show_date',
            'show_verified',
            'show_badges',
            'show_media',
            'show_media_wall',
            'show_topics',
            'show_replies',
        ];
        foreach ($bool_keys as $key) {
            $atts[$key] = filter_var($atts[$key], FILTER_VALIDATE_BOOLEAN);
        }

        // Sanitize integers
        $atts['per_page'] = absint($atts['per_page']) ?: 10;
        $atts['min_rating'] = max(0, min(5, absint($atts['min_rating'])));
        $atts['filter_rating_mode'] = RatingFilter::normalize_mode($atts['filter_rating_mode']);

        // Sanitize sort
        $valid_sorts = ['date', 'rating', 'helpful'];
        if (!in_array($atts['sort_default'], $valid_sorts, true)) {
            $atts['sort_default'] = 'date';
        }

        // Sanitize layout
        $valid_layouts = ['list', 'grid'];
        if (!in_array($atts['layout'], $valid_layouts, true)) {
            $atts['layout'] = 'list';
        }

        return $atts;
    }

    /**
     * Get orderby value from sort key
     *
     * @param string $sort Sort key
     * @return string
     */
    private function get_orderby(string $sort): string {
        switch ($sort) {
            case 'rating':
            case 'helpful':
                return 'meta_value_num';
            default:
                return 'comment_date_gmt';
        }
    }

    /**
     * Enqueue widget assets
     *
     * @param array $atts Shortcode attributes
     * @param array $url_filters URL filter state
     */
    private function enqueue_assets(array $atts, array $url_filters = []): void {
        // Ensure woocommerce-general is registered (contains rating icon styles)
        if (!wp_style_is('woocommerce-general', 'registered')) {
            wp_register_style('woocommerce-general', false, [], YAYREV_VERSION);
        }
        wp_enqueue_style('woocommerce-general');

        // Trigger RatingDisplayHooks to add inline rating styles
        do_action('yayrev_enqueue_rating_styles');

        // Trigger ReviewItemTopicsHooks (premium) to enqueue "Topics in this review" styles
        if ($atts['show_topics']) {
            do_action('yayrev_enqueue_review_topics_styles');
        }

        // Store reply card styles (markup: review-display/store-reply.php)
        if ($atts['show_replies']) {
            wp_enqueue_style(
                'yayrev-review-actions',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/review-actions.css',
                [],
                YAYREV_VERSION
            );
        }

        // Media gallery assets (only if media is enabled)
        $media_enabled = $this->media_service->is_enabled();
        $widget_js_deps = ['jquery'];

        if ($media_enabled) {
            // Review display CSS (for media thumbnails)
            wp_enqueue_style(
                'yayrev-review-display',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/review-display.css',
                [],
                YAYREV_VERSION
            );

            // Media gallery lightbox CSS
            wp_enqueue_style(
                'yayrev-media-gallery',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/media-gallery.css',
                ['yayrev-review-display'],
                YAYREV_VERSION
            );

            // Media gallery lightbox JS
            wp_enqueue_script(
                'yayrev-media-gallery',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/media-gallery.js',
                ['jquery', 'yayrev-rating-render', 'yayrev-avatar-render'],
                YAYREV_VERSION,
                true
            );

            // Video thumbnail extraction (browser-based)
            wp_enqueue_script(
                'yayrev-video-thumbnail',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/video-thumbnail.js',
                ['jquery', 'yayrev-media-gallery'],
                YAYREV_VERSION,
                true
            );

            // Localize shared media gallery lightbox data (single source)
            yayrev_localize_gallery('yayrev-media-gallery');

            $widget_js_deps[] = 'yayrev-media-gallery';
        }

        // CSS - depends on woocommerce-general for rating icon styles
        wp_enqueue_style(
            'yayrev-widget-all-reviews',
            YAYREV_PLUGIN_URL . 'assets/css/widgets/all-reviews.css',
            $media_enabled ? ['woocommerce-general', 'yayrev-media-gallery', 'yayrev-empty-state'] : ['woocommerce-general', 'yayrev-empty-state'],
            YAYREV_VERSION
        );

        // JS
        wp_enqueue_script(
            'yayrev-widget-all-reviews',
            YAYREV_PLUGIN_URL . 'assets/js/widgets/all-reviews.js',
            $widget_js_deps,
            YAYREV_VERSION,
            true
        );

        // Localize script
        wp_localize_script('yayrev-widget-all-reviews', 'yayrevWidgetConfig', [
            'ajaxUrl'      => rest_url('yayrev/v1/widgets/all-reviews/filter'),
            'nonce'        => wp_create_nonce('wp_rest'),
            'config'       => $atts,
            'initialState' => $url_filters, // Server-rendered state - no need for initial AJAX
            'i18n'         => [
                'loading'        => __('Loading...', 'yay-customer-reviews-woocommerce'),
                'noResults'      => __('No reviews found', 'yay-customer-reviews-woocommerce'),
                'error'          => __('Error loading reviews', 'yay-customer-reviews-woocommerce'),
                'retry'          => __('Retry', 'yay-customer-reviews-woocommerce'),
                'searchProducts' => __('Search products...', 'yay-customer-reviews-woocommerce'),
                'typeToSearch'   => __('Type at least 2 characters...', 'yay-customer-reviews-woocommerce'),
                'searching'      => __('Searching...', 'yay-customer-reviews-woocommerce'),
                'noProducts'     => __('No products found', 'yay-customer-reviews-woocommerce'),
                'searchError'    => __('Search failed', 'yay-customer-reviews-woocommerce'),
            ],
        ]);
    }
}
