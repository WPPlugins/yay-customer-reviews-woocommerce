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
                [],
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
