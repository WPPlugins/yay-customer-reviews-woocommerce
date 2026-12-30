<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\ReviewRepository;
use WP_Error;
use YayRev\Support\Capabilities;
use YayRev\Support\EmailText;

defined('ABSPATH') || exit;

/**
 * ReviewReplyService - Business logic for review replies and edits
 */
class ReviewReplyService {
    private SettingsInterface $settings;
    private ReviewRepository $repository;
    private ?ReviewLimitService $limits;

    // Meta keys
    public const META_EDITED = '_yayrev_edited';
    public const META_EDITED_AT = '_yayrev_edited_at';

    // Longest store reply, in characters of plain text
    public const MAX_REPLY_LENGTH = 4000;

    public function __construct(SettingsInterface $settings, ReviewRepository $repository, ?ReviewLimitService $limits = null) {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->limits = $limits;
    }

    /**
     * Check if customer edit is enabled
     */
    public function is_edit_enabled(): bool {
        return (bool) $this->settings->get('reviews.customer_edit_enabled', true);
    }

    /**
     * Get edit time window in hours (0 = unlimited until replied)
     */
    public function get_edit_window_hours(): int {
        return (int) $this->settings->get('reviews.customer_edit_window', 48);
    }

    /**
     * Check if edited badge should be shown
     */
    public function should_show_edited_badge(): bool {
        return (bool) $this->settings->get('reviews.show_edited_badge', true);
    }

    /**
     * Check if reviewers are emailed about store replies
     */
    public function is_reply_email_enabled(): bool {
        return (bool) $this->settings->get('reviews.reply_email_enabled', true);
    }

    /**
     * Check if a review can be edited by the current user
     *
     * @param int $review_id Review (comment) ID
     * @return true|WP_Error True if editable, WP_Error with reason if not
     */
    public function can_edit_review(int $review_id) {
        // Check if edit is enabled
        if (!$this->is_edit_enabled()) {
            return new WP_Error('edit_disabled', __('Review editing is disabled.', 'yay-customer-reviews-woocommerce'));
        }

        $comment = get_comment($review_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return new WP_Error('not_found', __('Review not found.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if current user is the author
        $current_user = wp_get_current_user();
        if (!$current_user->ID) {
            // Check by email for guest reviews
            return new WP_Error('not_logged_in', __('You must be logged in to edit your review.', 'yay-customer-reviews-woocommerce'));
        }

        // Check author match (by user ID or email)
        $is_author = false;
        if ($comment->user_id && (int) $comment->user_id === $current_user->ID) {
            $is_author = true;
        } elseif (strtolower($comment->comment_author_email) === strtolower($current_user->user_email)) {
            $is_author = true;
        }

        if (!$is_author) {
            return new WP_Error('not_author', __('You can only edit your own reviews.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if review has store replies
        if ($this->has_store_reply($review_id)) {
            return new WP_Error('has_reply', __('Cannot edit review after store has replied.', 'yay-customer-reviews-woocommerce'));
        }

        // Check time window
        $window_hours = $this->get_edit_window_hours();
        if ($window_hours > 0 && !$this->bought_again_since($comment)) {
            $review_age_hours = (time() - strtotime($comment->comment_date_gmt)) / 3600;
            if ($review_age_hours > $window_hours) {
                return new WP_Error(
                    'window_expired',
                    sprintf(
                        __('Edit window has expired. Reviews can only be edited within %d hours.', 'yay-customer-reviews-woocommerce'),
                        $window_hours
                    )
                );
            }
        }

        return true;
    }

    /**
     * Under one review per customer, a purchase completed after the review reopens it for editing.
     */
    private function bought_again_since(\WP_Comment $review): bool {
        if (!$this->limits || $this->limits->mode() !== ReviewLimitService::MODE_CUSTOMER) {
            return false;
        }

        $purchases = $this->limits->get_purchase_units((int) $review->comment_post_ID, (int) $review->user_id, (string) $review->comment_author_email, ReviewLimitService::UNIT_ORDER);
        foreach ($purchases as $purchase) {
            if (strtotime($purchase['date']) > strtotime($review->comment_date_gmt)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Update a review
     *
     * @param int   $review_id Review ID
     * @param array $data      Update data (content, rating)
     * @return true|WP_Error
     */
    public function update_review(int $review_id, array $data) {
        $can_edit = $this->can_edit_review($review_id);
        if (is_wp_error($can_edit)) {
            return $can_edit;
        }

        $comment = get_comment($review_id);
        $update_data = ['comment_ID' => $review_id];

        // Update content if provided
        if (isset($data['content'])) {
            $content = wp_kses_post(trim($data['content']));
            if (empty($content)) {
                return new WP_Error('empty_content', __('Review content cannot be empty.', 'yay-customer-reviews-woocommerce'));
            }
            $update_data['comment_content'] = $content;
        }

        // Update comment
        $result = wp_update_comment($update_data);
        if (is_wp_error($result)) {
            return $result;
        }

        // Update rating if provided
        if (isset($data['rating'])) {
            $rating = absint($data['rating']);
            if ($rating < 1 || $rating > 5) {
                return new WP_Error('invalid_rating', __('Rating must be between 1 and 5.', 'yay-customer-reviews-woocommerce'));
            }
            update_comment_meta($review_id, 'rating', $rating);

            // Invalidate rating cache
            $this->repository->invalidate_rating_cache($comment->comment_post_ID);
        }

        // Mark as edited
        update_comment_meta($review_id, self::META_EDITED, true);
        update_comment_meta($review_id, self::META_EDITED_AT, current_time('mysql'));

        do_action('yayrev_review_edited', $review_id, $data);

        return true;
    }

    /**
     * Whether the current user may post store replies. A boundary check — call
     * it from hooks and controllers before create_reply(), which itself stays
     * user-unaware so cron/CLI callers never trip a capability check.
     */
    public function can_reply(): bool {
        return Capabilities::can(Capabilities::MANAGE_REVIEWS);
    }

    /**
     * Create a store reply to a review
     *
     * @param int    $review_id Parent review ID
     * @param string $content   Reply content
     * @return int|WP_Error Reply comment ID or error
     */
    public function create_reply(int $review_id, string $content) {
        $parent = get_comment($review_id);
        if (!$parent || $parent->comment_type !== 'review') {
            return new WP_Error('not_found', __('Review not found.', 'yay-customer-reviews-woocommerce'));
        }

        $content = wp_kses_post(trim($content));
        if (empty($content)) {
            return new WP_Error('empty_content', __('Reply content cannot be empty.', 'yay-customer-reviews-woocommerce'));
        }

        if (mb_strlen(wp_strip_all_tags($content)) > self::MAX_REPLY_LENGTH) {
            return new WP_Error(
                'too_long',
                /* translators: %s: maximum number of characters */
                sprintf(__('Reply cannot be longer than %s characters.', 'yay-customer-reviews-woocommerce'), number_format_i18n(self::MAX_REPLY_LENGTH))
            );
        }

        // Get current user info
        $user = wp_get_current_user();
        $store_name = get_bloginfo('name');

        // Create child comment
        $comment_data = [
            'comment_post_ID' => $parent->comment_post_ID,
            'comment_parent' => $review_id,
            'comment_author' => $store_name,
            'comment_author_email' => get_option('woocommerce_email_from_address', get_option('admin_email')),
            'comment_author_url' => home_url(),
            'comment_content' => $content,
            'comment_type' => 'review', // Keep as review for proper threading
            'comment_approved' => 1, // Auto-approve store replies
            'user_id' => $user->ID,
        ];

        $reply_id = wp_insert_comment($comment_data);

        if (!$reply_id) {
            return new WP_Error('create_failed', __('Failed to create reply.', 'yay-customer-reviews-woocommerce'));
        }

        // Send notification to review author
        if ($this->is_reply_email_enabled()) {
            $this->send_reply_notification($parent, $content);
        }

        do_action('yayrev_store_reply_created', $reply_id, $review_id, $content);

        return $reply_id;
    }

    /**
     * Check if a review has store replies
     * Includes both YayReviews replies (meta-flagged) and WooCommerce admin replies
     */
    public function has_store_reply(int $review_id): bool {
        $replies = get_comments([
            'parent' => $review_id,
            'status' => 'approve',
            'count' => true,
        ]);

        return $replies > 0;
    }

    /**
     * Get store replies for a review
     * Includes both YayReviews replies (meta-flagged) and WooCommerce admin replies
     */
    public function get_store_replies(int $review_id): array {
        return get_comments([
            'parent' => $review_id,
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'ASC',
        ]);
    }

    /**
     * Check if a review has been edited
     */
    public function is_review_edited(int $review_id): bool {
        return (bool) get_comment_meta($review_id, self::META_EDITED, true);
    }

    /**
     * Get edit timestamp
     */
    public function get_edited_at(int $review_id): ?string {
        $edited_at = get_comment_meta($review_id, self::META_EDITED_AT, true);
        return $edited_at ?: null;
    }

    /**
     * Send notification email to review author
     */
    private function send_reply_notification(\WP_Comment $review, string $reply_content): void {
        $customer_email = $review->comment_author_email;
        if (!is_email($customer_email)) {
            return;
        }

        $customer_name = $review->comment_author;
        $store_name = get_bloginfo('name');
        $product = wc_get_product($review->comment_post_ID);
        $product_name = $product ? $product->get_name() : __('your purchase', 'yay-customer-reviews-woocommerce');
        $product_url = $product ? $product->get_permalink() . '#comment-' . $review->comment_ID : home_url();

        $subject = sprintf(
            /* translators: %s: Store name */
            __('%s responded to your review', 'yay-customer-reviews-woocommerce'),
            EmailText::plain($store_name)
        );

        $message = sprintf(
            /* translators: 1: Customer name, 2: Store name, 3: Product name, 4: Review content, 5: Reply content, 6: Product URL */
            __("Hi %1\$s,\n\n%2\$s has responded to your review on %3\$s.\n\nYour review:\n\"%4\$s\"\n\nStore response:\n\"%5\$s\"\n\nView the conversation: %6\$s\n\nThank you for your feedback!\n\n%2\$s", 'yay-customer-reviews-woocommerce'),
            EmailText::plain($customer_name),
            EmailText::plain($store_name),
            EmailText::plain($product_name),
            EmailText::plain($review->comment_content),
            EmailText::plain($reply_content),
            $product_url
        );
 
        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . EmailText::plain($store_name) . ' <' . get_option('woocommerce_email_from_address', get_option('admin_email')) . '>',
        ];

        wp_mail($customer_email, $subject, $message, $headers);

        do_action('yayrev_reply_notification_sent', $review->comment_ID, $customer_email);
    }

    /**
     * Get review edit/reply data for frontend
     */
    public function get_review_action_data(int $review_id): array {
        $comment = get_comment($review_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return [];
        }

        $can_edit = $this->can_edit_review($review_id);
        $can_reply = $this->can_reply();
        $has_reply = $this->has_store_reply($review_id);
        $is_edited = $this->is_review_edited($review_id);

        $data = [
            'review_id' => $review_id,
            'can_edit' => $can_edit === true,
            'can_edit_error' => is_wp_error($can_edit) ? $can_edit->get_error_message() : null,
            'can_reply' => $can_reply && !$has_reply, // Only one reply allowed
            'has_reply' => $has_reply,
            'is_edited' => $is_edited,
        ];

        if ($is_edited && $this->should_show_edited_badge()) {
            $data['edited_at'] = $this->get_edited_at($review_id);
        }

        return $data;
    }
}
