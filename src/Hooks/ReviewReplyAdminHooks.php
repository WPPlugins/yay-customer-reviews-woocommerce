<?php
namespace YayRev\Hooks;

use YayRev\Services\ReviewReplyService;

defined('ABSPATH') || exit;

/**
 * ReviewReplyAdminHooks - "Reply to review" popup on WooCommerce's review screens
 *
 * Replaces WooCommerce's native inline Reply on Products > Reviews and adds a
 * Reply button to the single review edit screen. Both open the same popup
 * (assets/js/admin/review-reply-modal.js), which posts through
 * POST /reviews/{id}/reply, so admin replies are authored by the store, email
 * the reviewer and fire yayrev_store_reply_created like storefront replies.
 */
class ReviewReplyAdminHooks {
    private const LIST_SCREEN_ID = 'product_page_product-reviews';
    private const SCRIPT_HANDLE = 'yayrev-review-reply-modal';

    private ReviewReplyService $reply_service;

    public function __construct(ReviewReplyService $reply_service) {
        $this->reply_service = $reply_service;
    }

    /**
     * Register all hooks
     */
    public function register(): void {
        // WooCommerce applies this to its reviews list table since 9.8
        add_filter('comment_row_actions', [$this, 'replace_reply_action'], 20, 2);
        add_action('add_meta_boxes_comment', [$this, 'add_meta_box']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Swap WooCommerce's inline Reply for the popup trigger. Spam and trashed
     * reviews have no reply action, so they get none here either.
     *
     * @param array<string, string> $actions
     * @param \WP_Comment|mixed     $comment
     * @return array<string, string>
     */
    public function replace_reply_action($actions, $comment): array {
        $actions = (array) $actions;
        if (!isset($actions['reply']) || !$this->is_top_level_review($comment) || !$this->is_list_screen()) {
            return $actions;
        }
        if (!$this->reply_service->can_reply()) {
            return $actions;
        }

        $actions['reply'] = sprintf(
            '<button type="button" class="button-link yayrev-reply-open" data-review-id="%d" aria-label="%s">%s</button>',
            (int) $comment->comment_ID,
            esc_attr__('Reply to this review', 'yay-customer-reviews-woocommerce'),
            esc_html__('Reply', 'yay-customer-reviews-woocommerce')
        );

        return $actions;
    }

    /**
     * "Store reply" meta box on the single review edit screen
     */
    public function add_meta_box(\WP_Comment $comment): void {
        if (!$this->is_top_level_review($comment) || !$this->reply_service->can_reply()) {
            return;
        }
        if (in_array($comment->comment_approved, ['spam', 'trash'], true)) {
            return;
        }

        add_meta_box(
            'yayrev_review_reply',
            __('Store Reply', 'yay-customer-reviews-woocommerce'),
            [$this, 'render_meta_box'],
            'comment',
            'normal'
        );
    }

    public function render_meta_box(\WP_Comment $comment): void {
        $count = count($this->reply_service->get_store_replies((int) $comment->comment_ID));
        ?>
        <p class="description">
            <?php
            if ($count > 0) {
                /* translators: %d: number of store replies */
                echo esc_html(sprintf(_n('This review has %d store reply.', 'This review has %d store replies.', $count, 'yay-customer-reviews-woocommerce'), $count));
            } else {
                esc_html_e('No store reply yet.', 'yay-customer-reviews-woocommerce');
            }
            ?>
        </p>
        <p>
            <button type="button" class="button yayrev-reply-open" data-review-id="<?php echo (int) $comment->comment_ID; ?>">
                <?php esc_html_e('Reply to review', 'yay-customer-reviews-woocommerce'); ?>
            </button>
        </p>
        <?php
    }

    public function enqueue_assets(): void {
        if (!$this->is_list_screen() && $this->get_single_edit_review_id() <= 0) {
            return;
        }
        if (!$this->reply_service->can_reply()) {
            return;
        }

        wp_enqueue_style(
            self::SCRIPT_HANDLE,
            YAYREV_PLUGIN_URL . 'assets/css/admin/review-reply-modal.css',
            [],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            YAYREV_PLUGIN_URL . 'assets/js/admin/review-reply-modal.js',
            [],
            YAYREV_VERSION,
            true
        );

        wp_localize_script(self::SCRIPT_HANDLE, 'yayrevReviewReply', [
            'restUrl'   => esc_url_raw(rest_url(YAYREV_API_NAMESPACE)),
            'nonce'     => wp_create_nonce('wp_rest'),
            'maxLength' => ReviewReplyService::MAX_REPLY_LENGTH,
            'i18n'      => [
                'title'         => __('Reply to review', 'yay-customer-reviews-woocommerce'),
                'close'         => __('Close', 'yay-customer-reviews-woocommerce'),
                'viewProduct'   => __('View product', 'yay-customer-reviews-woocommerce'),
                /* translators: %s: number of reviews */
                'reviewsOne'    => __('%s review', 'yay-customer-reviews-woocommerce'),
                /* translators: %s: number of reviews */
                'reviewsMany'   => __('%s reviews', 'yay-customer-reviews-woocommerce'),
                /* translators: %s: star rating, e.g. 4 */
                'ratedOutOf5'   => __('Rated %s out of 5', 'yay-customer-reviews-woocommerce'),
                'storeOwner'    => __('Store owner', 'yay-customer-reviews-woocommerce'),
                'placeholder'   => __('Write a personalized response for the customer...', 'yay-customer-reviews-woocommerce'),
                'publicNote'    => __('Your reply will be public on the reviews page.', 'yay-customer-reviews-woocommerce'),
                'cancel'        => __('Cancel', 'yay-customer-reviews-woocommerce'),
                'replyNow'      => __('Reply Now', 'yay-customer-reviews-woocommerce'),
                'approveReply'  => __('Approve & Reply Now', 'yay-customer-reviews-woocommerce'),
                'sending'       => __('Sending…', 'yay-customer-reviews-woocommerce'),
                'loading'       => __('Loading…', 'yay-customer-reviews-woocommerce'),
                'loadError'     => __('Could not load this review.', 'yay-customer-reviews-woocommerce'),
                'sendError'     => __('Could not post the reply.', 'yay-customer-reviews-woocommerce'),
                'sent'          => __('Reply posted.', 'yay-customer-reviews-woocommerce'),
            ],
        ]);
    }

    /**
     * @param \WP_Comment|mixed $comment
     */
    private function is_top_level_review($comment): bool {
        return $comment instanceof \WP_Comment
            && 'review' === $comment->comment_type
            && 0 === (int) $comment->comment_parent;
    }

    private function is_list_screen(): bool {
        if (!is_admin() || !function_exists('get_current_screen')) {
            return false;
        }
        $screen = get_current_screen();
        return $screen && self::LIST_SCREEN_ID === $screen->id;
    }

    private function get_single_edit_review_id(): int {
        global $pagenow;
        if ('comment.php' !== $pagenow) {
            return 0;
        }
        $comment_id = isset($_GET['c']) ? absint(wp_unslash($_GET['c'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection
        $comment    = $comment_id > 0 ? get_comment($comment_id) : null;
        return $this->is_top_level_review($comment) ? $comment_id : 0;
    }
}
