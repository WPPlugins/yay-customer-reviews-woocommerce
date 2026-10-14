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

    /**
     * Render the "please log in to view reviews" gate markup
     *
     * @param string|null $redirect Where "Log In" returns to. Defaults to the
     *                              current post's permalink - pass it on routes
     *                              that are not a post (e.g. /reviews/{id}),
     *                              where the global post is unrelated.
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

        if (!$redirect) {
            $redirect = get_permalink();
        }
        if (!$redirect) {
            $redirect = home_url(add_query_arg([]));
        }

        ob_start();
        ?>
        <div class="yayrev-reviews-login-required">
            <p><?php echo esc_html($message); ?></p>
            <a href="<?php echo esc_url(wp_login_url($redirect)); ?>" class="yayrev-btn">
                <?php esc_html_e('Log In', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </div>
        <?php
        $html = ob_get_clean();

        return apply_filters('yayrev_review_login_gate_html', $html, $context);
    }
}
