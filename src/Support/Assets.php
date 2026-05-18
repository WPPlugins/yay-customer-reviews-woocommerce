<?php
namespace YayRev\Support;

use YayRev\Services\ReviewService;

defined('ABSPATH') || exit;

/**
 * Assets - Enqueue frontend/admin assets
 */
class Assets {
    private ReviewService $review_service;

    public function __construct(ReviewService $review_service) {
        $this->review_service = $review_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
    }

    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets(): void {
        // Only on product pages
        if (!is_product()) {
            return;
        }

        // Review form CSS
        wp_enqueue_style(
            'yayrev-review-form',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-form.css',
            [],
            YAYREV_VERSION
        );

        // Review form JS
        wp_enqueue_script(
            'yayrev-review-form',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/review-form.js',
            ['jquery'],
            YAYREV_VERSION,
            true
        );

        // Localize validation config
        wp_localize_script('yayrev-review-form', 'yayrevConfig', [
            'validation' => $this->review_service->get_validation_config(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('yayrev_nonce'),
        ]);

        // Copy review link button (used on product review sections)
        wp_enqueue_style(
            'yayrev-copy-review-link',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/copy-review-link.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-copy-review-link',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/copy-review-link.js',
            [],
            YAYREV_VERSION,
            true
        );
    }

    /**
     * Get asset URL
     */
    public static function url(string $path): string {
        return YAYREV_PLUGIN_URL . 'assets/' . ltrim($path, '/');
    }

    /**
     * Get asset path
     */
    public static function path(string $path): string {
        return YAYREV_PLUGIN_DIR . 'assets/' . ltrim($path, '/');
    }
}
