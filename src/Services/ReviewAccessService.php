<?php
namespace YayRev\Services;

use WP_Error;
use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * ReviewAccessService - Single chokepoint deciding whether the current visitor
 * may view the product/store review LISTS, and renders the shared login gate.
 */
class ReviewAccessService {
    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Whether the current visitor may view the product review list
     */
    public function can_view_product_reviews(): bool {
        if (!$this->settings->get('general.reviews_login_required', false)) {
            return true;
        }

        return is_user_logged_in();
    }

    /**
     * Whether the current visitor may view the store review list
     */
    public function can_view_store_reviews(): bool {
        if (!$this->settings->get('store_reviews.reviews_login_required', false)) {
            return true;
        }

        return is_user_logged_in();
    }

    /**
     * REST permission_callback for routes that hand out product review data.
     * Public unless the login-required setting is on.
     *
     * @return true|WP_Error
     */
    public function rest_can_view_product_reviews() {
        return $this->can_view_product_reviews() ? true : $this->login_error();
    }

    /**
     * REST permission_callback for routes that hand out store review data.
     *
     * @return true|WP_Error
     */
    public function rest_can_view_store_reviews() {
        return $this->can_view_store_reviews() ? true : $this->login_error();
    }

    private function login_error(): WP_Error {
        return new WP_Error(
            'yayrev_login_required',
            __('Please log in to view reviews.', 'yay-customer-reviews-woocommerce'),
            ['status' => 403]
        );
    }

    /** Query arg on the My Account login URL that carries where to return to. */
    public const REDIRECT_QUERY_ARG = 'yayrev_redirect';

    /**
     * The login URL every storefront "Log in" link uses: WooCommerce's My
     * Account page, which returns to $redirect after login (MyAccountHooks
     * passes it to WooCommerce's login form). Falls back to wp-login.php when
     * the store has no My Account page.
     */
    public static function login_url(string $redirect = ''): string {
        $account = function_exists('wc_get_page_permalink') && wc_get_page_id('myaccount') > 0
            ? wc_get_page_permalink('myaccount')
            : '';

        if (!$account) {
            return wp_login_url($redirect);
        }

        return $redirect ? add_query_arg(self::REDIRECT_QUERY_ARG, rawurlencode($redirect), $account) : $account;
    }

    /**
     * Login URL that returns to the current request after login
     *
     * Keeps the query string, so a review-request email's yayrev_order
     * survives the login. The browser never sends the #anchor to
     * the server, so a caller that needs one passes it in.
     *
     * @param string $anchor Appended to the return URL, e.g. '#reviews'.
     */
    public function get_login_url(string $anchor = ''): string {
        return self::login_url($this->get_current_url() . $anchor);
    }

    /**
     * The current front-end URL. A REST render (the block editor preview) has
     * no front-end URL, so it falls back to the current post's permalink.
     */
    private function get_current_url(): string {
        if (yayrev_is_rest_request() || wp_doing_ajax()) {
            return get_permalink() ?: home_url('/');
        }

        // yayrev_request_path() strips the home path, so subdirectory installs aren't doubled
        $url   = home_url(user_trailingslashit(yayrev_request_path()));
        $query = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_QUERY) : '';
        if ($query) {
            $url .= '?' . $query;
        }

        return $url;
    }

    /**
     * Render the "please log in to view reviews" gate markup
     *
     * @param string|null $redirect Where "Log In" returns to. Defaults to the
     *                              current URL, plus #reviews on a product page.
     *                              Pass it on routes whose canonical URL differs
     *                              from the request (e.g. /reviews/{id}).
     */
    public function render_login_gate(?string $message = null, string $context = 'reviews', ?string $redirect = null): string {
        if ($message === null) {
            $message = __('Please log in to view reviews.', 'yay-customer-reviews-woocommerce');
        }

        // Ensure the gate's styling loads even when a shortcode returns early
        // (before its own enqueue_assets() call) on a page where no other
        // chokepoint has already enqueued it. The base .yayrev-btn box model
        // (padding, border-radius, display) lives in review-actions.css, which
        // is otherwise only enqueued on product pages (is_product() gate) —
        // so it must be pulled in here explicitly for non-product contexts
        // like the Store Reviews shortcode.
        wp_enqueue_style('yayrev-review-display', YAYREV_PLUGIN_URL . 'assets/css/frontend/review-display.css', [], YAYREV_VERSION);
        wp_enqueue_style('yayrev-review-actions', YAYREV_PLUGIN_URL . 'assets/css/frontend/review-actions.css', ['yayrev-review-display'], YAYREV_VERSION);

        $login_url = $redirect
            ? self::login_url($redirect)
            : $this->get_login_url(is_product() ? '#reviews' : '');

        ob_start();
        ?>
        <div class="yayrev-reviews-login-required">
            <p><?php echo esc_html($message); ?></p>
            <a href="<?php echo esc_url($login_url); ?>" class="yayrev-btn">
                <?php esc_html_e('Log In', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </div>
        <?php
        $html = ob_get_clean();

        return apply_filters('yayrev_review_login_gate_html', $html, $context);
    }
}
