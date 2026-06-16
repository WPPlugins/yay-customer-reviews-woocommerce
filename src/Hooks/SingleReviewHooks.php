<?php
namespace YayRev\Hooks;

use YayRev\Services\MediaService;
use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

class SingleReviewHooks {

    private MediaService $media_service;
    private SettingsInterface $settings;

    public function __construct(MediaService $media_service, SettingsInterface $settings) {
        $this->media_service = $media_service;
        $this->settings      = $settings;
    }

    public function register(): void {
        add_action('init', [$this, 'add_rewrite_rule']);
        add_filter('query_vars', [$this, 'add_query_vars']);
        add_filter('request', [$this, 'handle_request']);
        add_action('init', [$this, 'maybe_flush_rewrite_rules'], 20);
        // PHP_INT_MAX: run after FSE themes that unconditionally overwrite the template path.
        add_filter('template_include', [$this, 'load_template'], PHP_INT_MAX);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /** Register ^reviews/(\d+) rewrite rule. */
    public function add_rewrite_rule(): void {
        add_rewrite_rule('^reviews/(\d+)/?$', 'index.php?yayrev_review_id=$matches[1]', 'top');
    }

    /** Expose yayrev_review_id as a recognised query var. */
    public function add_query_vars(array $vars): array {
        $vars[] = 'yayrev_review_id';
        return $vars;
    }

    /** Flush rewrite rules once per plugin version. */
    public function maybe_flush_rewrite_rules(): void {
        if (get_option('yayrev_single_review_rewrite_flushed') !== YAYREV_VERSION) {
            flush_rewrite_rules();
            update_option('yayrev_single_review_rewrite_flushed', YAYREV_VERSION);
        }
    }

    /**
     * Match the raw URI directly so competing rewrite rules (page slug,
     * EP_ROOT endpoint, theme flush) cannot intercept the route.
     */
    public function handle_request(array $query_vars): array {
        $path = trim((string) parse_url(
            isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
            PHP_URL_PATH
        ), '/');

        $home_path = trim((string) parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path !== '' && substr($path, 0, strlen($home_path) + 1) === $home_path . '/') {
            $path = trim(substr($path, strlen($home_path)), '/');
        }

        if (preg_match('#^reviews/(\d+)$#', $path, $m)) {
            return ['yayrev_review_id' => absint($m[1])];
        }

        return $query_vars;
    }

    /** Load the single-review template, or 404 for invalid/unapproved reviews. */
    public function load_template(string $template): string {
        $review_id = absint(get_query_var('yayrev_review_id'));
        if (!$review_id) {
            return $template;
        }

        $comment = get_comment($review_id);

        if (!$comment || $comment->comment_type !== 'review' || $comment->comment_approved !== '1') {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
            return get_404_template();
        }

        return YAYREV_PLUGIN_DIR . 'templates/review-page/single-review-page.php';
    }

    /** Enqueue styles and script for the single review page. */
    public function enqueue_assets(): void {
        if (!get_query_var('yayrev_review_id')) {
            return;
        }

        wp_enqueue_style(
            'yayrev-review-actions',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-actions.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_style(
            'yayrev-copy-review-link',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/copy-review-link.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_style(
            'yayrev-single-review-page',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/single-review-page.css',
            ['yayrev-copy-review-link'],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-copy-review-link',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/copy-review-link.js',
            [],
            YAYREV_VERSION,
            true
        );

        if ($this->media_service->is_enabled()) {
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
                ['jquery'],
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

            wp_localize_script('yayrev-media-gallery', 'yayrevGalleryI18n', [
                'verified' => __('Verified Purchase', 'yay-customer-reviews-woocommerce'),
                'featured' => __('Featured', 'yay-customer-reviews-woocommerce'),
                'allMedia' => __('Customer Photos & Videos', 'yay-customer-reviews-woocommerce'),
            ]);

            wp_localize_script('yayrev-media-gallery', 'yayrevGallerySettings', [
                'showVerifiedBadge' => (bool) $this->settings->get('display.show_verified_badge', true),
                'showReviewDate'    => (bool) $this->settings->get('display.show_review_date', true),
                'showReviewTitle'   => (bool) $this->settings->get('display.show_review_title', true),
            ]);
        }
    }

    /** Return the shareable URL for a review. */
    public static function get_review_url(int $review_id): string {
        return home_url('/reviews/' . $review_id);
    }
}
