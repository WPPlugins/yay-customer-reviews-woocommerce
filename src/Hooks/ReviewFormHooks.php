<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\ReviewMeta;
use YayRev\Services\ReviewService;
use YayRev\Services\ReviewPurchaseService;
use YayRev\Services\ReviewLimitService;
use YayRev\Services\ReviewReplyService;
use YayRev\Services\ReviewDisplayService;
use YayRev\Support\AutoApproveEvaluator;
use YayRev\Support\Cache;
use YayRev\Support\ReviewValidationException;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * ReviewFormHooks - Hook into WooCommerce review form
 */
class ReviewFormHooks {
    private SettingsInterface $settings;
    private ReviewService $review_service;
    private ReviewPurchaseService $purchase_service;
    private ReviewLimitService $limit_service;
    private ?GeolocationService $geolocation_service = null;
    private ReviewDisplayService $display_service;
    private AutoApproveEvaluator $auto_approve_evaluator;

    public function __construct(SettingsInterface $settings, ReviewService $review_service, ReviewPurchaseService $purchase_service, ReviewLimitService $limit_service, ?GeolocationService $geolocation_service = null) {
        $this->settings = $settings;
        $this->review_service = $review_service;
        $this->purchase_service = $purchase_service;
        $this->limit_service = $limit_service;
        $this->geolocation_service = $geolocation_service;
        $this->display_service = new ReviewDisplayService($settings);
        $this->auto_approve_evaluator = new AutoApproveEvaluator();
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Add custom fields to review form
        add_action('comment_form_logged_in_after', [$this, 'render_custom_fields'], 4);
        add_action('comment_form_before_fields', [$this, 'render_custom_fields'], 4);

        // Allow empty comments when content is disabled/optional
        add_filter('allow_empty_comment', [$this, 'maybe_allow_empty_comment'], 10, 2);

        // Allow duplicate rating-only reviews (bypass WordPress duplicate check)
        add_filter('duplicate_comment_id', [$this, 'allow_duplicate_rating_only'], 10, 2);

        // WP core's own exact-content duplicate check (wp_allow_comment()) runs after
        // preprocess_comment and calls its own raw wp_die() — intercept it for product
        // reviews so it gets the same themed redirect as our validate_review() checks.
        add_action('comment_duplicate_trigger', [$this, 'handle_core_duplicate_comment']);

        // Validate review before saving
        add_filter('preprocess_comment', [$this, 'validate_review']);

        // Control review approval based on plugin setting
        add_filter('pre_comment_approved', [$this, 'set_approval_status'], 10, 2);

        // Persist rating meta as early as possible so every comment_post consumer
        // (admin notification, rewards, AI summary, badges) sees it. WooCommerce core
        // only writes rating from $_POST (classic form); JSON/REST inserts carry the
        // value in yayrev_rating instead and would otherwise land after this cascade.
        add_action('comment_post', [$this, 'persist_rating_meta'], 1, 3);

        // Save review meta
        add_action('comment_post', [$this, 'save_review_meta'], 10, 3);

        // Add review content length attribute
        add_filter('comment_form_field_comment', [$this, 'modify_comment_field']);
        add_filter('comment_form_field_comment', [$this, 'render_before_comment_field'], 11);

        // GDPR checkbox (render before submit button)
        add_filter('comment_form_submit_button', [$this, 'render_gdpr_before_submit'], 4);

        // Add anonymous checkbox to review form
        add_filter('comment_form_submit_button', [$this, 'render_anonymous_checkbox'], 5);

        // Modify guest name/email fields based on plugin settings (product pages only)
        // Hook both the array filter and the per-field filters (fired later) to survive any overrides
        add_filter('comment_form_default_fields', [$this, 'modify_guest_field_requirements']);
        add_filter('comment_form_field_author', [$this, 'modify_author_field'], 99);
        add_filter('comment_form_field_email', [$this, 'modify_email_field'], 99);

        // Disable WP's built-in name/email validation on product pages so we can do per-field validation
        add_filter('option_require_name_email', [$this, 'maybe_disable_wp_name_email_require']);

        // Drive "guests may review" from the plugin setting instead of WP's comment_registration option
        add_filter('option_comment_registration', [$this, 'maybe_override_comment_registration']);
    }

    /**
     * Allow empty comments for reviews when content is disabled or optional
     */
    public function maybe_allow_empty_comment(bool $allow, array $comment_data): bool {
        // Only for product reviews
        if (!$this->is_review_submission($comment_data)) {
            return $allow;
        }

        // Allow empty if content is disabled or optional
        if (!$this->review_service->is_content_enabled() || !$this->review_service->is_content_required()) {
            return true;
        }

        return $allow;
    }

    /**
     * Render custom fields (title + GDPR)
     */
    public function render_custom_fields(): void {
        // Only on product pages with reviews enabled
        if (!$this->is_product_review_form()) {
            return;
        }

        do_action('yayrev_before_custom_fields');

        $this->render_purchase_variation_field();

        do_action('yayrev_after_custom_fields');
    }

    /**
     * Render title field
     */
    public function render_before_comment_field(string $field): string {
        // Only on product pages with reviews enabled
        if (!$this->is_product_review_form()) {
            return $field;
        }

        // Title field
        if ($this->review_service->is_title_enabled()) {
            ob_start();
            $this->render_title_field();
            $title_field_html = ob_get_clean();
            $field = $title_field_html . $field;
        }

        return $field;
        
    }

    /**
     * Render title field
     */
    private function render_title_field(): void {
        $args = [
            'required' => $this->review_service->is_title_required(),
            'max_length' => $this->review_service->get_title_max_length(),
            'placeholder' => $this->review_service->get_title_placeholder(),
            'value' => '',
        ];

        $args = apply_filters('yayrev_title_field_args', $args);

        yayrev_get_template('review-form/title-field.php', $args);
    }

    /**
     * Render GDPR checkbox (called separately)
     */
    public function render_gdpr_checkbox(): void {
        if (!$this->review_service->is_gdpr_enabled()) {
            return;
        }

        if (!$this->is_product_review_form()) {
            return;
        }

        $args = [
            'required' => $this->review_service->is_gdpr_required(),
            'text' => $this->review_service->get_gdpr_text(),
            'checked' => false,
        ];

        $args = apply_filters('yayrev_gdpr_checkbox_args', $args);

        yayrev_get_template('review-form/gdpr-checkbox.php', $args);
    }

    /**
     * Disable WP's built-in name+email requirement for product reviews so we can do per-field validation.
     * Covers both page renders (is_product()) and POST submissions (wp-comments-post.php).
     */
    public function maybe_disable_wp_name_email_require($value) {
        return $this->is_product_comment_context() ? '0' : $value;
    }

    /**
     * Override WP's comment_registration option for product reviews so the plugin's
     * "Allow Guest Reviews" setting decides whether guests can review, not the WP/WooCommerce
     * comment setting. comment_registration === '1' means guests are NOT allowed.
     */
    public function maybe_override_comment_registration($value) {
        if (!$this->is_product_comment_context()) {
            return $value;
        }
        return $this->is_guest_review_enabled() ? '' : '1';
    }

    /**
     * Whether the current request is a product review form render or submission.
     * Covers both page renders (is_product()) and POST submissions (wp-comments-post.php,
     * where is_product() is always false so we inspect the submitted post ID).
     */
    private function is_product_comment_context(): bool {
        if ($this->is_product_review_form()) {
            return true;
        }

        if (!empty($_POST['comment_post_ID'])) {
            return 'product' === get_post_type(absint($_POST['comment_post_ID']));
        }

        return false;
    }

    /**
     * Modify WP's default guest comment fields to reflect plugin name/email require settings.
     *
     * Because we return '0' from option_require_name_email, WP renders all fields without
     * required attributes or asterisks. We then add them back for whichever fields are required.
     */
    public function modify_guest_field_requirements(array $fields): array {
        if (!$this->is_product_review_form()) {
            return $fields;
        }

        $require_name  = $this->is_guest_name_required();
        $require_email = $this->is_guest_email_required();
        $optional_text = __('optional', 'yay-customer-reviews-woocommerce');

        if (isset($fields['author'])) {
            $fields['author'] = $require_name
                ? $this->make_field_required($fields['author'])
                : $this->make_field_optional($fields['author'], $optional_text);
        }

        if (isset($fields['email'])) {
            $fields['email'] = $require_email
                ? $this->make_field_required($fields['email'])
                : $this->make_field_optional($fields['email'], $optional_text);
        }

        return $fields;
    }

    /**
     * Per-field filter for author field — fires after comment_form_fields array filters
     */
    public function modify_author_field(string $html): string {
        if (!$this->is_product_review_form()) {
            return $html;
        }
        $require_name = $this->is_guest_name_required();
        $optional_text = __('optional', 'yay-customer-reviews-woocommerce');
        return $require_name
            ? $this->make_field_required($html)
            : $this->make_field_optional($html, $optional_text);
    }

    /**
     * Per-field filter for email field — fires after comment_form_fields array filters
     */
    public function modify_email_field(string $html): string {
        if (!$this->is_product_review_form()) {
            return $html;
        }
        $require_email = $this->is_guest_email_required();
        $optional_text = __('optional', 'yay-customer-reviews-woocommerce');
        return $require_email
            ? $this->make_field_required($html)
            : $this->make_field_optional($html, $optional_text);
    }

    /**
     * Add required attribute + asterisk to a WP comment field HTML string
     */
    private function make_field_required(string $html): string {
        // Add required="required" aria-required="true" to the <input> element
        $html = preg_replace(
            '/(<input\b[^>]*?)(\s*\/?>)/',
            '$1 required="required" aria-required="true"$2',
            $html
        ) ?? $html;

        // Append asterisk inside <label> before closing tag
        $html = preg_replace(
            '/(<label\b[^>]*>)(.*?)(<\/label>)/s',
            '$1$2 <span class="required" aria-hidden="true">*</span>$3',
            $html
        ) ?? $html;

        return $html;
    }

    /**
     * Ensure a WP comment field HTML string shows an "(optional)" hint and carries no
     * required indicators. WooCommerce renders no asterisk once we disable the name/email
     * requirement, so we add the hint instead of only converting an existing asterisk.
     */
    private function make_field_optional(string $html, string $optional_text): string {
        // Strip any required attributes that might exist
        $html = str_replace([' required="required"', " required='required'"], '', $html);
        $html = str_replace('aria-required="true"', 'aria-required="false"', $html);

        $optional_span = '<span class="optional">(' . esc_html($optional_text) . ')</span>';

        // If an asterisk span exists (custom themes), convert it to the optional hint.
        if (preg_match('/<span class=["\']required["\']/', $html)) {
            return preg_replace(
                '/<span class=["\']required["\'][^>]*>\s*\*\s*<\/span>/',
                $optional_span,
                $html
            ) ?? $html;
        }

        // Otherwise append the optional hint inside the first <label> (no asterisk to replace).
        return preg_replace(
            '/(<label\b[^>]*>)(.*?)(<\/label>)/s',
            '$1$2 ' . $optional_span . '$3',
            $html,
            1
        ) ?? $html;
    }

    /**
     * Validate review before saving
     */
    public function validate_review(array $comment_data): array {
        // Only validate product reviews
        if (!$this->is_review_submission($comment_data)) {
            return $comment_data;
        }

        // Email rating link: the author comes from the order, so guest-field and content checks don't apply.
        $is_rating_link = !empty($comment_data['yayrev_rating_link']);

        // Guest name/email per-field validation (WP's built-in check is disabled on product pages)
        if (empty($comment_data['user_id']) && !$is_rating_link) {
            $require_name  = $this->is_guest_name_required();
            $require_email = $this->is_guest_email_required();

            if ($require_name && empty(trim($comment_data['comment_author'] ?? ''))) {
                $this->die_with_validation_error(
                    __('Please enter your name.', 'yay-customer-reviews-woocommerce'),
                    'author_required'
                );
            }

            // Email must be valid when required; when optional, still reject a malformed value.
            $email = trim($comment_data['comment_author_email'] ?? '');
            if ($require_email && $email === '') {
                $this->die_with_validation_error(
                    __('Please enter a valid email address.', 'yay-customer-reviews-woocommerce'),
                    'email_required'
                );
            }
            if ($email !== '' && !is_email($email)) {
                $this->die_with_validation_error(
                    __('Please enter a valid email address.', 'yay-customer-reviews-woocommerce'),
                    'email_invalid'
                );
            }
        }

        // Handle empty content based on mode
        $content_empty = empty(trim($comment_data['comment_content'] ?? ''));

        if (!$this->review_service->is_content_enabled()) {
            // Content disabled: inject placeholder to bypass WordPress validation
            $comment_data['comment_content'] = ''; // Rating-only review placeholder
        } elseif ((!$this->review_service->is_content_required() || $is_rating_link) && $content_empty) {
            // Content optional and empty: inject placeholder
            $comment_data['comment_content'] = ''; // Rating-only review placeholder
        }

        // Gather form data
        $form_data = [
            'title' => $this->read_submitted_title($comment_data),
            'content' => $comment_data['comment_content'] ?? '',
            'gdpr_consent' => $this->read_submitted_gdpr_consent($comment_data),
        ];

        do_action('yayrev_before_validate_review', $form_data, $comment_data);

        // Apply custom validation filter
        $form_data = apply_filters('yayrev_review_form_data', $form_data, $comment_data);

        // Validate
        $result = $is_rating_link ? true : $this->review_service->validate($form_data);

        /**
         * Filters the validation result of a product review submission, after the
         * title, content and consent checks. Fired from ReviewFormHooks::validate_review()
         * on preprocess_comment, for the classic form and both REST submit routes.
         *
         * @param true|WP_Error $result       True when valid, or the errors so far.
         * @param array         $form_data    Title, content and GDPR consent read from the submission.
         * @param array         $comment_data Comment data passed to preprocess_comment.
         */
        $result = apply_filters('yayrev_review_validation_result', $result, $form_data, $comment_data);

        if (is_wp_error($result)) {
            $this->die_with_validation_errors($result);
        }

        $this->validate_purchase_selection($comment_data);

        $this->validate_single_review($comment_data);

        // Capture rating into comment_data so it's available in pre_comment_approved.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!$is_rating_link && isset($_POST['rating'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $comment_data['yayrev_rating'] = absint(wp_unslash($_POST['rating']));
        } elseif (!$is_rating_link) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $raw = file_get_contents('php://input');
            if (!empty($raw)) {
                $json = json_decode($raw, true);
                if (is_array($json) && isset($json['rating'])) {
                    $comment_data['yayrev_rating'] = absint($json['rating']);
                }
            }
        }

        // Capture uploaded file count for auto-approve evaluation.
        // Standard multipart form: read the count from $_FILES.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!empty($_FILES['yayrev_media']['name'][0])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $names = (array) wp_unslash($_FILES['yayrev_media']['name']);
            $comment_data['yayrev_media_count'] = count(array_filter($names, fn($n) => (string) $n !== ''));
        } elseif (!isset($comment_data['yayrev_media_count'])) {
            $comment_data['yayrev_media_count'] = 0;
        }

        // Apply validated filter
        $comment_data = apply_filters('yayrev_validated_comment_data', $comment_data, $form_data);

        return $comment_data;
    }

    /**
     * Persist the rating meta before later comment_post consumers run.
     *
     * WooCommerce core writes the `rating` meta at priority 1, but only when the
     * rating arrives via $_POST (classic comment form). JSON/REST submissions carry
     * it in $comment_data['yayrev_rating'], so without this the meta is written after
     * the cascade and consumers (admin notification, rewards, AI summary, badges)
     * read an empty value as 0. Idempotent: skips when the meta already exists.
     */
    public function persist_rating_meta(int $comment_id, $comment_approved, array $comment_data): void {
        if (empty($comment_data['yayrev_rating'])) {
            return;
        }

        if (get_comment_meta($comment_id, 'rating', true) !== '') {
            return;
        }

        $rating = max(0, min(5, (int) $comment_data['yayrev_rating']));
        if ($rating > 0) {
            update_comment_meta($comment_id, 'rating', $rating);
        }
    }

    /**
     * Save review meta after comment is posted
     */
    public function save_review_meta(int $comment_id, $comment_approved, array $comment_data): void {
        // Only for product reviews
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        do_action('yayrev_before_save_review', $comment_id, $_POST);

        // Gather form data
        $form_data = [
            'title' => $this->read_submitted_title($comment_data),
            'gdpr_consent' => $this->read_submitted_gdpr_consent($comment_data),
        ];

        // Save meta
        $this->review_service->save_review_meta($comment_id, $form_data);

        $order_item_id = $this->read_submitted_order_item_id($comment_data);
        $user_id = (int) $comment->user_id;
        if ($user_id <= 0) {
            $user_id = get_current_user_id();
        }
        $tied = $order_item_id > 0 && $this->purchase_service->save_purchase_meta(
            $comment_id,
            $order_item_id,
            (int) $comment->comment_post_ID,
            $user_id
        );
        if (!$tied && (int) $comment->comment_parent === 0) {
            $this->purchase_service->tie_review_to_purchase(
                $comment_id,
                (int) $comment->comment_post_ID,
                (int) $comment->user_id,
                (string) $comment->comment_author_email,
                $this->read_submitted_int($comment_data, 'yayrev_link_order'),
                $this->read_submitted_int($comment_data, 'yayrev_link_item')
            );
        }

        // Invalidate rating cache for this product
        $product_id = (int) $comment->comment_post_ID;
        Cache::delete('avg_rating_' . $product_id);
        Cache::delete('rating_dist_' . $product_id);

        do_action('yayrev_after_save_review', $comment_id, $form_data);
    }

    /**
     * Modify comment textarea to add length attributes or hide it
     */
    public function modify_comment_field(string $field): string {
        if (!$this->is_product_review_form()) {
            return $field;
        }

        // If content is disabled, extract rating HTML and remove only textarea
        // WooCommerce concatenates rating + textarea into single field
        if (!$this->review_service->is_content_enabled()) {
            return $this->extract_rating_html($field);
        }

        $min_length = $this->review_service->get_content_min_length();
        $max_length = $this->review_service->get_content_max_length();
        $is_required = $this->review_service->is_content_required();
        $is_rating_required = $this->review_service->is_rating_required();

        // Add data attributes for JS validation
        $attributes = '';
        $attributes .= sprintf(' data-content-enabled="true" data-content-required="%s"', $is_required ? 'true' : 'false');

        if ($min_length > 0) {
            $attributes .= sprintf(' data-min-length="%d"', $min_length);
        }

        if ($max_length > 0) {
            $attributes .= sprintf(' data-max-length="%d" maxlength="%d"', $max_length, $max_length);
        }

        if (!empty($attributes)) {
            $field = str_replace('<textarea', '<textarea' . $attributes, $field);
        }

        // Process rating field if optional (target only comment-form-rating container)
        if (!$is_rating_required) {
            $field = $this->make_container_optional($field, 'comment-form-rating');
        }

        // Process content field if optional (target only comment-form-comment container)
        if (!$is_required) {
            $field = $this->make_container_optional($field, 'comment-form-comment');
        }

        // Add helper text for optional content with min length
        if (!$is_required && $min_length > 0) {
            $helper_text = sprintf(
                '<p class="yayrev-content-helper-text" data-yayrev-step="write">%s</p>',
                esc_html(
                    sprintf(
                        __('Review text is optional. If provided, it must be at least %d characters.', 'yay-customer-reviews-woocommerce'),
                        $min_length
                    )
                )
            );
            $field = $field . $helper_text;
        }

        return $field;
    }

    /**
     * Check if current page is product review form - true on a real product
     * page, or when /reviews/new is impersonating one.
     */
    private function is_product_review_form(): bool {
        return yayrev_is_product_page() && comments_open();
    }

    private function is_guest_review_enabled(): bool {
        return (bool) $this->settings->get('general.guest_review_enabled', true);
    }

    private function is_guest_name_required(): bool {
        $mode = (string) $this->settings->get('general.guest_required_fields', 'name_email');
        return in_array($mode, ['name_email', 'name_only'], true);
    }

    private function is_guest_email_required(): bool {
        $mode = (string) $this->settings->get('general.guest_required_fields', 'name_email');
        return in_array($mode, ['name_email', 'email_only'], true);
    }

    /**
     * Read a submitted field, preferring the value carried in $comment_data.
     *
     * The classic comment form posts these as yayrev_* fields, but REST/widget
     * submissions (popup/slider) never populate $_POST with them - they hand the
     * values over through the comment data instead (see
     * ReviewFormWidgetController::prepare_comment_data()). Reading $_POST alone
     * made every widget submission look like an empty title / unchecked consent /
     * unselected variation, which failed validation the shopper had already passed.
     *
     * @return mixed Raw submitted value, or null when the field was not submitted
     */
    private function read_submitted_value(array $comment_data, string $key) {
        if (array_key_exists($key, $comment_data)) {
            return $comment_data[$key];
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : null;
    }

    /**
     * Submitted review title, from either submission path
     */
    private function read_submitted_title(array $comment_data): string {
        $title = $this->read_submitted_value($comment_data, 'yayrev_title');

        return is_scalar($title) ? sanitize_text_field((string) $title) : '';
    }

    /**
     * Whether the GDPR consent box was ticked, from either submission path
     */
    private function read_submitted_gdpr_consent(array $comment_data): bool {
        $consent = $this->read_submitted_value($comment_data, 'yayrev_gdpr_consent');

        if ($consent === null) {
            return false;
        }

        // Classic form posts the checkbox value ("on"); the widget passes a boolean.
        return !in_array($consent, ['', '0', 'false', 0, false], true);
    }

    /**
     * Selected purchased variation order item, from either submission path
     */
    private function read_submitted_order_item_id(array $comment_data): int {
        return $this->read_submitted_int($comment_data, 'yayrev_purchase_order_item_id');
    }

    private function read_submitted_int(array $comment_data, string $key): int {
        $value = $this->read_submitted_value($comment_data, $key);

        return is_scalar($value) ? absint($value) : 0;
    }

    /**
     * Check if this is a review submission (not a reply)
     */
    private function is_review_submission(array $comment_data): bool {
        if (empty($comment_data['comment_post_ID'])) {
            return false;
        }

        // Replies have a parent - skip validation for them
        if (!empty($comment_data['comment_parent'])) {
            return false;
        }

        $post = get_post($comment_data['comment_post_ID']);

        return $post && $post->post_type === 'product';
    }

    /**
     * Render purchased variation dropdown field
     */
    private function render_purchase_variation_field(): void {
        if (!is_user_logged_in() || !$this->limit_service->asks_purchased_option()) {
            return;
        }

        global $product;
        if (!$product || yayrev_container()->get(NewReviewPageHooks::class)->get_rating_link_context((int) $product->get_id()) !== null) {
            return;
        }

        $user_id = get_current_user_id();
        $product_id = (int) $product->get_id();
        if ($user_id <= 0 || $product_id <= 0) {
            return;
        }

        $options = $this->purchase_service->get_purchased_variation_options($product_id, $user_id);
        $required = $this->purchase_service->is_purchase_dropdown_required($options, $product_id, $user_id);

        $selected = isset($_POST['yayrev_purchase_order_item_id'])
            ? absint(wp_unslash($_POST['yayrev_purchase_order_item_id']))
            : 0;

        $args = [
            'options' => $options,
            'selected' => $selected,
            'required' => $required,
        ] + $this->purchase_service->get_dropdown_texts();

        $reviewed = array_filter($options, static function ($option) {
            return !empty($option['reviewed']);
        });
        if ($selected === 0 && $options && count($reviewed) === count($options)) {
            $args['selected'] = (int) $options[0]['order_item_id'];
        }

        $args = apply_filters('yayrev_purchase_variation_field_args', $args, $product_id, $user_id);

        yayrev_get_template('review-form/purchase-variation.php', $args);

        foreach ($reviewed as $option) {
            $review = get_comment((int) $option['review_id']);
            if ($review instanceof \WP_Comment) {
                echo $this->render_already_reviewed($review, __('You already reviewed this option', 'yay-customer-reviews-woocommerce'), (int) $option['order_item_id']); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template
            }
        }
    }

    /**
     * The "already reviewed" panel that replaces the form for a logged-in customer whose
     * review limit is used up, or '' when they can still review (or a variable product
     * still offers its options under one per customer). With several reviews still open
     * for editing, a dropdown picks which one the panel shows.
     */
    public function get_already_reviewed_panel(\WC_Product $product, string $title = ''): string {
        $user = wp_get_current_user();
        if (!$user->ID || $this->limit_service->mode() === ReviewLimitService::MODE_NONE) {
            return '';
        }

        $product_id = (int) $product->get_id();
        $result     = $this->limit_service->check($product_id, (int) $user->ID, (string) $user->user_email);
        if (!is_wp_error($result) || $result->get_error_code() !== 'already_reviewed') {
            return '';
        }

        if ($product->is_type('variable') && $this->limit_service->mode() === ReviewLimitService::MODE_CUSTOMER
            && $this->limit_service->asks_purchased_option()
            && $this->purchase_service->get_purchased_variation_options($product_id, (int) $user->ID)) {
            return '';
        }

        $reviews = $this->limit_service->get_reviewer_reviews($product_id, (int) $user->ID, (string) $user->user_email);
        if (!$reviews) {
            return '';
        }

        $title         = $title !== '' ? $title : __('You already reviewed this product', 'yay-customer-reviews-woocommerce');
        $reply_service = yayrev_container()->get(ReviewReplyService::class);
        $editable      = array_values(array_filter($reviews, static function ($review) use ($reply_service) {
            return $reply_service->can_edit_review((int) $review->comment_ID) === true;
        }));
        if (count($editable) < 2) {
            return $this->render_already_reviewed($editable[0] ?? $reviews[0], $title);
        }

        return yayrev_get_template_html('review-form/reviewed-picker.php', [
            'product_id' => $product_id,
            'choices'    => array_map(function ($review) use ($title) {
                return [
                    'review_id' => (int) $review->comment_ID,
                    'label'     => $this->get_review_label($review),
                    'panel'     => $this->render_already_reviewed($review, $title),
                ];
            }, $editable),
        ]);
    }

    /**
     * Name a review by the start of its text (else its title, else its rating) and its date.
     */
    private function get_review_label(\WP_Comment $review): string {
        $rating = (int) get_comment_meta((int) $review->comment_ID, 'rating', true);
        $name   = $rating > 0
            /* translators: %d: star rating */
            ? sprintf(__('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $rating)
            : __('Review', 'yay-customer-reviews-woocommerce');

        foreach ([$review->comment_content, ReviewMeta::for_review((int) $review->comment_ID)->get_title()] as $text) {
            $text = trim(wp_strip_all_tags((string) $text, true));
            if ($text !== '') {
                $name = wp_html_excerpt($text, 50, '…');
                break;
            }
        }

        /* translators: 1: start of the review's text, 2: date of the review */
        $label = sprintf(__('%1$s - %2$s', 'yay-customer-reviews-woocommerce'), $name, yayrev_format_date($review->comment_date_gmt, 'absolute'));

        return (string) $review->comment_approved === '0' ? $label . ' · ' . __('Awaiting approval', 'yay-customer-reviews-woocommerce') : $label;
    }

    /**
     * Render the "already reviewed" panel for a review; with an order item, it stays hidden until that option is picked.
     */
    public function render_already_reviewed(\WP_Comment $review, string $title, int $order_item_id = 0): string {
        $can_edit = yayrev_container()->get(ReviewReplyService::class)->can_edit_review((int) $review->comment_ID) === true;

        return yayrev_get_template_html('review-form/already-reviewed.php', [
            'review'        => $review,
            'title'         => $title,
            'edit_url'      => $can_edit ? add_query_arg('yayrev_edit', (int) $review->comment_ID, NewReviewPageHooks::get_new_review_url((int) $review->comment_post_ID)) : '',
            'order_item_id' => $order_item_id,
        ]);
    }

    /**
     * Validate purchased variation selection
     */
    private function validate_purchase_selection(array $comment_data): void {
        $user_id = get_current_user_id();
        if ($user_id <= 0 || !empty($comment_data['yayrev_rating_link'])) {
            return;
        }

        $product_id = (int) ($comment_data['comment_post_ID'] ?? 0);
        if ($product_id <= 0) {
            return;
        }

        $order_item_id = $this->read_submitted_order_item_id($comment_data);

        $options = $this->purchase_service->get_purchased_variation_options($product_id, $user_id);
        $required = $this->purchase_service->is_purchase_dropdown_required($options, $product_id, $user_id);

        if ($required && $order_item_id === 0) {
            $this->die_with_validation_error(
                $this->purchase_service->get_dropdown_texts()['required_message'],
                'purchase_variation_required'
            );
        }

        if ($order_item_id > 0) {
            $result = $this->purchase_service->validate_purchase_selection($order_item_id, $product_id, $user_id);
            if (is_wp_error($result)) {
                $this->die_with_validation_errors($result);
            }
        }
    }

    /**
     * Prevent duplicate reviews
     *
     * Identifies the reviewer by user ID (logged-in) or email (guest).
     * Per customer: one review of the product, or of each option bought. Per
     * purchase: one review for each purchase of the product (ReviewLimitService).
     */
    private function validate_single_review(array $comment_data): void {
        if (!$this->settings->get('general.single_review', false)) {
            return;
        }

        $product_id = (int) ($comment_data['comment_post_ID'] ?? 0);
        if ($product_id <= 0) {
            return;
        }

        $user_id = get_current_user_id();
        $email   = sanitize_email($comment_data['comment_author_email'] ?? '');

        if ($user_id <= 0 && empty($email)) {
            return;
        }

        if ($user_id > 0) {
            $user  = get_userdata($user_id);
            $email = $user ? (string) $user->user_email : $email;
        }

        $result = $this->limit_service->check($product_id, $user_id, (string) $email, $this->read_submitted_order_item_id($comment_data));
        if (is_wp_error($result)) {
            $this->die_with_validation_error($result->get_error_message(), $result->get_error_code());
        }
    }

    /**
     * Catch WP core's own exact-content duplicate-comment guard (wp_allow_comment())
     * for product reviews and route it through our themed redirect instead of letting
     * core's raw wp_die() fire.
     */
    public function handle_core_duplicate_comment(array $commentdata): void {
        $product_id = isset($commentdata['comment_post_ID']) ? absint($commentdata['comment_post_ID']) : 0;

        if (!$product_id || 'product' !== get_post_type($product_id)) {
            return;
        }

        $this->die_with_validation_error(
            __('You have already submitted a review for this product.', 'yay-customer-reviews-woocommerce'),
            'duplicate_comment'
        );
    }

    /**
     * Stop submission with a single validation message/code.
     *
     * @param string $code Machine-readable error code (e.g. 'author_required') so
     *                      an AJAX caller can map it to a form field.
     */
    private function die_with_validation_error(string $message, string $code = 'validation_error'): void {
        $this->die_with_validation_errors(new WP_Error($code, $message));
    }

    /**
     * Stop submission with one or more validation errors.
     *
     * Throws (instead of exiting) when yayrev_review_ajax_submit_context() is
     * true - both REST submit routes (/reviews/new and the Pro widget) run the
     * insertion through yayrev_run_review_submission() and turn the exception
     * into RestGuards::validation_error_response(). Otherwise: wc_add_notice() +
     * themed redirect + exit, using only the first error's message.
     */
    private function die_with_validation_errors(WP_Error $errors): void {
        if (yayrev_review_ajax_submit_context()) {
            throw new ReviewValidationException($errors);
        }

        $message = $errors->get_error_message();

        if (!function_exists('wc_add_notice')) {
            wp_die(
                '<p><strong>' . esc_html__('Error:', 'yay-customer-reviews-woocommerce') . '</strong> ' . esc_html($message) . '</p>',
                esc_html__('Review Submission Error', 'yay-customer-reviews-woocommerce'),
                [
                    'response' => 200,
                    'back_link' => true,
                ]
            );
            return;
        }

        // Guests without an existing WC session cookie never get their notice
        // persisted (WC_Session_Handler::save_data() is a no-op without one) —
        // force the cookie so the notice survives the redirect.
        if (function_exists('WC') && WC()->session && !WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }

        wc_add_notice($message, 'error');

        $product_id = isset($_POST['comment_post_ID']) ? absint(wp_unslash($_POST['comment_post_ID'])) : 0;
        $redirect   = $product_id ? get_permalink($product_id) : '';

        if (!$redirect) {
            $redirect = wp_get_referer() ?: home_url('/');
        }

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Set review approval status based on plugin setting
     *
     * @param int|string $approved Current approval status (0, 1, 'spam', 'trash')
     * @param array      $comment_data Comment data
     * @return int|string Modified approval status
     */
    public function set_approval_status($approved, array $comment_data) {
        // Only modify product reviews
        if (!$this->is_review_submission($comment_data)) {
            return $approved;
        }

        // Don't override spam/trash decisions
        if ($approved === 'spam' || $approved === 'trash') {
            return $approved;
        }

        // Auto-approve for guest reviewers when conditions are met
        if (get_current_user_id() <= 0) {
            $auto_approve = $this->settings->get('general.auto_approve', []);
            if (!empty($auto_approve['enabled'])) {
                $groups = $auto_approve['groups'] ?? [];
                if (!empty($groups) && $this->auto_approve_evaluator->should_auto_approve($comment_data, $groups)) {
                    return 1;
                }
            }
        }

        // If plugin setting requires approval, keep WordPress decision
        if ($this->review_service->requires_approval()) {
            return $approved;
        }

        // Auto-approve when require_approval is disabled
        return 1;
    }

    /**
     * Allow duplicate rating-only reviews
     *
     * WordPress blocks comments with identical content. Rating-only reviews
     * use placeholder "-" which triggers duplicate detection.
     *
     * @param int|null   $dupe_id Duplicate comment ID (0 if no duplicate)
     * @param array $commentdata Comment data being submitted
     * @return int|null Modified duplicate ID (0 to allow)
     */
    public function allow_duplicate_rating_only(?int $dupe_id, array $commentdata): ?int {
        // No duplicate found, nothing to do
        if ($dupe_id === 0) {
            return $dupe_id;
        }

        // Only for product reviews
        if (!$this->is_review_submission($commentdata)) {
            return $dupe_id;
        }

        // Check if this is a rating-only review (placeholder content)
        $content = trim($commentdata['comment_content'] ?? '');
        if ($content === '-' || $content === '') {
            // Allow rating-only reviews even if "duplicate"
            return 0;
        }

        return $dupe_id;
    }

    /**
     * Make a specific container optional (remove required attributes and asterisk)
     *
     * Uses preg_replace_callback to target only the specified container class,
     * leaving other fields untouched.
     *
     * @param string $html Full HTML containing multiple fields
     * @param string $container_class The container class to target (e.g., 'comment-form-rating')
     * @return string Modified HTML with optional indicators for specified container only
     */
    private function make_container_optional(string $html, string $container_class): string {
        $optional_text = __('optional', 'yay-customer-reviews-woocommerce');

        // Match the specific container (div or p) with the given class
        // Pattern captures: opening tag + content + closing tag
        $pattern = '/(<(?:div|p)[^>]*class=["\'][^"\']*' . preg_quote($container_class, '/') . '[^"\']*["\'][^>]*>)(.*?)(<\/(?:div|p)>)/s';

        return preg_replace_callback($pattern, function ($matches) use ($optional_text) {
            $opening_tag = $matches[1];
            $content = $matches[2];
            $closing_tag = $matches[3];

            // Remove HTML5 required attributes from content
            $content = str_replace(' required="required"', '', $content);
            $content = preg_replace('/\s+required(?=[>\s])/', '', $content);
            $content = str_replace(' aria-required="true"', ' aria-required="false"', $content);

            // Replace required asterisk with optional text
            $content = preg_replace(
                '/<span class=["\']required["\']>\s*\*\s*<\/span>/',
                '<span class="optional">(' . esc_html($optional_text) . ')</span>',
                $content
            );
            $content = preg_replace(
                '/\s*<abbr class=["\']required["\'][^>]*>\s*\*\s*<\/abbr>/',
                '<span class="optional">(' . esc_html($optional_text) . ')</span>',
                $content
            );

            return $opening_tag . $content . $closing_tag;
        }, $html) ?? $html;
    }

    /**
     * Extract rating HTML from comment field
     *
     * WooCommerce concatenates rating selector + textarea into single field.
     * This extracts only the rating portion when content is disabled.
     *
     * @param string $field Full comment field HTML
     * @return string Rating HTML only (or empty if not found)
     */
    private function extract_rating_html(string $field): string {
        // Pattern: extract everything before the comment-form-comment paragraph
        // WooCommerce structure: <div class="comment-form-rating">...</div><p class="comment-form-comment">...</p>
        if (preg_match('/^(.*?)(<p[^>]*class=["\'][^"\']*comment-form-comment[^"\']*["\'][^>]*>)/s', $field, $matches)) {
            return trim($matches[1]);
        }

        // Fallback: try to find rating div directly
        if (preg_match('/(<div[^>]*class=["\'][^"\']*comment-form-rating[^"\']*["\'][^>]*>.*?<\/div>)/s', $field, $matches)) {
            return $matches[1];
        }

        // No rating found, return empty (content disabled with no rating)
        return '';
    }

    /**
     * Render GDPR checkbox before submit button
     */
    public function render_gdpr_before_submit(string $submit_button): string {
        if (!yayrev_is_product_page()) {
            return $submit_button;
        }

        // Capture GDPR checkbox HTML
        ob_start();
        $this->render_gdpr_checkbox();
        $gdpr_html = ob_get_clean();

        return $gdpr_html . $submit_button;
    }

    /**
     * Render anonymous checkbox on review form
     */
    public function render_anonymous_checkbox(string $submit_button): string {
        // Product pages, or /reviews/new rendering for a resolved product (see
        // yayrev_is_product_page()).
        if (!yayrev_is_product_page()) {
            return $submit_button;
        }

        // Check if anonymous reviews are allowed
        if (!$this->display_service->is_anonymous_allowed()) {
            return $submit_button;
        }

        $anonymous_text = $this->display_service->get_anonymous_text();

        ob_start();
        yayrev_get_template('review-form/anonymous-checkbox.php', [
            'anonymous_text' => $anonymous_text,
        ]);
        $anonymous_html = ob_get_clean();

        return $anonymous_html . $submit_button;
    }
}
