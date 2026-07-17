<?php
namespace YayRev\Hooks;

use YayRev\Services\MyAccountService;

defined('ABSPATH') || exit;

/**
 * MyAccountHooks - Adds Reviews tab to WooCommerce My Account
 */
class MyAccountHooks {
    private MyAccountService $service;

    public function __construct(MyAccountService $service) {
        $this->service = $service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Register endpoint
        add_action('init', [$this, 'add_endpoint']);

        // Add query var
        add_filter('query_vars', [$this, 'add_query_vars']);

        // Add menu item
        add_filter('woocommerce_account_menu_items', [$this, 'add_menu_item']);

        // Render content
        add_action('woocommerce_account_reviews_endpoint', [$this, 'render_content']);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Auto-flush rewrite rules once
        add_action('init', [$this, 'maybe_flush_rewrite_rules'], 20);

        // review button for each purchased item
        add_action('woocommerce_order_item_meta_end', [$this, 'render_order_item_review_button'], 20, 4);
    }

    /**
     * Flush rewrite rules once when endpoint is first added
     */
    public function maybe_flush_rewrite_rules(): void {
        if (get_option('yayrev_my_account_endpoint_flushed') !== YAYREV_VERSION) {
            flush_rewrite_rules();
            update_option('yayrev_my_account_endpoint_flushed', YAYREV_VERSION);
        }
    }

    /**
     * Register the reviews endpoint
     */
    public function add_endpoint(): void {
        add_rewrite_endpoint('reviews', EP_ROOT | EP_PAGES);
    }

    /**
     * Add reviews to query vars
     */
    public function add_query_vars(array $vars): array {
        $vars[] = 'reviews';
        return $vars;
    }

    /**
     * Add menu item after Orders
     */
    public function add_menu_item(array $items): array {
        $new_items = [];

        foreach ($items as $key => $label) {
            $new_items[$key] = $label;

            // Insert after orders
            if ($key === 'orders') {
                $new_items['reviews'] = __('My Reviews', 'yay-customer-reviews-woocommerce');
            }
        }

        // Fallback if orders not found
        if (!isset($new_items['reviews'])) {
            $new_items['reviews'] = __('My Reviews', 'yay-customer-reviews-woocommerce');
        }

        return $new_items;
    }

    /**
     * Render the reviews content
     */
    public function render_content(): void {
        $data = $this->service->get_customer_reviews(1, 10);

        // Load template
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
        if (!isset($wp_query->query_vars['reviews'])) {
            return;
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

        // My Account reviews styles
        wp_enqueue_style(
            'yayrev-my-account-reviews',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/my-account-reviews.css',
            ['yayrev-rating-input'],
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
                'couponPending' => __('Your reward is being processed', 'yay-customer-reviews-woocommerce'),
                'couponExpired' => __('This coupon has expired', 'yay-customer-reviews-woocommerce'),
                'couponUsed' => __('You have already used this coupon', 'yay-customer-reviews-woocommerce'),
            ],
        ]);
    }

    /**
     * Flush rewrite rules on plugin activation
     */
    public static function flush_rewrite_rules(): void {
        add_rewrite_endpoint('reviews', EP_ROOT | EP_PAGES);
        flush_rewrite_rules();
    }

    /**
     * Render review button for each purchased order item
     */
    public function render_order_item_review_button(int $item_id, $item, $order, bool $plain_text): void {
        if ($plain_text || is_admin()) {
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

        $allowed_statuses = apply_filters('yayrev_review_button_order_statuses', ['completed', 'refunded']);
        if (!in_array((string) $order->get_status(), $allowed_statuses, true)) {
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

        // Fallback
        echo '<a class="yayrev-order-item-review" href="' . esc_url($review_url) . '">' .
            esc_html__('Review', 'yay-customer-reviews-woocommerce') .
            '</a>';
    }
}
