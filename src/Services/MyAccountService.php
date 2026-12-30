<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Support\MyAccountEndpoints;
defined('ABSPATH') || exit;

/**
 * MyAccountService - Handles customer reviews for My Account page
 */
class MyAccountService {
    private SettingsInterface $settings;
    private ReviewReplyService $reply_service;
    private RatingTypeService $rating_type_service;
    public function __construct(
        SettingsInterface $settings,
        ReviewReplyService $reply_service,
        RatingTypeService $rating_type_service
        ) {
        $this->settings = $settings;
        $this->reply_service = $reply_service;
        $this->rating_type_service = $rating_type_service;
        }

    /**
     * Get paginated reviews for current customer
     *
     * @param int $page Page number
     * @param int $per_page Reviews per page
     * @return array{reviews: array, total: int, has_more: bool}
     */
    public function get_customer_reviews(int $page = 1, int $per_page = 10): array {
        $user_id = get_current_user_id();

        if (!$user_id) {
            return [
                'reviews' => [],
                'total' => 0,
                'has_more' => false,
            ];
        }

        // Get total count
        $total = (int) get_comments([
            'user_id' => $user_id,
            'type' => 'review',
            'status' => ['approve', 'hold'],
            'count' => true,
        ]);

        // Get reviews for current page
        $comments = get_comments([
            'user_id' => $user_id,
            'type' => 'review',
            'status' => ['approve', 'hold'],
            'number' => $per_page,
            'offset' => ($page - 1) * $per_page,
            'orderby' => 'comment_date',
            'order' => 'DESC',
        ]);

        $reviews = [];
        foreach ($comments as $comment) {
            $reviews[] = $this->format_review($comment);
        }

        return [
            'reviews' => $reviews,
            'total' => $total,
            'has_more' => ($page * $per_page) < $total,
        ];
    }

    /**
     * Format single review for display
     */
    private function format_review(\WP_Comment $comment): array {
        $product = wc_get_product($comment->comment_post_ID);
        $rating = (int) get_comment_meta($comment->comment_ID, 'rating', true);

        // Store replies are 'review' comments with a parent, so the list holds
        // the customer's replies too. Mark them so the card says what it is.
        $parent = (int) $comment->comment_parent > 0 ? get_comment($comment->comment_parent) : null;
        $is_reply = $parent instanceof \WP_Comment;

        // Check edit permission. The edit form edits a review (rating included),
        // so it is not offered for replies.
        $can_edit = $is_reply ? false : $this->reply_service->can_edit_review($comment->comment_ID);

        // Get store reply (latest) and how many approved replies there are
        $store_reply = $this->get_store_reply($comment->comment_ID);
        $reply_count = (int) get_comments([
            'parent' => $comment->comment_ID,
            'status' => 'approve',
            'count' => true,
        ]);

        // Map status
        $status = 'pending';
        if ($comment->comment_approved === '1') {
            $status = 'approved';
        } elseif ($comment->comment_approved === 'spam') {
            $status = 'spam';
        }

        // Get rating HTML and type config using custom rating type
        $product_id = $product ? $product->get_id() : 0;
        $rating_html = $this->render_rating_html($rating ?: 5, $product_id);
        $rating_type_config = $this->get_rating_type_config($product_id, $rating ?: 5);

        $review_data = [
            'id' => (int) $comment->comment_ID,
            'product' => [
                'id' => $product_id,
                'name' => $product ? $product->get_name() : __('Unknown Product', 'yay-customer-reviews-woocommerce'),
                'image' => $product ? wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') : '',
                'permalink' => $product ? $product->get_permalink() : '#',
            ],
            'rating' => $rating ?: 5,
            'rating_html' => $rating_html,
            'rating_type' => $rating_type_config,
            'title' => get_comment_meta($comment->comment_ID, 'review_title', true) ?: '',
            'content' => $comment->comment_content,
            'date' => $comment->comment_date_gmt,
            'date_formatted' => $this->format_date($comment->comment_date_gmt),
            'status' => $status,
            'can_edit' => $can_edit === true,
            'edit_error' => is_wp_error($can_edit) ? $can_edit->get_error_message() : null,
            'store_reply' => $store_reply,
            'reply_count' => $reply_count,
            /* translators: %d: number of store replies */
            'reply_count_label' => sprintf(_n('%d reply', '%d replies', $reply_count, 'yay-customer-reviews-woocommerce'), $reply_count),
            'is_reply' => $is_reply,
            // The review this reply answers; null for a review.
            'parent' => $is_reply ? [
                'author' => $parent->comment_author,
                'is_own' => (int) $parent->user_id === (int) $comment->user_id,
                'excerpt' => wp_trim_words(wp_strip_all_tags($parent->comment_content), 20),
                'url' => get_comment_link($parent),
            ] : null,
            'reward' => null,
            'view_url' => $is_reply ? null : MyAccountEndpoints::url(MyAccountEndpoints::REVIEWS, (string) $comment->comment_ID),
            // True when the overall rating is computed from criteria, so the edit form keeps it read-only.
            'criteria_locked' => false,
        ];

        return $review_data;
    }

    /**
     * Get the latest store reply for a review
     */
    private function get_store_reply(int $review_id): ?array {
        $replies = get_comments([
            'parent' => $review_id,
            'number' => 1,
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
        ]);

        if (empty($replies)) {
            return null;
        }

        $reply = $replies[0];
        return [
            'content' => $reply->comment_content,
            'date' => $reply->comment_date_gmt,
            'date_formatted' => $this->format_date($reply->comment_date_gmt),
            'author' => $reply->comment_author,
        ];
    }

    /**
     * Format date for display
     */
    private function format_date(string $date): string {
        $format = $this->settings->get('display.date_format', 'relative');

        return yayrev_format_date($date, $format);
    }

    /**
     * Get reviews count for current customer
     */
    public function get_customer_reviews_count(): int {
        $user_id = get_current_user_id();

        if (!$user_id) {
            return 0;
        }

        return (int) get_comments([
            'user_id' => $user_id,
            'type' => 'review',
            'status' => ['approve', 'hold'],
            'count' => true,
        ]);
    }

    /**
     * Whether the given review belongs to the current customer and is in a
     * status the My Account reviews list would ever show it in (approve or
     * hold - spam excluded, matching get_customer_reviews()).
     *
     * A review that fails this check must be indistinguishable from one that
     * doesn't exist - callers must not be able to tell the two apart.
     */
    public function is_customer_review(int $review_id): bool {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return false;
        }

        $comment = get_comment($review_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return false;
        }

        if (!in_array($comment->comment_approved, ['1', '0'], true)) {
            return false;
        }

        if ($comment->user_id && (int) $comment->user_id === $user_id) {
            return true;
        }

        $current_user = wp_get_current_user();
        return strtolower($comment->comment_author_email) === strtolower($current_user->user_email);
    }

    /**
     * Build review form URL for an order item purchase
     */
    public function get_order_item_review_form_url($item, $order, int $user_id = 0): string {
        if (!is_object($order) || !method_exists($order, 'get_status') || !method_exists($order, 'get_customer_id')) {
            return '';
        }

        if ($user_id <= 0) {
            $user_id = get_current_user_id();
        }

        if ((int) $order->get_customer_id() !== $user_id) {
            return '';
        }

        if (!is_object($item) || !method_exists($item, 'get_id') || !method_exists($item, 'get_product_id')) {
            return '';
        }

        $order_item_id = (int) $item->get_id();
        $product_id = (int) $item->get_product_id();
        if ($order_item_id <= 0 || $product_id <= 0) {
            return '';
        }

        $product_url = get_permalink($product_id);
        if (!$product_url) {
            return '';
        }

        $url = add_query_arg([
            'yayrev_order_item_id' => $order_item_id,
        ], $product_url);

        return $url . '#reviews';
    }

    /**
     * Get rating type configuration for edit form
     *
     * @param int $product_id Product ID
     * @param int $current_rating Current rating value (1-5)
     * @return array Rating type config for JS
     */
    private function get_rating_type_config(int $product_id, int $current_rating): array {
        $type = $this->rating_type_service->get_for_product($product_id);
        $levels = $this->rating_type_service->correct_levels((int) ($type['levels'] ?? 5));
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Get icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        // Convert current WC rating to display level
        $current_level = $this->rating_type_service->wc_rating_to_level($current_rating, $levels);

        return [
            'id' => $type['id'] ?? 'default',
            'levels' => $levels,
            'display_mode' => $display_mode,
            'icons' => $display_icons,
            'labels' => $display_labels,
            'current_level' => $current_level,
        ];
    }

    /**
     * Render rating HTML using custom rating type
     *
     * @param int $rating Rating value (1-5)
     * @param int $product_id Product ID
     * @return string Rating HTML
     */
    private function render_rating_html(int $rating, int $product_id): string {
        if ($rating <= 0) {
            return '';
        }

        $type = $this->rating_type_service->get_for_product($product_id);
        $levels = $this->rating_type_service->correct_levels((int) ($type['levels'] ?? 5));
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Convert WC rating to display level
        $display_level = $this->rating_type_service->wc_rating_to_level($rating, $levels);

        // Get icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        $label = $display_labels[$display_level] ?? '';
        $show_label = $type['show_label'] ?? false;
        $show_tooltip = !$show_label;
        $tooltip_attr = ($show_tooltip && $label !== '') ? 'data-tooltip="' . esc_attr($label) . '"' : '';

        $html = '<span class="yayrev-rating yayrev-rating--' . esc_attr($type['id']) . ' yayrev-rating--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the selected icon
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s" data-value="%s" %s>%s</span>',
                esc_attr($label),
                esc_attr($display_level),
                $tooltip_attr,
                $this->rating_type_service->render_icon_markup($selected_icon)
            );
        } else {
            // Progressive mode: show all icons with filled/empty states
            for ($level = 1; $level <= $levels; $level++) {
                $is_filled = $level <= $display_level;
                $current_icon = $display_icons[$level] ?? '⭐';
                $current_label = $display_labels[$level] ?? '';

                $html .= sprintf(
                    '<span class="yayrev-rating-icon %s" title="%s" data-value="%s">%s</span>',
                    $is_filled ? 'yayrev-rating-icon--filled' : 'yayrev-rating-icon--empty',
                    esc_attr($current_label),
                    esc_attr($level),
                    $this->rating_type_service->render_icon_markup($current_icon)
                );
            }
        }

        if ($show_label && $label) {
            $html .= '<span class="yayrev-rating-label">' . esc_html($label) . '</span>';
        }

        $html .= '</span>';

        return $html;
    }

    }
