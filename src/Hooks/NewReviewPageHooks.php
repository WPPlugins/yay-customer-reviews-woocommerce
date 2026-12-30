<?php
namespace YayRev\Hooks;

use YayRev\Services\RatingLinkService;
use YayRev\Services\RatingTypeService;
use YayRev\Services\ReviewReplyService;
use YayRev\Support\RateLimiter;
use YayRev\Support\RestGuards;
use YayRev\Support\ReviewValidationException;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

/**
 * Registers the standalone /reviews/new page: embeds the SAME native WooCommerce
 * comment_form() used on the product page (decorated by ReviewFormHooks,
 * MediaUploadHooks, RatingDisplayHooks via their own hooks), not a separate
 * widget - works in Free + Pro, no Pro-only dependency.
 *
 * When no product can be resolved from context (?product_id=), shows a
 * searchable picker (review-product-picker.js / new-review-page.js) that
 * AJAX-re-renders the form for the chosen product.
 */
class NewReviewPageHooks {

    /** Memoised ?product_id= lookup - read by the template and enqueue_assets(). */
    private ?int $context_product_id = null;
    private bool $context_resolved = false;

    /** Memoised rating-link lookup for this request (null: no valid link). */
    private ?array $rating_link = null;
    private bool $rating_link_resolved = false;
    private bool $rating_link_invalid = false;

    public function register(): void {
        add_action('init', [$this, 'add_rewrite_rule']);
        add_filter('query_vars', [$this, 'add_query_vars']);
        add_filter('request', [$this, 'handle_request']);
        add_action('wp', [$this, 'impersonate_product_page']);
        // PHP_INT_MAX: run after FSE themes that unconditionally overwrite the template path.
        add_filter('template_include', [$this, 'load_template'], PHP_INT_MAX);
        // After Assets/MediaUploadHooks/RatingDisplayHooks (priority 10) so the
        // yayrev-review-form handle exists for the localize below.
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets'], 20);
    }

    /**
     * Make yayrev_is_product_page() true for the whole /reviews/new request, so
     * Assets, MediaUploadHooks and RatingDisplayHooks enqueue the review-form
     * assets exactly as they do on a product page. Form decorations stay
     * scoped to render_review_form_html(): ReviewFormHooks additionally needs
     * comments_open() on the global $post, which is only set during that render.
     */
    public function impersonate_product_page(): void {
        if (get_query_var('yayrev_new_review_page')) {
            $GLOBALS['yayrev_is_product_page'] = true;
        }
    }

    /** Register ^reviews/new rewrite rule. */
    public function add_rewrite_rule(): void {
        add_rewrite_rule('^reviews/new/?$', 'index.php?yayrev_new_review_page=1', 'top');
    }

    /** Expose yayrev_new_review_page as a recognised query var. */
    public function add_query_vars(array $vars): array {
        $vars[] = 'yayrev_new_review_page';
        return $vars;
    }


    /**
     * Match the raw URI directly so competing rewrite rules (page slug,
     * EP_ROOT endpoint, theme flush) cannot intercept the route.
     */
    public function handle_request(array $query_vars): array {
        $path = yayrev_request_path();

        if (preg_match('#^reviews/new$#', $path)) {
            return ['yayrev_new_review_page' => 1];
        }

        return $query_vars;
    }

    /** Load the new-review-page template. */
    public function load_template(string $template): string {
        if (!get_query_var('yayrev_new_review_page')) {
            return $template;
        }

        return YAYREV_PLUGIN_DIR . 'templates/review-page/new-review-page.php';
    }

    /**
     * Resolve a product explicitly passed via ?product_id= as a context source
     * (e.g. a "Write a review" link that already knows the product). Returns
     * null when absent/invalid/unpublished, in which case the template falls
     * back to the product picker.
     */
    public function get_context_product_id(): ?int {
        if ($this->context_resolved) {
            return $this->context_product_id;
        }
        $this->context_resolved = true;

        $id = empty($_GET['product_id']) ? 0 : absint(wp_unslash($_GET['product_id'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only context lookup, not a state change.
        if ($id) {
            $product = wc_get_product($id);
            $this->context_product_id = ($product && $product->get_status() === 'publish') ? $id : null;
        }

        return $this->context_product_id;
    }

    /**
     * The one-click rating link this page was opened with, checked but never written on GET.
     *
     * @param int $product_id Product the form is rendered for; the link must be for this product.
     * @return array{args: array, link: array, review: ?\WP_Comment}|null Null without a valid link for the product.
     * @since 1.5.0
     */
    public function get_rating_link_context(int $product_id = 0): ?array {
        if (!$this->rating_link_resolved) {
            $this->rating_link_resolved = true;

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; the signed link is checked below and nothing is written on GET.
            $raw = wp_unslash($_GET);
            if (!empty($raw[RatingLinkService::ARG_TOKEN])) {
                $args = [];
                foreach ([RatingLinkService::ARG_PRODUCT, RatingLinkService::ARG_STAR, RatingLinkService::ARG_ORDER, RatingLinkService::ARG_EXPIRES, RatingLinkService::ARG_TOKEN] as $key) {
                    $args[$key] = is_scalar($raw[$key] ?? null) ? sanitize_key((string) $raw[$key]) : '';
                }

                if ($args[RatingLinkService::ARG_STAR] === '') {
                    unset($args[RatingLinkService::ARG_STAR]);
                }

                $links = yayrev_container()->get(RatingLinkService::class);
                $link  = $links->verify($args, false);
                if ($link && $link['rating'] > 0 && !$links->supports($link['product'])) {
                    unset($args[RatingLinkService::ARG_STAR]);
                    $link['rating'] = 0;
                }
                if ($link) {
                    $this->rating_link = [
                        'args'   => $args,
                        'link'   => $link,
                        'review' => $links->find_review((int) $link['product']->get_id(), $link['order'], is_scalar($raw['yayrev_order_item_id'] ?? null) ? absint($raw['yayrev_order_item_id']) : 0),
                    ];
                } else {
                    $this->rating_link_invalid = true;
                }
            }
        }

        if (!$this->rating_link || ($product_id && (int) $this->rating_link['link']['product']->get_id() !== $product_id)) {
            return null;
        }

        return $this->rating_link;
    }

    /**
     * Render the native WooCommerce review form for a product - the exact same
     * markup/decorations as the product page's own review form.
     *
     * Return contract: '' means the product itself doesn't exist/isn't published
     * (a true "not found"); any other gated state (reviews closed, verified-buyer
     * required) still returns non-empty HTML with an explanatory message, matching
     * how the product page itself behaves in those cases.
     */
    public function render_review_form_html(int $product_id): string {
        $wc_product = wc_get_product($product_id);
        if (!$wc_product || $wc_product->get_status() !== 'publish') {
            return '';
        }

        // Impersonate a product-page context for this render: Review/Media/Rating
        // Hooks gate their decorations on yayrev_is_product_page(), and $post is
        // needed too since comments_open() with no arg reads $GLOBALS['post']
        // directly. Plain assignment, not setup_postdata() - no Loop side effects
        // needed here, and they'd leak into this same request's get_footer().
        // Same pattern as ReviewFilterService::render_reviews_html().
        global $post, $product, $yayrev_is_product_page;
        $post_backup    = $post;
        $product_backup = $product;
        $flag_backup    = $yayrev_is_product_page;

        $post    = get_post($product_id);
        $product = $wc_product;
        $yayrev_is_product_page = true;

        // The signed link proves the purchase, so the order's customer may rate even where guests can't review.
        $has_rating_link = $this->get_rating_link_context($product_id) !== null;
        if ($has_rating_link) {
            add_filter('option_comment_registration', '__return_zero', 20);
        }

        ob_start();

        // try/finally so the globals above (and the output buffer) are always
        // restored, even if something hooked into comment_form() throws.
        try {
            // Same outer wrapper as the product page's reviews section - review-form.css
            // and the rating-selector styles are scoped to it. The partial below
            // supplies #review_form_wrapper / #review_form itself.
            echo '<div class="woocommerce-Reviews yayrev-reviews">';

            if (!comments_open($product_id)) {
                printf(
                    '<p class="yayrev-reviews-closed">%s</p>',
                    esc_html__('Reviews are closed for this product.', 'yay-customer-reviews-woocommerce')
                );
            } elseif (($edit_review = $this->get_edit_review($product_id)) instanceof \WP_Comment) {
                printf(
                    '<div class="yayrev-action-forms" data-review-id="%d" data-return-url="%s">',
                    (int) $edit_review->comment_ID,
                    esc_url(get_permalink($product_id) . '#reviews')
                );
                yayrev_container()->get(ReviewActionHooks::class)->render_edit_form($edit_review, true);
                echo '</div>';
            } else {
                if (is_wp_error($edit_review)) {
                    printf('<p class="yayrev-edit-unavailable">%s</p>', esc_html($edit_review->get_error_message()));
                }
                // Same partial the product page renders (templates/reviews-section.php),
                // so the two forms can never drift; it also owns the verified-buyer gate.
                yayrev_get_template('review-form/native-form.php', [
                    'product'      => $wc_product,
                    'title_reply'  => sprintf(
                        /* translators: %s is product title */
                        esc_html__('Write a review for %s', 'yay-customer-reviews-woocommerce'),
                        '<span>' . esc_html(get_the_title($product_id)) . '</span>'
                    ),
                    'title_tag'    => 'span',
                    'force_inline' => true,
                ]);
            }

            echo '</div>';

            return ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        } finally {
            if ($has_rating_link) {
                remove_filter('option_comment_registration', '__return_zero', 20);
            }
            $yayrev_is_product_page = $flag_backup;
            $product = $product_backup;
            $post    = $post_backup;
        }
    }

    /**
     * Handle the AJAX submission of the classic comment_form() rendered above.
     *
     * Reuses wp_handle_comment_submission() - the same redirect-free function
     * wp-comments-post.php calls - so validation/moderation/side effects run
     * through the exact same pipeline as a classic submission. Only the response
     * shape differs: yayrev_review_ajax_submit_context(true) makes validation
     * errors throw instead of redirect, so they reach the catch block below.
     */
    public function submit_review(WP_REST_Request $request): WP_REST_Response {
        $identifier = RateLimiter::get_identifier();
        if (RateLimiter::check('new_review_page_submit', $identifier, 10, 900)) {
            return RestGuards::error_response(
                'rate_limited',
                __('Too many submissions. Please try again later.', 'yay-customer-reviews-woocommerce'),
                429
            );
        }

        nocache_headers();

        try {
            $comment = yayrev_run_review_submission(function () {
                return wp_handle_comment_submission(wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mirrors wp-comments-post.php exactly; nonce is verified at the REST permission-callback layer instead.
            });
        } catch (ReviewValidationException $e) {
            return RestGuards::validation_error_response($e->get_errors());
        }

        if (is_wp_error($comment)) {
            // wp_handle_comment_submission() stores the intended HTTP status as
            // error data, but tags some rejections (require_valid_comment,
            // require_name_email) with 200 - never answer an error with 2xx.
            $status = (int) $comment->get_error_data();
            $message = $comment->get_error_message();
            return RestGuards::error_response(
                $comment->get_error_code() ?: 'comment_error',
                $message !== '' ? $message : __('Your review could not be submitted. Please try again.', 'yay-customer-reviews-woocommerce'),
                $status >= 400 ? $status : 400
            );
        }

        // Same cookie-setting side effect wp-comments-post.php fires on success
        // (remembers a guest's name/email for next time via wp_get_current_commenter()).
        do_action('set_comment_cookies', $comment, wp_get_current_user(), isset($_POST['wp-comment-cookies-consent']));

        $status = $comment->comment_approved === '1' ? 'approved' : 'pending';

        $response = new WP_REST_Response([
            'success' => true,
            'message' => $status === 'approved'
                ? __('Thank you for your review!', 'yay-customer-reviews-woocommerce')
                : __('Thank you! Your review is pending approval.', 'yay-customer-reviews-woocommerce'),
            'data' => [
                'review_id'  => (int) $comment->comment_ID,
                'product_id' => (int) $comment->comment_post_ID,
                'status'     => $status,
            ],
        ], 201);

        $response->header('Cache-Control', 'no-cache, no-store, must-revalidate');

        return $response;
    }

    /**
     * Page-specific assets only. review-form / media-upload / rating-input and
     * their configs come from Assets, MediaUploadHooks and RatingDisplayHooks,
     * which see this request as a product page (impersonate_product_page()).
     */
    public function enqueue_assets(): void {
        if (!get_query_var('yayrev_new_review_page')) {
            return;
        }

        // Field-label styling - on product pages ReviewDisplayHooks enqueues it
        // alongside the review list, which this page doesn't render.
        wp_enqueue_style(
            'yayrev-review-display',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-display.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_style(
            'yayrev-new-review-page',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/new-review-page.css',
            ['yayrev-review-form', 'yayrev-success-state'],
            YAYREV_VERSION
        );

        // Owns the picker's render-swap flow and the AJAX-submit notice, so it's
        // needed in both entry modes.
        wp_enqueue_script(
            'yayrev-new-review-page',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/new-review-page.js',
            ['yayrev-review-form', 'yayrev-success-state'],
            YAYREV_VERSION,
            true
        );

        if (!$this->get_context_product_id()) {
            wp_enqueue_script(
                'yayrev-review-product-picker',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/review-product-picker.js',
                ['yayrev-review-form'],
                YAYREV_VERSION,
                true
            );
        }

        // One config for the page: its presence is what switches review-form.js
        // into AJAX-submit mode (never set on a real product page).
        wp_localize_script('yayrev-review-form', 'yayrevNewReviewConfig', $this->rating_link_config() + [
            'searchUrl'  => rest_url('yayrev/v1/widgets/products/search'),
            'renderUrl'  => rest_url('yayrev/v1/widgets/review-form/render'),
            'submitUrl'  => rest_url('yayrev/v1/widgets/review-form/submit-new-review'),
            'restNonce'  => wp_create_nonce('wp_rest'),
            'minChars'   => 2,
            'debounceMs' => 300,
            'i18n'       => [
                'genericError'  => __('Something went wrong. Please try again.', 'yay-customer-reviews-woocommerce'),
                'hint'          => __('Type at least 2 characters to search.', 'yay-customer-reviews-woocommerce'),
                'searching'     => __('Searching...', 'yay-customer-reviews-woocommerce'),
                'noResults'     => __('No products found.', 'yay-customer-reviews-woocommerce'),
                'error'         => __("Couldn't load products. Please try again.", 'yay-customer-reviews-woocommerce'),
                'rateLimited'   => __('Too many searches. Please wait a moment and try again.', 'yay-customer-reviews-woocommerce'),
                'retry'         => __('Retry', 'yay-customer-reviews-woocommerce'),
                'changeProduct' => __('Change product', 'yay-customer-reviews-woocommerce'),
                'selectProduct' => __('results, use arrow keys to select', 'yay-customer-reviews-woocommerce'),
                'loadingForm'   => __('Loading review form...', 'yay-customer-reviews-woocommerce'),
                'formError'     => __("Couldn't load the review form for this product.", 'yay-customer-reviews-woocommerce'),
                'chooseAnother' => __('Choose another product', 'yay-customer-reviews-woocommerce'),
                'successTitle'  => __('Thank you for your review!', 'yay-customer-reviews-woocommerce'),
                'successText'   => __('Your feedback helps other customers make informed decisions.', 'yay-customer-reviews-woocommerce'),
                'pendingText'   => __("Your review will appear once it's approved.", 'yay-customer-reviews-woocommerce'),
                'writeAnother'  => __('Write another review', 'yay-customer-reviews-woocommerce'),
                'ratingSaving'  => __('Saving your rating…', 'yay-customer-reviews-woocommerce'),
                /* translators: %d: the star rating, 1 to 5 */
                'ratingSaved'   => __('Thanks! Your %d-star rating is saved.', 'yay-customer-reviews-woocommerce'),
                'ratingAddMore' => __('Add a few words or photos to help other shoppers.', 'yay-customer-reviews-woocommerce'),
                'ratingFailed'  => __("We couldn't save your rating. Choose your stars and press Submit review.", 'yay-customer-reviews-woocommerce'),
                'linkExpired'   => __('This rating link has expired. You can still write a review below.', 'yay-customer-reviews-woocommerce'),
                'alreadyReviewed' => __("You've already reviewed this product.", 'yay-customer-reviews-woocommerce'),
                'updateReview'  => __('Update review', 'yay-customer-reviews-woocommerce'),
            ],
        ]);
    }

    /**
     * The rating link's part of yayrevNewReviewConfig: ratingLink when the page has a valid link, ratingLinkExpired when it had a bad one.
     */
    private function rating_link_config(): array {
        $context = $this->get_rating_link_context($this->get_context_product_id() ?? 0);
        if (!$context) {
            return ['ratingLinkExpired' => $this->rating_link_invalid];
        }

        $product_id = (int) $context['link']['product']->get_id();
        $types      = yayrev_container()->get(RatingTypeService::class);
        $levels     = $types->correct_levels((int) ($types->get_for_product($product_id)['levels'] ?? 5));
        $review     = $context['review'];
        $adds_new   = $review && yayrev_container()->get(RatingLinkService::class)->adds_new_review($review);
        $rating     = (int) $context['link']['rating'];
        $existing   = null;

        if ($review && !$adds_new) {
            $review_rating = (int) get_comment_meta((int) $review->comment_ID, 'rating', true);
            $existing      = [
                'hasText' => trim($review->comment_content) !== '',
                'content' => $review->comment_content,
                'title'   => \YayRev\Models\ReviewMeta::for_review((int) $review->comment_ID)->get_title(),
                'level'   => $review_rating > 0 ? $types->wc_rating_to_level($review_rating, $levels) : 0,
            ];
        }

        return [
            'ratingLink' => [
                'args'      => $context['args'],
                'rating'    => $rating,
                'level'     => $rating > 0 ? $types->wc_rating_to_level($rating, $levels) : 0,
                'saveUrl'   => rest_url('yayrev/v1/rating-links/save'),
                'updateUrl' => rest_url('yayrev/v1/rating-links/update'),
                'review'    => $existing,
                'addsNew'   => $adds_new,
            ],
        ];
    }

    /**
     * The review the page's yayrev_edit link asks to edit: the review when the current
     * user may edit it, the reason when not, or null without a link for this product.
     *
     * @return \WP_Comment|\WP_Error|null
     */
    private function get_edit_review(int $product_id) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; can_edit_review() checks the author
        $review_id = isset($_GET['yayrev_edit']) ? absint(wp_unslash($_GET['yayrev_edit'])) : 0;
        $review    = $review_id > 0 ? get_comment($review_id) : null;
        if (!$review instanceof \WP_Comment || (int) $review->comment_post_ID !== $product_id) {
            return null;
        }

        $can_edit = yayrev_container()->get(ReviewReplyService::class)->can_edit_review($review_id);

        return $can_edit === true ? $review : $can_edit;
    }

    /** Return the shareable URL for the new-review page. */
    public static function get_new_review_url(?int $product_id = null): string {
        $url = home_url('/reviews/new');
        return $product_id ? add_query_arg('product_id', $product_id, $url) : $url;
    }
}
