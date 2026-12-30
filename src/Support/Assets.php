<?php
namespace YayRev\Support;

use YayRev\Services\AppearanceService;
use YayRev\Services\QnaService;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\ReviewService;

defined('ABSPATH') || exit;

/**
 * Assets - Enqueue frontend/admin assets
 */
class Assets {
    private ReviewService $review_service;
    private QnaService $qna_service;
    private AppearanceService $appearance;

    public function __construct(ReviewService $review_service, QnaService $qna_service, AppearanceService $appearance) {
        $this->review_service = $review_service;
        $this->qna_service    = $qna_service;
        $this->appearance     = $appearance;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Register the shared rating-star renderer early so every consumer that
        // declares it as a dependency resolves it, including scripts enqueued
        // later during shortcode/content rendering.
        add_action('wp_enqueue_scripts', [$this, 'register_shared_scripts'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_appearance'], 1);
        add_filter('body_class', [$this, 'appearance_body_class']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        // After the theme has enqueued its own sheets.
        add_action('wp_enqueue_scripts', [$this, 'print_after_hello_elementor'], PHP_INT_MAX);
    }

    /**
     * Hello Elementor's reset.css gives every button a display, border, padding
     * and colours with an attribute selector, the specificity of our one-class
     * rules. The theme's sheets print after a plugin's, so they would win each
     * of those ties: make ours depend on them so they print after.
     */
    public function print_after_hello_elementor(): void {
        $theme_handles = array_values(array_filter(
            ['hello-elementor', 'hello-elementor-theme-style'],
            static function (string $handle): bool {
                return wp_style_is($handle, 'enqueued');
            }
        ));
        if (!$theme_handles) {
            return;
        }

        // Registered, not only queued: a yayrev sheet pulled in as another's
        // dependency must print after the theme too.
        foreach (wp_styles()->registered as $handle => $style) {
            if (strpos($handle, 'yayrev-') === 0) {
                $style->deps = array_values(array_unique(array_merge($style->deps, $theme_handles)));
            }
        }
    }

    /**
     * The merchant's Light/Dark mode and brand colour, on every page so the
     * modals and popups JS appends to <body> pick them up too. Light with no
     * brand colour enqueues nothing.
     */
    public function enqueue_appearance(): void {
        $deps = [];
        if ($this->appearance->is_dark()) {
            wp_enqueue_style('yayrev-dark', YAYREV_PLUGIN_URL . 'assets/css/dark.css', [], YAYREV_VERSION);
            $deps[] = 'yayrev-dark';
        }

        $css = $this->appearance->brand_css();
        if ($css === '') {
            return;
        }

        wp_register_style('yayrev-brand', false, $deps, YAYREV_VERSION);
        wp_enqueue_style('yayrev-brand');
        wp_add_inline_style('yayrev-brand', $css);
    }

    /**
     * The body classes dark.css and the brand rules are scoped to.
     *
     * @param string[] $classes
     * @return string[]
     */
    public function appearance_body_class(array $classes): array {
        if ($this->appearance->is_dark()) {
            $classes[] = 'yayrev-dark';
        }
        $tone = $this->appearance->tone_class();
        if ($tone !== '') {
            $classes[] = $tone;
        }
        if ($this->appearance->get_brand() !== '') {
            $classes[] = 'yayrev-brand';
        }
        return $classes;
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

        // Shared upload progress bar for every form that sends files (product
        // reviews, store reviews, surveys).
        wp_register_script(
            'yayrev-upload-progress',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/upload-progress.js',
            [],
            YAYREV_VERSION,
            true
        );

        wp_localize_script('yayrev-upload-progress', 'yayrevUploadProgress', [
            'i18n' => [
                /* translators: %s: share of the files uploaded so far, e.g. 45% */
                'progress' => __('Uploading your files… %s', 'yay-customer-reviews-woocommerce'),
                'processing' => __('Upload finished. Saving…', 'yay-customer-reviews-woocommerce'),
                'complete' => __('Your files were uploaded.', 'yay-customer-reviews-woocommerce'),
            ],
        ]);

        wp_register_style(
            'yayrev-upload-progress',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/upload-progress.css',
            [],
            YAYREV_VERSION
        );

        // Shared success ("thank you") card: PHP partials/success-state.php and
        // its JS mirror. Surfaces list these handles as dependencies.
        wp_register_script(
            'yayrev-success-state',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/success-state.js',
            [],
            YAYREV_VERSION,
            true
        );
        wp_register_style(
            'yayrev-success-state',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/success-state.css',
            [],
            YAYREV_VERSION
        );

        // Dropdown of the "You already reviewed" panel; both review form scripts depend on it.
        wp_register_script(
            'yayrev-reviewed-picker',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/reviewed-picker.js',
            [],
            YAYREV_VERSION,
            true
        );

        // Shared empty state: PHP partials/empty-state.php and its JS mirror.
        // Surfaces list these handles as dependencies.
        wp_register_script(
            'yayrev-empty-state',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/empty-state.js',
            [],
            YAYREV_VERSION,
            true
        );
        wp_register_style(
            'yayrev-empty-state',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/empty-state.css',
            [],
            YAYREV_VERSION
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
        $this->enqueue_review_form_assets();

        // Everything below is product-page only
        if (!is_product()) {
            return;
        }

        // Copy review link button (used on product review sections)
        yayrev_enqueue_copy_link_assets();

        // Widget CSS (needed for popup/sidebar triggers placed on the product page)
        wp_enqueue_style(
            'yayrev-review-form-widget',
            YAYREV_PLUGIN_URL . 'assets/css/widgets/review-form.css',
            ['yayrev-success-state'],
            YAYREV_VERSION
        );

        // Q&A form assets (only when Q&A is enabled)
        if ($this->qna_service->is_enabled()) {
            wp_enqueue_style(
                'yayrev-qna-form',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/qna-form.css',
                ['yayrev-success-state'],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-qna-form',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/qna-form.js',
                ['yayrev-success-state'],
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
                'loginUrl'       => ReviewAccessService::login_url((string) get_permalink()),
                'hpFieldName'    => 'yayrev_hp',
                'showUnanswered'              => $this->qna_service->show_unanswered_questions(),
                'emailCustomerWhenAnswered'   => $this->qna_service->email_customer_when_answered(),
                'storeName'      => get_bloginfo('name') ?: __('The store', 'yay-customer-reviews-woocommerce'),
                'i18n'           => [
                    'label_question'       => __('Your question', 'yay-customer-reviews-woocommerce'),
                    'label_name'           => __('Name', 'yay-customer-reviews-woocommerce'),
                    'label_email'          => __('Email', 'yay-customer-reviews-woocommerce'),
                    'placeholder_question' => __('Type your question', 'yay-customer-reviews-woocommerce'),
                    'placeholder_name'     => __('Your name', 'yay-customer-reviews-woocommerce'),
                    'placeholder_email'    => __('you@example.com', 'yay-customer-reviews-woocommerce'),
                    'email_hint'           => __('Reply by email. Your email stays private.', 'yay-customer-reviews-woocommerce'),
                    'label_notify'         => __('Notify me by email when my question is answered', 'yay-customer-reviews-woocommerce'),
                    'login_required'       => __('Log in to ask a question.', 'yay-customer-reviews-woocommerce'),
                    'btn_login'            => __('Log in', 'yay-customer-reviews-woocommerce'),
                    'btn_submit'           => __('Submit question', 'yay-customer-reviews-woocommerce'),
                    'btn_submitting'       => __('Submitting…', 'yay-customer-reviews-woocommerce'),
                    'btn_ask_again'        => __('Submit another question', 'yay-customer-reviews-woocommerce'),
                    'question_required'    => __('Please enter your question.', 'yay-customer-reviews-woocommerce'),
                    'question_too_long'    => __('Question must be under 1000 characters.', 'yay-customer-reviews-woocommerce'),
                    'name_required'        => __('Please enter your name.', 'yay-customer-reviews-woocommerce'),
                    'email_invalid'        => __('Please enter a valid email.', 'yay-customer-reviews-woocommerce'),
                    'success_title'        => __('Thanks for your question!', 'yay-customer-reviews-woocommerce'),
                    'success_message'      => __("We'll post the answer here once it's ready.", 'yay-customer-reviews-woocommerce'),
                    'success_message_notify' => __("We'll email you as soon as it's answered.", 'yay-customer-reviews-woocommerce'),
                    'generic_error'        => __('Something went wrong. Please try again.', 'yay-customer-reviews-woocommerce'),
                    'emptyTitle'           => __('No questions yet', 'yay-customer-reviews-woocommerce'),
                    'emptyText'            => __('Be the first to ask using the question form.', 'yay-customer-reviews-woocommerce'),
                    'noMatchTitle'         => __('No matching questions', 'yay-customer-reviews-woocommerce'),
                    'noMatchText'          => __('Try another keyword or use the question form.', 'yay-customer-reviews-woocommerce'),
                    'awaitingAnswer'       => __('We\'ll share an answer here as soon as it\'s available.', 'yay-customer-reviews-woocommerce'),
                    /* translators: %d: number of answers hidden behind the toggle (2 or more) */
                    'showMore'             => __('Show %d more answers', 'yay-customer-reviews-woocommerce'),
                    'showMoreOne'          => __('Show 1 more answer', 'yay-customer-reviews-woocommerce'),
                    'showFewer'            => __('Show fewer answers', 'yay-customer-reviews-woocommerce'),
                    /* translators: 1: questions shown so far, 2: total matching questions */
                    'showing'              => __('Showing %1$d of %2$d questions', 'yay-customer-reviews-woocommerce'),
                    'loadMore'             => __('Load more questions', 'yay-customer-reviews-woocommerce'),
                    'askQuestion'          => __('Ask a question', 'yay-customer-reviews-woocommerce'),
                    'loading'              => __('Loading questions…', 'yay-customer-reviews-woocommerce'),
                    'loadError'            => __('Failed to load questions. Please refresh.', 'yay-customer-reviews-woocommerce'),
                    'verifiedOwner'        => __('Verified', 'yay-customer-reviews-woocommerce'),
                    'answeredPrivately'    => __('Already answered privately.', 'yay-customer-reviews-woocommerce'),
                    'privateAnswer'        => __('Private Answer', 'yay-customer-reviews-woocommerce'),
                    'rejectedQuestion'     => __('Rejected', 'yay-customer-reviews-woocommerce'),
                ],
            ]);

            wp_enqueue_style(
                'yayrev-qna-display',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/qna-display.css',
                ['yayrev-empty-state'],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-qna-display',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/qna-display.js',
                ['yayrev-avatar-render', 'yayrev-time-localizer', 'yayrev-empty-state'],
                YAYREV_VERSION,
                true
            );
        }
    }

    /**
     * Review form CSS/JS + validation config. Gated on yayrev_is_product_page()
     * rather than is_product() so /reviews/new, which impersonates a product
     * page for the whole request (NewReviewPageHooks), gets the same handles
     * without re-declaring them.
     */
    public function enqueue_review_form_assets(): void {
        if (!yayrev_is_product_page()) {
            return;
        }

        wp_enqueue_style(
            'yayrev-review-form',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-form.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-review-form',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/review-form.js',
            ['jquery', 'yayrev-reviewed-picker'],
            YAYREV_VERSION,
            true
        );

        wp_localize_script('yayrev-review-form', 'yayrevConfig', [
            'validation' => $this->review_service->get_validation_config(),
        ]);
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
