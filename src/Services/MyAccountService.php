<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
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

        // Check edit permission
        $can_edit = $this->reply_service->can_edit_review($comment->comment_ID);

        // Get store reply
        $store_reply = $this->get_store_reply($comment->comment_ID);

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
            'date' => $comment->comment_date,
            'date_formatted' => $this->format_date($comment->comment_date),
            'status' => $status,
            'can_edit' => $can_edit === true,
            'edit_error' => is_wp_error($can_edit) ? $can_edit->get_error_message() : null,
            'store_reply' => $store_reply,
            'reward' => null,
        ];

        return $review_data;
    }

    /**
     * Get store reply for a review
     */
    private function get_store_reply(int $review_id): ?array {
        $replies = get_comments([
            'parent' => $review_id,
            'number' => 1,
            'status' => 'approve',
        ]);

        if (empty($replies)) {
            return null;
        }

        $reply = $replies[0];
        return [
            'content' => $reply->comment_content,
            'date' => $reply->comment_date,
            'date_formatted' => $this->format_date($reply->comment_date),
            'author' => $reply->comment_author,
        ];
    }

    /**
     * Format date for display
     */
    private function format_date(string $date): string {
        $format = $this->settings->get('display.date_format', 'relative');

        switch ($format) {
            case 'relative':
                return $this->get_relative_date($date);
            case 'short':
                return date_i18n('M j, Y', strtotime($date));
            default:
                return date_i18n(get_option('date_format'), strtotime($date));
        }
    }

    /**
     * Get relative date string
     */
    private function get_relative_date(string $date): string {
        $timestamp = strtotime($date);
        $diff = time() - $timestamp;

        if ($diff < 60) {
            return __('Just now', 'yay-customer-reviews-woocommerce');
        } elseif ($diff < 3600) {
            $minutes = floor($diff / 60);
            return sprintf(
                _n('%d minute ago', '%d minutes ago', $minutes, 'yay-customer-reviews-woocommerce'),
                $minutes
            );
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return sprintf(
                _n('%d hour ago', '%d hours ago', $hours, 'yay-customer-reviews-woocommerce'),
                $hours
            );
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return sprintf(
                _n('%d day ago', '%d days ago', $days, 'yay-customer-reviews-woocommerce'),
                $days
            );
        } else {
            return date_i18n('M j, Y', $timestamp);
        }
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
     * Get rating type configuration for edit form
     *
     * @param int $product_id Product ID
     * @param int $current_rating Current rating value (1-5)
     * @return array Rating type config for JS
     */
    private function get_rating_type_config(int $product_id, int $current_rating): array {
        $type = $this->rating_type_service->get_for_product($product_id);
        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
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
        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Convert WC rating to display level
        $display_level = $this->rating_type_service->wc_rating_to_level($rating, $levels);

        // Get icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        $label = $display_labels[$display_level] ?? '';
        $show_label = $type['show_label'] ?? false;

        $html = '<span class="yayrev-rating yayrev-rating--' . esc_attr($type['id']) . ' yayrev-rating--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the selected icon
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s" data-value="%s">%s</span>',
                esc_attr($label),
                esc_attr($display_level),
                esc_html($selected_icon)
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
                    esc_html($current_icon)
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
