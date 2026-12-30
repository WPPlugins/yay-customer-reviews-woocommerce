<?php
namespace YayRev\Services;

use WP_Error;
use YayRev\Hooks\NewReviewPageHooks;
use YayRev\Support\Cache;
use YayRev\Models\ReviewMeta;
use YayRev\Repositories\ReviewRepository;

defined('ABSPATH') || exit;

/**
 * Signed one-click rating links for review request emails.
 *
 * @since 1.5.0
 */
class RatingLinkService {

    public const ARG_PRODUCT = 'product_id';
    public const ARG_STAR    = 'yayrev_star';
    public const ARG_ORDER   = 'yayrev_ro';
    public const ARG_EXPIRES = 'yayrev_rx';
    public const ARG_TOKEN   = 'yayrev_rt';

    private const LIFETIME_DAYS = 30;

    private const LOCK_SECONDS = 30;

    private PurchaseQueryService $purchases;
    private RatingTypeService $rating_types;
    private ReviewRepository $reviews;
    private ReviewService $review_service;
    private MediaService $media;
    private ?ReviewLimitService $limits;

    /**
     * @param PurchaseQueryService $purchases      Purchase lookups (HPOS-safe).
     * @param RatingTypeService    $rating_types   Product rating types.
     * @param ReviewRepository     $reviews        Rating caches.
     * @param ReviewService        $review_service Title, text and consent rules.
     * @param MediaService         $media          Review photo and video uploads.
     * @param ReviewLimitService   $limits         Which review a link's order already has.
     */
    public function __construct(
        PurchaseQueryService $purchases,
        RatingTypeService $rating_types,
        ReviewRepository $reviews,
        ReviewService $review_service,
        MediaService $media,
        ?ReviewLimitService $limits = null
    ) {
        $this->purchases      = $purchases;
        $this->rating_types   = $rating_types;
        $this->reviews        = $reviews;
        $this->review_service = $review_service;
        $this->media          = $media;
        $this->limits         = $limits;
    }

    /**
     * Whether one star can rate this product. A rating type with criteria needs every criterion rated.
     *
     * @param \WC_Product $product Product.
     * @return bool
     * @since 1.5.0
     */
    public function supports(\WC_Product $product): bool {
        return true;
    }

    /**
     * Build the /reviews/new link that rates a product from an order's email.
     *
     * @param \WC_Product $product Product to rate.
     * @param \WC_Order   $order   Order the email was sent for.
     * @param int         $rating  WooCommerce rating, 1-5.
     * @return string
     * @since 1.5.0
     */
    public function star_url(\WC_Product $product, \WC_Order $order, int $rating): string {
        return add_query_arg([self::ARG_STAR => yayrev_sanitize_rating($rating)] + $this->signed_args($product, $order), NewReviewPageHooks::get_new_review_url((int) $product->get_id()));
    }

    /**
     * Build the /reviews/new link that opens the review form for a product from an order's email, with no star picked.
     *
     * @param \WC_Product $product Product to review.
     * @param \WC_Order   $order   Order the email was sent for.
     * @param int         $item_id Order line whose option the form preselects, 0 for none.
     * @return string
     * @since 1.5.0
     */
    public function write_url(\WC_Product $product, \WC_Order $order, int $item_id = 0): string {
        $args = $this->signed_args($product, $order);
        if ($item_id > 0) {
            $args['yayrev_order_item_id'] = $item_id;
        }

        return add_query_arg($args, NewReviewPageHooks::get_new_review_url((int) $product->get_id()));
    }

    /**
     * The order, expiry and signature every link carries.
     */
    private function signed_args(\WC_Product $product, \WC_Order $order): array {
        $order_id = (int) $order->get_id();
        $expires  = time() + self::LIFETIME_DAYS * DAY_IN_SECONDS;

        return [
            self::ARG_ORDER   => $order_id,
            self::ARG_EXPIRES => $expires,
            self::ARG_TOKEN   => $this->sign($order_id, (int) $product->get_id(), $expires),
        ];
    }

    /**
     * Check a rating link's arguments.
     *
     * @param array $args       Query or request arguments (product_id, yayrev_star, yayrev_ro, yayrev_rx, yayrev_rt).
     * @param bool  $needs_star Whether the link must carry a star; a link without one has rating 0.
     * @return array{order: \WC_Order, product: \WC_Product, rating: int}|null Null when forged, expired, not bought or without a 1-5 star it needs.
     * @since 1.5.0
     */
    public function verify(array $args, bool $needs_star = true): ?array {
        $product_id = absint($args[self::ARG_PRODUCT] ?? 0);
        $order_id   = absint($args[self::ARG_ORDER] ?? 0);
        $expires    = absint($args[self::ARG_EXPIRES] ?? 0);
        $token      = is_string($args[self::ARG_TOKEN] ?? null) ? $args[self::ARG_TOKEN] : '';
        $rating     = absint($args[self::ARG_STAR] ?? 0);

        if (!$product_id || !$order_id || !$expires || $token === '' || $rating > 5 || ($needs_star && $rating < 1)) {
            return null;
        }

        if (!hash_equals($this->sign($order_id, $product_id, $expires), $token) || $expires < time()) {
            return null;
        }

        $order   = wc_get_order($order_id);
        $product = wc_get_product($product_id);
        if (!$order instanceof \WC_Order || !$product instanceof \WC_Product || $product->get_status() !== 'publish' || !comments_open($product_id) || ($needs_star && !$this->supports($product))) {
            return null;
        }

        // The digest signs every product with its newest order, so check the customer's purchases, not this one order.
        $bought = $this->limits
            ? count($this->limits->get_purchase_units($product_id, (int) $order->get_customer_id(), (string) $order->get_billing_email(), ReviewLimitService::UNIT_ORDER))
            : $this->purchases->count_orders_for_customer_product(
                (int) $order->get_customer_id(),
                (string) $order->get_billing_email(),
                $product_id,
                array_merge(wc_get_is_paid_statuses(), ['refunded'])
            );
        if ($bought < 1) {
            return null;
        }

        return [
            'order'   => $order,
            'product' => $product,
            'rating'  => $rating,
        ];
    }

    /**
     * Save a verified link's rating: a new rating-only review, or the new rating on the customer's existing review.
     *
     * @param array{order: \WC_Order, product: \WC_Product, rating: int} $link Result of verify().
     * @return array{review_id: int, created: bool, status: string}|WP_Error
     * @throws \YayRev\Support\ReviewValidationException When review validation rejects the insert.
     * @since 1.5.0
     */
    public function save_rating(array $link) {
        $order      = $link['order'];
        $product_id = (int) $link['product']->get_id();
        $rating     = (int) $link['rating'];

        return $this->locked((int) $order->get_id(), $product_id, function () use ($order, $product_id, $rating) {
            $existing = $this->find_review($product_id, $order);
            if ($existing) {
                $review_id = (int) $existing->comment_ID;
                // A written review keeps its rating; the shopper changes it on the form, not with an email star.
                if (trim($existing->comment_content) !== '') {
                    return $this->result($review_id, false);
                }
                $this->apply_status($review_id, $this->moderated_status($existing, $existing->comment_content, $rating, count(ReviewMeta::for_review($review_id)->get_media_ids())));
                update_comment_meta($review_id, 'rating', $rating);
                $this->refresh_review($review_id, $product_id);

                return $this->result($review_id, false);
            }

            return $this->insert_rating($order, $product_id, $rating);
        });
    }

    /**
     * Insert a review as the order's customer: rating only from a star, or the whole review from a write link.
     *
     * @return array{review_id: int, created: bool, status: string}|WP_Error
     * @throws \YayRev\Support\ReviewValidationException When review validation rejects the insert.
     */
    private function insert_rating(\WC_Order $order, int $product_id, int $rating, int $item_id = 0, array $form = []) {
        $name = trim((string) $order->get_formatted_billing_full_name());
        $data = [
            'comment_post_ID'      => $product_id,
            'comment_content'      => (string) ($form['content'] ?? ''),
            'comment_type'         => 'review',
            'comment_parent'       => 0,
            'user_id'              => (int) $order->get_customer_id(),
            'comment_author'       => $name !== '' ? $name : __('Customer', 'yay-customer-reviews-woocommerce'),
            'comment_author_email' => (string) $order->get_billing_email(),
            'comment_author_url'   => '',
            'yayrev_rating'        => $rating,
            'yayrev_media_count'   => 0,
            'yayrev_rating_link'   => true,
            'yayrev_link_order'    => (int) $order->get_id(),
            'yayrev_link_item'     => $item_id,
        ];
        if ($form) {
            $data['yayrev_title']        = (string) $form['title'];
            $data['yayrev_gdpr_consent'] = $form['gdpr_consent'] ? '1' : '';
            $data['yayrev_criteria']     = $form['criteria'] ?? [];
        }

        // Rating several products from one email takes seconds; the route has its own rate limit.
        add_filter('wp_is_comment_flood', '__return_false', PHP_INT_MAX);
        try {
            $review_id = yayrev_run_review_submission(static function () use ($data) {
                return wp_new_comment(wp_slash($data), true);
            });
        } finally {
            remove_filter('wp_is_comment_flood', '__return_false', PHP_INT_MAX);
        }

        if (is_wp_error($review_id)) {
            return $review_id;
        }

        $this->refresh_review((int) $review_id, $product_id);

        return $this->result((int) $review_id, true);
    }

    /**
     * Add the shopper's title, text, photos and rating to the review their link saved.
     * A field left out of the request keeps its saved value.
     *
     * @param array{order: \WC_Order, product: \WC_Product, rating: int} $link   Result of verify().
     * @param array                                                     $fields comment, yayrev_title, yayrev_gdpr_consent, rating (WooCommerce 1-5, as the form's rating input submits it), yayrev_criteria.
     * @param array                                                     $files  Uploaded media, one array per file.
     * @return array{review_id: int, created: bool, status: string}|WP_Error
     * @since 1.5.0
     */
    public function update_review(array $link, array $fields, array $files = []) {
        $order      = $link['order'];
        $product_id = (int) $link['product']->get_id();

        $link_product = $link['product'];

        return $this->locked((int) $order->get_id(), $product_id, function () use ($order, $product_id, $link_product, $fields, $files) {
            $review = $this->find_review($product_id, $order, absint($fields['yayrev_link_item'] ?? 0));
            if ($review && !$this->adds_new_review($review)) {
                return $this->update_found_review($review, $fields, $files);
            }

            $checked = $this->check_fields($fields, $product_id, (string) $order->get_billing_email(), (int) $order->get_customer_id(), '', '');
            if (is_wp_error($checked)) {
                return $checked;
            }

            $rating = absint($fields['rating'] ?? 0);
            if ($rating < 1 && $this->review_service->is_rating_required() && $this->supports($link_product)) {
                return new WP_Error('rating_required', __('Please choose a rating.', 'yay-customer-reviews-woocommerce'));
            }

            $file_errors = $this->check_files($files, 0);
            if (is_wp_error($file_errors)) {
                return $file_errors;
            }

            // One insert with the text, so comment_post handlers see the whole review.
            return $this->insert_rating($order, $product_id, $rating > 0 ? yayrev_sanitize_rating($rating) : 0, absint($fields['yayrev_link_item'] ?? 0), $checked + ['criteria' => $this->submitted_criteria($fields)]);
        });
    }

    /**
     * Validate, moderate and write an update to the link's review, once its lock is held.
     *
     * @return array{review_id: int, created: bool, status: string}|WP_Error
     */
    private function update_found_review(\WP_Comment $review, array $fields, array $files) {
        $review_id  = (int) $review->comment_ID;
        $product_id = (int) $review->comment_post_ID;
        $meta       = ReviewMeta::for_review($review_id);

        $form_data = $this->check_fields($fields, $product_id, (string) $review->comment_author_email, (int) $review->user_id, (string) $review->comment_content, (string) $meta->get_title());
        if (is_wp_error($form_data)) {
            return $form_data;
        }

        $media_count = count($meta->get_media_ids());
        $file_errors = $this->check_files($files, $media_count);
        if (is_wp_error($file_errors)) {
            return $file_errors;
        }

        $submitted = absint($fields['rating'] ?? 0);
        $rating    = $submitted > 0 ? yayrev_sanitize_rating($submitted) : (int) get_comment_meta($review_id, 'rating', true);

        // Moderate before writing, so new text is never public on a review that is about to be held.
        $this->apply_status($review_id, $this->moderated_status($review, $form_data['content'], $rating, $media_count + count($files)));
        if ($rating > 0) {
            update_comment_meta($review_id, 'rating', $rating);
        }
        $updated = $this->refresh_review($review_id, $product_id, ['comment_content' => $form_data['content']]);
        if (is_wp_error($updated)) {
            return $updated;
        }

        $this->review_service->save_review_meta($review_id, $form_data);

        if ($files && !is_wp_error($this->media->handle_upload($review_id, $files))) {
            Cache::invalidate_media_overview();
        }

        return $this->result($review_id, false);
    }

    /**
     * Uploaded files the review can take on top of the ones it has.
     *
     * @return true|WP_Error
     */
    private function check_files(array $files, int $media_count) {
        if (!$files) {
            return true;
        }

        $media_errors = $this->media->validate_files($files);
        if (is_wp_error($media_errors)) {
            return $media_errors;
        }
        if ($media_count + count($files) > $this->media->get_max_file_count()) {
            /* translators: %d: maximum number of photos and videos */
            return new WP_Error('too_many_files', sprintf(__('You can add up to %d photos and videos.', 'yay-customer-reviews-woocommerce'), $this->media->get_max_file_count()));
        }

        return true;
    }

    /**
     * The submitted title, text and consent, over the saved ones, once the review rules accept them.
     *
     * @return array{title: string, content: string, gdpr_consent: bool}|WP_Error
     */
    private function check_fields(array $fields, int $product_id, string $email, int $user_id, string $saved_content, string $saved_title) {
        $content = array_key_exists('comment', $fields) ? $this->text_field($fields['comment']) : $saved_content;
        if (!$this->review_service->is_content_enabled()) {
            $content = '';
        }

        $consent   = $fields['yayrev_gdpr_consent'] ?? '';
        $form_data = [
            'title'        => array_key_exists('yayrev_title', $fields) ? sanitize_text_field($this->text_field($fields['yayrev_title'])) : $saved_title,
            'content'      => $content,
            'gdpr_consent' => is_scalar($consent) && !in_array($consent, ['', '0', 'false', 0, false], true),
        ];
        $comment_data = [
            'comment_post_ID'      => $product_id,
            'comment_type'         => 'review',
            'comment_parent'       => 0,
            'comment_content'      => $content,
            'comment_author_email' => $email,
            'user_id'              => $user_id,
            'yayrev_rating_link'   => true,
            'yayrev_criteria'      => $this->submitted_criteria($fields),
        ];

        // So third-party validators see these edits too.
        $form_data = apply_filters('yayrev_review_form_data', $form_data, $comment_data);
        $errors    = apply_filters('yayrev_review_validation_result', $this->review_service->validate($form_data), $form_data, $comment_data);

        return is_wp_error($errors) ? $errors : $form_data;
    }

    /**
     * The order customer's latest review of the product, by account or by email for a guest order.
     *
     * @param int       $product_id Product ID.
     * @param \WC_Order $order      Order the link was sent for.
     * @param int       $item_id    Order line the link is for, 0 for the whole product.
     * @return \WP_Comment|null
     * @since 1.5.0
     */
    public function find_review(int $product_id, \WC_Order $order, int $item_id = 0): ?\WP_Comment {
        if (!$this->limits) {
            return $this->find_latest_review($product_id, $order);
        }

        $user_id = (int) $order->get_customer_id();
        $email   = (string) $order->get_billing_email();
        $reviews = $this->limits->get_reviewer_reviews($product_id, $user_id, $email);
        // An option line has its own review (the line's, or one of the same option), or none yet.
        if ($item_id > 0) {
            $item      = $order->get_item($item_id);
            $variation = $item instanceof \WC_Order_Item_Product ? (int) $item->get_variation_id() : 0;
            foreach ($reviews as $review) {
                $meta = ReviewMeta::for_review((int) $review->comment_ID);
                if ((int) $meta->get(ReviewMeta::PURCHASE_ORDER_ITEM_ID, 0) === $item_id
                    || (!$this->limits->is_per_purchase() && $variation > 0 && (int) $meta->get(ReviewMeta::PURCHASE_VARIATION_ID, 0) === $variation)) {
                    return $review;
                }
            }

            return null;
        }

        foreach ($reviews as $review) {
            if ((int) ReviewMeta::for_review((int) $review->comment_ID)->get(ReviewMeta::PURCHASE_ORDER_ID, 0) === (int) $order->get_id()) {
                return $review;
            }
        }

        if ($this->limits->is_per_purchase() && $this->limits->units_in_order($this->limits->unreviewed_units($product_id, $user_id, $email), (int) $order->get_id())) {
            return null;
        }

        // Without a limit, a review from another order is not this order's: the link adds a new one.
        return $reviews && $this->limits->mode() !== ReviewLimitService::MODE_NONE ? $reviews[0] : null;
    }

    /**
     * Whether the link's form adds a review next to this one: no review limit, and this one is already written.
     *
     * @param \WP_Comment $review Result of find_review().
     * @return bool
     * @since 1.5.0
     */
    public function adds_new_review(\WP_Comment $review): bool {
        // A review with only stars is still waiting for the text of the link that saved it.
        return $this->limits && $this->limits->mode() === ReviewLimitService::MODE_NONE && trim($review->comment_content) !== '';
    }

    private function find_latest_review(int $product_id, \WC_Order $order): ?\WP_Comment {
        $args = [
            'post_id' => $product_id,
            'type'    => 'review',
            'status'  => 'all',
            'parent'  => 0,
            'orderby' => 'comment_date_gmt',
            'order'   => 'DESC',
            'number'  => 1,
        ];

        $found = [];
        if ((int) $order->get_customer_id() > 0) {
            $found = get_comments($args + ['user_id' => (int) $order->get_customer_id()]);
        }
        // A guest review left before the customer registered is matched by email. An empty email would match anyone.
        $email = (string) $order->get_billing_email();
        if (!$found && $email !== '') {
            $found = get_comments($args + ['author_email' => $email]);
        }

        return $found ? reset($found) : null;
    }

    /**
     * Run one order and product's save or update alone, so two requests can't both miss the review or pass the file limit.
     *
     * @return mixed What $callback returns, or a 409 WP_Error while another request holds the lock.
     */
    private function locked(int $order_id, int $product_id, callable $callback) {
        $lock = 'yayrev_rating_link_lock_' . $order_id . '_' . $product_id;
        if (!add_option($lock, time(), '', 'no')) {
            if ((int) get_option($lock) > time() - self::LOCK_SECONDS) {
                return new WP_Error('rating_link_busy', __('Your rating is already being saved.', 'yay-customer-reviews-woocommerce'), ['status' => 409]);
            }
            update_option($lock, time(), false);
        }

        try {
            return $callback();
        } finally {
            delete_option($lock);
        }
    }

    /**
     * The status WordPress and the store's rules give the review with its new text and rating, when that is
     * stricter than its current one: held, spam or trash. Never approves a review.
     *
     * @return string|null '0', 'spam' or 'trash', or null to keep the current status.
     */
    private function moderated_status(\WP_Comment $review, string $content, int $rating, int $media_count): ?string {
        $data = [
            'comment_post_ID'      => (int) $review->comment_post_ID,
            'comment_author'       => $review->comment_author,
            'comment_author_email' => $review->comment_author_email,
            'comment_author_url'   => $review->comment_author_url,
            'comment_author_IP'    => $review->comment_author_IP,
            'comment_agent'        => $review->comment_agent,
            'comment_content'      => $content,
            'comment_date_gmt'     => current_time('mysql', true),
            'comment_type'         => 'review',
            'comment_parent'       => 0,
            'user_id'              => (int) $review->user_id,
            'yayrev_rating'        => $rating,
            'yayrev_media_count'   => $media_count,
        ];

        // wp_check_comment_data()'s steps, except that the review itself never counts as the author's earlier approved comment.
        $approved = check_comment($review->comment_author, $review->comment_author_email, $review->comment_author_url, $content, $review->comment_author_IP, $review->comment_agent, 'review') ? 1 : 0;
        if ($approved === 1 && (string) get_option('comment_previously_approved') === '1' && !$this->has_other_approved_comment($review)) {
            $approved = 0;
        }
        if (wp_check_comment_disallowed_list($review->comment_author, $review->comment_author_email, $review->comment_author_url, $content, $review->comment_author_IP, $review->comment_agent)) {
            $approved = EMPTY_TRASH_DAYS ? 'trash' : 'spam';
        }
        $approved = apply_filters('pre_comment_approved', $approved, $data);
        if (is_wp_error($approved)) {
            return null;
        }

        $approved = (string) $approved;
        $current  = (string) $review->comment_approved;
        if (in_array($approved, ['spam', 'trash'], true) && $approved !== $current) {
            return $approved;
        }

        return ($approved === '0' && $current === '1') ? '0' : null;
    }

    /**
     * Whether the review's author has an approved comment other than this review.
     */
    private function has_other_approved_comment(\WP_Comment $review): bool {
        return (int) get_comments([
            'author_email'   => $review->comment_author_email,
            'status'         => 'approve',
            'comment__not_in' => [(int) $review->comment_ID],
            'count'          => true,
        ]) > 0;
    }

    /**
     * Move the review to a status from moderated_status().
     */
    private function apply_status(int $review_id, ?string $status): void {
        if ($status !== null) {
            wp_set_comment_status($review_id, $status === '0' ? 'hold' : $status);
        }
    }

    /**
     * A submitted text field, or '' when it isn't a single value.
     *
     * @param mixed $value Submitted value.
     */
    private function text_field($value): string {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The submitted criteria answers, as sent.
     *
     * @param array $fields Request fields.
     */
    private function submitted_criteria(array $fields): array {
        return is_array($fields['yayrev_criteria'] ?? null) ? $fields['yayrev_criteria'] : [];
    }

    /**
     * Write fields, recount WooCommerce's product rating and drop the plugin's rating caches.
     *
     * @return int|WP_Error Result of wp_update_comment().
     */
    private function refresh_review(int $review_id, int $product_id, array $fields = []) {
        // Even with no fields, the update fires edit_comment and recounts, which refreshes WooCommerce's and the widgets' caches.
        $updated = wp_update_comment(wp_slash(['comment_ID' => $review_id] + $fields), true);
        // A failed update skips its recount, and the rating meta is already saved.
        wp_update_comment_count_now($product_id);
        $this->reviews->invalidate_rating_cache($product_id);

        return $updated;
    }

    /**
     * Save result for the REST response.
     */
    private function result(int $review_id, bool $created): array {
        $comment = get_comment($review_id);

        return [
            'review_id' => $review_id,
            'created'   => $created,
            'status'    => ($comment && $comment->comment_approved === '1') ? 'approved' : 'pending',
        ];
    }

    /**
     * HMAC over the order, product and expiry.
     */
    private function sign(int $order_id, int $product_id, int $expires): string {
        return hash_hmac('sha256', $order_id . '|' . $product_id . '|' . $expires . '|yayrev_rating_link', wp_salt('auth'));
    }
}
