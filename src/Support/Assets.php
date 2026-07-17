<?php
namespace YayRev\Support;

use YayRev\Services\QnaService;
use YayRev\Services\ReviewService;

defined('ABSPATH') || exit;

/**
 * Assets - Enqueue frontend/admin assets
 */
class Assets {
    private ReviewService $review_service;
    private QnaService $qna_service;

    public function __construct(ReviewService $review_service, QnaService $qna_service) {
        $this->review_service = $review_service;
        $this->qna_service    = $qna_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Register the shared rating-star renderer early so every consumer that
        // declares it as a dependency resolves it, including scripts enqueued
        // later during shortcode/content rendering.
        add_action('wp_enqueue_scripts', [$this, 'register_shared_scripts'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
    }

    /**
     * Register shared frontend scripts (no page guard) so any surface that lists
     * them as a dependency can load them. Registration only — WordPress enqueues
     * a registered dependency automatically when a dependent script is enqueued.
     */
    public function register_shared_scripts(): void {
        wp_register_script(
            'yayrev-rating-render',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/rating-render.js',
            [],
            YAYREV_VERSION,
            true
        );

        // Shared reviewer-avatar renderer (JS mirror of AvatarService). Any
        // surface that renders avatars client-side lists it as a dependency.
        wp_register_script(
            'yayrev-avatar-render',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/avatar-render.js',
            [],
            YAYREV_VERSION,
            true
        );

        // Shared rating-distribution-bar design, reused across surfaces.
        wp_register_style(
            'yayrev-rating-bars',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/rating-bars.css',
            [],
            YAYREV_VERSION
        );

        // Shared "Verified" badge. Rendered on many surfaces (incl. shortcodes on
        // arbitrary pages and the JS lightbox), so enqueue it globally — the file
        // is tiny and this avoids per-surface dependency wiring being missed.
        wp_enqueue_style(
            'yayrev-verified-badge',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/verified-badge.css',
            [],
            YAYREV_VERSION
        );

        // Shared reviewer-avatar styling. Rendered on many surfaces (widgets,
        // shortcodes, store reviews, QnA, the JS lightbox), so enqueue globally —
        // the file is tiny and this avoids per-surface dependency wiring being missed.
        wp_enqueue_style(
            'yayrev-avatar',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/avatar.css',
            [],
            YAYREV_VERSION
        );

        // Browser-timezone date localizer. Rewrites server-rendered
        // <time data-yayrev-format> tags (yayrev_time_tag()) in the visitor's
        // timezone and keeps relative dates fresh behind page caches. Dates
        // render on many surfaces (product page, my-account, store reviews,
        // widgets/shortcodes on arbitrary pages), so enqueue globally — the
        // script is tiny and per-surface wiring would inevitably miss some.
        wp_enqueue_script(
            'yayrev-time-localizer',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/time-localizer.js',
            [],
            YAYREV_VERSION,
            true
        );

        wp_localize_script('yayrev-time-localizer', 'yayrevTimeI18n', [
            // BCP 47 for Intl (en_US → en-US): absolute dates render in the
            // site language, matching the surrounding page text.
            'locale'  => str_replace('_', '-', get_locale()),
            // Translated templates for the client-side relative-time ladder.
            // Mirrors the units in yayrev_format_date(); _n() with count 1
            // and 2 retrieves the singular and plural translations (the
            // strings are only registered via _n(), __() would miss them).
            'justNow' => __('Just now', 'yay-customer-reviews-woocommerce'),
            'minute'  => _n('%d minute ago', '%d minutes ago', 1, 'yay-customer-reviews-woocommerce'),
            'minutes' => _n('%d minute ago', '%d minutes ago', 2, 'yay-customer-reviews-woocommerce'),
            'hour'    => _n('%d hour ago', '%d hours ago', 1, 'yay-customer-reviews-woocommerce'),
            'hours'   => _n('%d hour ago', '%d hours ago', 2, 'yay-customer-reviews-woocommerce'),
            'day'     => _n('%d day ago', '%d days ago', 1, 'yay-customer-reviews-woocommerce'),
            'days'    => _n('%d day ago', '%d days ago', 2, 'yay-customer-reviews-woocommerce'),
            'week'    => _n('%d week ago', '%d weeks ago', 1, 'yay-customer-reviews-woocommerce'),
            'weeks'   => _n('%d week ago', '%d weeks ago', 2, 'yay-customer-reviews-woocommerce'),
            'month'   => _n('%d month ago', '%d months ago', 1, 'yay-customer-reviews-woocommerce'),
            'months'  => _n('%d month ago', '%d months ago', 2, 'yay-customer-reviews-woocommerce'),
            'year'    => _n('%d year ago', '%d years ago', 1, 'yay-customer-reviews-woocommerce'),
            'years'   => _n('%d year ago', '%d years ago', 2, 'yay-customer-reviews-woocommerce'),
        ]);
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

        // Widget CSS (needed for popup/sidebar triggers placed on the product page)
        wp_enqueue_style(
            'yayrev-review-form-widget',
            YAYREV_PLUGIN_URL . 'assets/css/widgets/review-form.css',
            [],
            YAYREV_VERSION
        );

        // Q&A form assets (only when Q&A is enabled)
        if ($this->qna_service->is_enabled()) {
            wp_enqueue_style(
                'yayrev-qna-form',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/qna-form.css',
                [],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-qna-form',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/qna-form.js',
                [],
                YAYREV_VERSION,
                true
            );

            $user       = wp_get_current_user();
            $is_guest   = !$user->ID;
            $product_id = get_the_ID();

            wp_localize_script('yayrev-qna-form', 'yayrevQnaConfig', [
                'restUrl'        => esc_url_raw(rest_url('yayrev/v1')),
                'nonce'          => wp_create_nonce('wp_rest'),
                'productId'      => $product_id,
                'isGuest'        => $is_guest,
                'isGuestAllowed' => $this->qna_service->allow_guest_questions(),
                'loginUrl'       => wp_login_url(get_permalink()),
                'hpFieldName'    => 'yayrev_hp',
                'showUnanswered'              => $this->qna_service->show_unanswered_questions(),
                'emailCustomerWhenAnswered'   => $this->qna_service->email_customer_when_answered(),
                'i18n'           => [
                    'label_question'    => __('Your question', 'yay-customer-reviews-woocommerce'),
                    'label_name'        => __('Your name', 'yay-customer-reviews-woocommerce'),
                    'label_email'       => __('Your email', 'yay-customer-reviews-woocommerce'),
                    'label_notify'      => __('Notify me by email when my question is answered', 'yay-customer-reviews-woocommerce'),
                    'btn_submit'        => __('Submit Question', 'yay-customer-reviews-woocommerce'),
                    'btn_submitting'    => __('Submitting…', 'yay-customer-reviews-woocommerce'),
                    'question_required' => __('Please enter your question.', 'yay-customer-reviews-woocommerce'),
                    'question_too_long' => __('Question must be under 1000 characters.', 'yay-customer-reviews-woocommerce'),
                    'name_required'     => __('Please enter your name.', 'yay-customer-reviews-woocommerce'),
                    'email_invalid'     => __('Please enter a valid email.', 'yay-customer-reviews-woocommerce'),
                    'success_title'     => __('Question submitted!', 'yay-customer-reviews-woocommerce'),
                    'success_message'   => __('Your question is pending approval. You\'ll be notified by email when it\'s answered.', 'yay-customer-reviews-woocommerce'),
                    'back_to_product'   => __('Back to Product', 'yay-customer-reviews-woocommerce'),
                    'generic_error'     => __('Something went wrong. Please try again.', 'yay-customer-reviews-woocommerce'),
                    'noQuestions'       => __('No questions yet. Be the first to ask!', 'yay-customer-reviews-woocommerce'),
                    'awaitingAnswer'    => __('Awaiting answer…', 'yay-customer-reviews-woocommerce'),
                    'loadMore'          => __('Load more questions', 'yay-customer-reviews-woocommerce'),
                    'loading'           => __('Loading questions…', 'yay-customer-reviews-woocommerce'),
                    'loadError'         => __('Failed to load questions. Please refresh.', 'yay-customer-reviews-woocommerce'),
                    'verifiedOwner'     => __('Verified Owner', 'yay-customer-reviews-woocommerce'),
                    'officialAnswer'    => __('Official Answer', 'yay-customer-reviews-woocommerce'),
                    'answeredPrivately'  => __('Already answered privately.', 'yay-customer-reviews-woocommerce'),
                    'privateAnswer'     => __('Private Answer', 'yay-customer-reviews-woocommerce'),
                    'rejectedQuestion'  => __('Rejected', 'yay-customer-reviews-woocommerce'),
                ],
            ]);

            wp_enqueue_style(
                'yayrev-qna-display',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/qna-display.css',
                [],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-qna-display',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/qna-display.js',
                ['yayrev-avatar-render', 'yayrev-time-localizer'],
                YAYREV_VERSION,
                true
            );
        }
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
