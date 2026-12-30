<?php
namespace YayRev\Hooks;

use YayRev\Services\MyAccountService;
use YayRev\Services\PurchaseQueryService;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\ReviewLimitService;
use YayRev\Support\MyAccountEndpoints;

defined('ABSPATH') || exit;

/**
 * MyAccountHooks - Adds Reviews tab to WooCommerce My Account
 */
class MyAccountHooks {
    private MyAccountService $service;
    private ReviewLimitService $limits;
    private PurchaseQueryService $purchases;

    public function __construct(MyAccountService $service, ReviewLimitService $limits, PurchaseQueryService $purchases) {
        $this->service   = $service;
        $this->limits    = $limits;
        $this->purchases = $purchases;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Register endpoint
        add_action('init', [$this, 'add_endpoint']);

        // Add query var
        add_filter('query_vars', [$this, 'add_query_vars']);

        // Let a real page win over the reviews endpoint when their paths collide
        add_filter('request', [$this, 'give_pages_precedence']);

        // Add menu item
        add_filter('woocommerce_account_menu_items', [$this, 'add_menu_item']);

        // Render content. WooCommerce derives both hook names from the endpoint
        // slug, so a merchant-renamed tab has to attach under its own slug.
        $reviews_slug = MyAccountEndpoints::slug(MyAccountEndpoints::REVIEWS);
        add_action('woocommerce_account_' . $reviews_slug . '_endpoint', [$this, 'render_content']);

        // Endpoint title (list vs. detail)
        add_filter('woocommerce_endpoint_' . $reviews_slug . '_title', [$this, 'get_reviews_endpoint_title'], 10, 2);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);


        // review button for each purchased item
        add_action('woocommerce_order_item_meta_end', [$this, 'render_order_item_review_button'], 20, 4);

        // Our "Log in" links point at this page; send the shopper back after login
        add_action('woocommerce_login_form_end', [$this, 'render_login_redirect_field']);

        }

    /**
     * My Account endpoint slugs this plugin registers with EP_PAGES.
     *
     * EP_PAGES rewrite rules match any request path ending in /{slug}, so
     * every slug returned here needs give_pages_precedence() to let a real
     * site page win when paths collide.
     */
    private function get_endpoint_slugs(): array {
        $slugs = [MyAccountEndpoints::slug(MyAccountEndpoints::REVIEWS)];

        return $slugs;
    }


    /**
     * Register the My Account endpoint
     */
    public function add_endpoint(): void {
        foreach ($this->get_endpoint_slugs() as $slug) {
            add_rewrite_endpoint($slug, EP_PAGES);
        }
    }

    /**
     * Add this plugin's endpoint slugs to query vars
     */
    public function add_query_vars(array $vars): array {
        return array_merge($vars, $this->get_endpoint_slugs());
    }

    /**
     * Give a real published page precedence over an EP_PAGES endpoint.
     *
     * Each endpoint in get_endpoint_slugs() is registered with EP_PAGES, whose
     * rewrite rule captures any request path ending in /{slug} (e.g. a site's
     * own child page /parent/reviews), parsing it as pagename=parent&reviews=''.
     * That hijacks the page. When the captured path is actually a real page,
     * restore it so WordPress renders the page. Account tab paths (e.g.
     * my-account/reviews, my-account/rewards) have no page there, so the
     * endpoint is left intact.
     */
    public function give_pages_precedence(array $query_vars): array {
        // Only relevant when one of our EP_PAGES rules captured this request.
        $slug = null;
        foreach ($this->get_endpoint_slugs() as $endpoint_slug) {
            if (array_key_exists($endpoint_slug, $query_vars)) {
                $slug = $endpoint_slug;
                break;
            }
        }

        if ($slug === null) {
            return $query_vars;
        }

        $path = trim((string) parse_url(
            isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '',
            PHP_URL_PATH
        ), '/');

        // Strip a subdirectory install prefix so get_page_by_path() sees a
        // site-relative path.
        $home_path = trim((string) parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path !== '' && strpos($path . '/', $home_path . '/') === 0) {
            $path = trim(substr($path, strlen($home_path)), '/');
        }

        if ($path === '') {
            return $query_vars;
        }

        // Scoped to the 'page' post type (get_page_by_path default); hierarchical
        // CPTs sharing a /.../{slug} path are out of scope.
        $page = get_page_by_path($path);
        if ($page instanceof \WP_Post && $page->post_status === 'publish') {
            unset($query_vars[$slug]);
            $query_vars['pagename'] = $path;
        }

        return $query_vars;
    }

    /**
     * Add menu item(s) after Orders
     */
    public function add_menu_item(array $items): array {
        // Keyed by slug, because WooCommerce builds each tab's URL from the key
        // (wc_get_account_menu_item_classes() / wc_get_account_endpoint_url()).
        // A hidden tab only loses its menu entry; its endpoint stays registered
        // (see MyAccountEndpoints::shows_in_menu()).
        $ours = [];
        if (MyAccountEndpoints::shows_in_menu(MyAccountEndpoints::REVIEWS)) {
            $ours[MyAccountEndpoints::slug(MyAccountEndpoints::REVIEWS)] =
                MyAccountEndpoints::label(MyAccountEndpoints::REVIEWS);
        }

        $new_items = [];

        foreach ($items as $key => $label) {
            $new_items[$key] = $label;

            // Insert after orders
            if ($key === 'orders') {
                $new_items += $ours;
            }
        }

        // Fallback if orders not found
        return $new_items + $ours;
    }

    /**
     * Parse a raw endpoint value into a positive integer ID.
     *
     * absint() alone is not safe here: absint('-1') returns 1 (it takes the
     * absolute value), which would silently treat a negative value as a valid
     * ID. Reject anything that isn't a plain positive-integer string instead.
     */
    private function parse_positive_int($value): ?int {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || !ctype_digit($value)) {
            return null;
        }

        $int = (int) $value;
        return $int > 0 ? $int : null;
    }

    /**
     * Render an "invalid record" notice matching WooCommerce's own
     * myaccount/view-order.php convention (WC_Shortcode_My_Account::view_order()).
     */
    private function render_invalid_record_notice(string $message): void {
        wc_print_notice(
            esc_html($message) . ' <a href="' . esc_url(wc_get_page_permalink('myaccount')) . '" class="wc-forward">' .
                esc_html__('My account', 'yay-customer-reviews-woocommerce') . '</a>',
            'error'
        );
    }

    /**
     * Render the reviews content (list, or detail when $value carries an ID)
     *
     * @param string $value Endpoint value from woocommerce_account_reviews_endpoint.
     */
    public function render_content($value = ''): void {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            $data = $this->service->get_customer_reviews(1, 10);

            wc_get_template(
                'my-account/reviews.php',
                [
                    'reviews' => $data['reviews'],
                    'total' => $data['total'],
                    'has_more' => $data['has_more'],
                    'current_page' => 1,
                ],
                '',
                YAYREV_PLUGIN_DIR . 'templates/'
            );
            return;
        }

        $review_id = $this->parse_positive_int($value);
        if ($review_id === null) {
            $this->render_invalid_record_notice(__('Invalid review.', 'yay-customer-reviews-woocommerce'));
            return;
        }

        // Ownership + status are folded into one check (MyAccountService::
        // is_customer_review()): another customer's review id, and a
        // nonexistent one, both hit the same notice below.
        if (!$this->service->is_customer_review($review_id)) {
            $this->render_invalid_record_notice(__('Invalid review.', 'yay-customer-reviews-woocommerce'));
            return;
        }

        wc_get_template(
            'my-account/review-detail.php',
            ['review_id' => $review_id],
            '',
            YAYREV_PLUGIN_DIR . 'templates/'
        );
    }

    /**
     * Endpoint title for the reviews tab: list vs. detail view.
     */
    public function get_reviews_endpoint_title($title, $endpoint) {
        global $wp;
        $slug = MyAccountEndpoints::slug(MyAccountEndpoints::REVIEWS);
        $value = isset($wp->query_vars[$slug]) ? trim((string) $wp->query_vars[$slug]) : '';

        if ($value !== '' && $this->parse_positive_int($value) !== null) {
            return __('Review details', 'yay-customer-reviews-woocommerce');
        }

        return MyAccountEndpoints::label(MyAccountEndpoints::REVIEWS);
    }

    /**
     * Enqueue assets on my account page
     */
    public function enqueue_assets(): void {
        if (!is_account_page()) {
            return;
        }

        global $wp_query;

        // Only load on reviews endpoint
        $slug = MyAccountEndpoints::slug(MyAccountEndpoints::REVIEWS);
        if (!isset($wp_query->query_vars[$slug])) {
            return;
        }

        $reviews_value = trim((string) $wp_query->query_vars[$slug]);
        if ($this->parse_positive_int($reviews_value) !== null) {
            $this->enqueue_review_detail_assets();
        }

        // Shared rating input component
        wp_enqueue_style(
            'yayrev-rating-input',
            YAYREV_PLUGIN_URL . 'assets/css/components/rating-input.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-rating-selector',
            YAYREV_PLUGIN_URL . 'assets/js/components/rating-selector.js',
            [],
            YAYREV_VERSION,
            true
        );

        // My Account reviews styles. The Reviews tab only shows a compact
        // "Rewarded" badge (styled here), not the full reward-badge
        // component, so it doesn't depend on reward-badge.css - that's
        // loaded separately by enqueue_rewards_assets() for the Rewards tab.
        wp_enqueue_style(
            'yayrev-my-account-reviews',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/my-account-reviews.css',
            ['yayrev-rating-input', 'yayrev-empty-state'],
            YAYREV_VERSION
        );

        // My Account reviews script (depends on rating selector)
        wp_enqueue_script(
            'yayrev-my-account-reviews',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/my-account-reviews.js',
            ['jquery', 'yayrev-rating-selector', 'yayrev-rating-render'],
            YAYREV_VERSION,
            true
        );

        wp_localize_script('yayrev-my-account-reviews', 'yayrevMyAccount', [
            'restUrl' => rest_url('yayrev/v1/my-account/reviews'),
            'reviewsApiUrl' => rest_url('yayrev/v1/reviews'),
            'nonce' => wp_create_nonce('wp_rest'),
            'i18n' => [
                'loading' => __('Loading...', 'yay-customer-reviews-woocommerce'),
                'loadMore' => __('Load More', 'yay-customer-reviews-woocommerce'),
                'noMoreReviews' => __('No more reviews', 'yay-customer-reviews-woocommerce'),
                'error' => __('Failed to load reviews', 'yay-customer-reviews-woocommerce'),
                'edit' => __('Edit', 'yay-customer-reviews-woocommerce'),
                'change' => __('Change', 'yay-customer-reviews-woocommerce'),
                'cancel' => __('Cancel', 'yay-customer-reviews-woocommerce'),
                'saveChanges' => __('Save Changes', 'yay-customer-reviews-woocommerce'),
                'saving' => __('Saving...', 'yay-customer-reviews-woocommerce'),
                'saved' => __('Review updated successfully', 'yay-customer-reviews-woocommerce'),
                'saveFailed' => __('Failed to save review', 'yay-customer-reviews-woocommerce'),
                'contentRequired' => __('Review content is required', 'yay-customer-reviews-woocommerce'),
                'rating' => __('Rating', 'yay-customer-reviews-woocommerce'),
                'review' => __('Review', 'yay-customer-reviews-woocommerce'),
                'published' => __('Published', 'yay-customer-reviews-woocommerce'),
                'pending' => __('Pending Approval', 'yay-customer-reviews-woocommerce'),
                'spam' => __('Spam', 'yay-customer-reviews-woocommerce'),
                'rewarded' => __('Rewarded', 'yay-customer-reviews-woocommerce'),
                'viewDetails' => __('View details', 'yay-customer-reviews-woocommerce'),
                'storeReply' => __('Store reply', 'yay-customer-reviews-woocommerce'),
                'latestStoreReply' => __('Latest store reply', 'yay-customer-reviews-woocommerce'),
                /* translators: %d: number of store replies */
                'viewAllReplies' => __('View all %d replies', 'yay-customer-reviews-woocommerce'),
                'replyFromStore' => __('Reply from the store', 'yay-customer-reviews-woocommerce'),
                'yourReview' => __('Your review', 'yay-customer-reviews-woocommerce'),
                'yourReply' => __('Your reply', 'yay-customer-reviews-woocommerce'),
                /* translators: %s: name of the reviewer being replied to */
                'replyTarget' => __('to %s\'s review', 'yay-customer-reviews-woocommerce'),
                'replyTargetOwn' => __('to your review', 'yay-customer-reviews-woocommerce'),
            ],
        ]);
    }

    /**
     * Assets for the review detail sub-view only (not the list): the single
     * review page's own stylesheet, reused as-is since the detail template
     * mirrors its markup/class names, plus media gallery assets when media is enabled.
     */
    private function enqueue_review_detail_assets(): void {
        wp_enqueue_style(
            'yayrev-single-review-page',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/single-review-page.css',
            [],
            YAYREV_VERSION
        );

        // Styles the shared store-reply cards (review-display/store-reply.php).
        wp_enqueue_style(
            'yayrev-review-actions',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-actions.css',
            ['yayrev-single-review-page'],
            YAYREV_VERSION
        );

        $media_service = yayrev_get_service('media');
        if (!$media_service || !$media_service->is_enabled()) {
            return;
        }

        wp_enqueue_style(
            'yayrev-review-display',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-display.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_style(
            'yayrev-media-gallery',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/media-gallery.css',
            ['yayrev-review-display'],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-media-gallery',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/media-gallery.js',
            ['jquery', 'yayrev-rating-render', 'yayrev-avatar-render'],
            YAYREV_VERSION,
            true
        );

        wp_enqueue_script(
            'yayrev-video-thumbnail',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/video-thumbnail.js',
            ['jquery', 'yayrev-media-gallery'],
            YAYREV_VERSION,
            true
        );

        yayrev_localize_gallery('yayrev-media-gallery');
    }

    /**
     * Register endpoint(s) and flush rewrite rules on plugin activation.
     *
     * Called from Activator::activate(). Activation runs before this plugin's
     * own `init` callbacks (add_endpoint()) have ever executed — the plugin
     * file is only just being included at that point — so a bare
     * flush_rewrite_rules() would flush without our endpoints registered.
     * Re-register them here first so the flush actually emits their rules.
     */
    public static function flush_rewrite_rules(): void {
        add_rewrite_endpoint('reviews', EP_PAGES);

        flush_rewrite_rules();
    }

    /**
     * Render review button for each purchased order item
     */
    public function render_order_item_review_button(int $item_id, $item, $order, bool $plain_text): void {
        if ($plain_text || is_admin()) {
            return;
        }

        // Merchant switch (Settings > My Account > Order Items). Read here, not
        // in register(), so it applies to the page being rendered.
        if (!yayrev_get_setting('my_account.order_item_review_button', true)) {
            return;
        }

        // Strictly limit to the WooCommerce My Account pages. The
        // woocommerce_order_item_meta_end hook also fires inside order emails and
        // the order-received/thank-you page, so gate those contexts out here.
        if (!function_exists('is_account_page') || !is_account_page()) {
            return;
        }

        if (
            !is_object($item) ||
            !is_object($order) ||
            !method_exists($item, 'get_product_id') ||
            !method_exists($order, 'get_customer_id')
        ) {
            return;
        }

        if (!is_user_logged_in()) {
            return;
        }

        $user_id = get_current_user_id();
        $review_url = $this->service->get_order_item_review_form_url($item, $order, $user_id);
        if ($review_url === '') {
            return;
        }

        $product_id = (int) $item->get_product_id();
        $order_item_id = (int) $item->get_id();

        $allowed_statuses = apply_filters('yayrev_review_button_order_statuses', $this->limits->eligible_statuses($product_id, $user_id));
        if (!in_array((string) $order->get_status(), $allowed_statuses, true)) {
            return;
        }

        if ($order instanceof \WC_Order && $item instanceof \WC_Order_Item_Product && $this->purchases->is_item_fully_refunded($order, $order_item_id, $item)) {
            return;
        }

        if (shortcode_exists('yayrev_review_form') && $product_id > 0 && $order_item_id > 0) {
            $shortcode = sprintf(
                '[yayrev_review_form product_id="%d" order_item_id="%d" mode="popup" already_reviewed="hide" button_text="%s" button_class="yayrev-order-item-review"]',
                $product_id,
                $order_item_id,
                esc_attr__('Review', 'yay-customer-reviews-woocommerce')
            );
            echo do_shortcode($shortcode);
            return;
        }

        // Free edition (no review-form widget shortcode): send the shopper to the
        // standalone /reviews/new page with the product pre-selected.
        echo '<a class="yayrev-order-item-review" href="' . esc_url(NewReviewPageHooks::get_new_review_url($product_id)) . '">' .
            esc_html__('Review', 'yay-customer-reviews-woocommerce') .
            '</a>';
    }

    /**
     * WooCommerce's login form returns to $_POST['redirect'] (validated with
     * wp_validate_redirect()). Pass on the page a storefront "Log in" link came
     * from, via ReviewAccessService::login_url().
     */
    public function render_login_redirect_field(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: a same-site return URL, validated below
        $raw = isset($_GET[ReviewAccessService::REDIRECT_QUERY_ARG]) ? wp_unslash($_GET[ReviewAccessService::REDIRECT_QUERY_ARG]) : '';
        $redirect = is_string($raw) ? wp_validate_redirect(esc_url_raw($raw), '') : '';
        if ($redirect === '') {
            return;
        }

        echo '<input type="hidden" name="redirect" value="' . esc_url($redirect) . '" />';
    }
}
