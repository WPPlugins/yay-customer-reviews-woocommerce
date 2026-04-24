<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\ReviewReplyService;
use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * ReviewActionHooks - Render edit/reply buttons and forms on reviews
 */
class ReviewActionHooks {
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
     * Register hooks
     */
    public function register(): void {
        // Add action buttons after review content
        add_action('woocommerce_review_after_comment_text', [$this, 'render_action_buttons'], 20);

        // Render store replies after review
        add_action('woocommerce_review_after_comment_text', [$this, 'render_store_replies'], 25);

        // Add edited badge to review meta
        add_action('yayrev_review_rating_row', [$this, 'render_edited_badge'], 20);

        // Enqueue assets on product pages
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Add inline forms (hidden by default)
        add_action('woocommerce_review_after_comment_text', [$this, 'render_inline_forms'], 30);
    }

    /**
     * Render edit/reply action buttons
     */
    public function render_action_buttons(\WP_Comment $comment): void {

        $action_data = $this->reply_service->get_review_action_data($comment->comment_ID);
        $show_edit = $action_data['can_edit'];
        $show_reply = $action_data['can_reply'];

        if (!$show_edit && !$show_reply) {
            return;
        }

        ?>
        <div class="yayrev-action-buttons" data-review-id="<?php echo esc_attr($comment->comment_ID); ?>">
            <?php if ($show_edit): ?>
                <button type="button" class="yayrev-btn yayrev-btn-edit" data-action="edit">
                    <span class="yayrev-btn-icon">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                        </svg>
                    </span>
                    <span class="yayrev-btn-text"><?php esc_html_e('Edit', 'yay-customer-reviews-woocommerce'); ?></span>
                </button>
            <?php endif; ?>

            <?php if ($show_reply): ?>
                <button type="button" class="yayrev-btn yayrev-btn-reply" data-action="reply">
                    <span class="yayrev-btn-icon">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="9 17 4 12 9 7"></polyline>
                            <path d="M20 18v-2a4 4 0 0 0-4-4H4"></path>
                        </svg>
                    </span>
                    <span class="yayrev-btn-text"><?php esc_html_e('Reply', 'yay-customer-reviews-woocommerce'); ?></span>
                </button>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render inline edit/reply forms (hidden by default)
     */
    public function render_inline_forms(\WP_Comment $comment): void {

        $action_data = $this->reply_service->get_review_action_data($comment->comment_ID);
        $show_edit = $action_data['can_edit'];
        $show_reply = $action_data['can_reply'];

        if (!$show_edit && !$show_reply) {
            return;
        }

        $rating = get_comment_meta($comment->comment_ID, 'rating', true);
        $product_id = (int) get_comment_meta($comment->comment_ID, 'comment_post_ID', true) ?: $comment->comment_post_ID;
        $rating_type = $this->rating_type_service->get_for_product($product_id);
        ?>
        <div class="yayrev-action-forms" data-review-id="<?php echo esc_attr($comment->comment_ID); ?>">
            <?php if ($show_edit): ?>
                <div class="yayrev-form yayrev-edit-form" style="display:none;">
                    <div class="yayrev-form-header">
                        <h4><?php esc_html_e('Edit Your Review', 'yay-customer-reviews-woocommerce'); ?></h4>
                    </div>
                    <div class="yayrev-form-body">
                        <div class="yayrev-form-field yayrev-rating-field">
                            <label><?php esc_html_e('Rating', 'yay-customer-reviews-woocommerce'); ?></label>
                            <?php $this->render_edit_rating_selector($rating_type, (int) $rating); ?>
                            <input type="hidden" name="rating" value="<?php echo esc_attr($rating); ?>">
                        </div>
                        <div class="yayrev-form-field">
                            <label for="yayrev-edit-content-<?php echo esc_attr($comment->comment_ID); ?>">
                                <?php esc_html_e('Review', 'yay-customer-reviews-woocommerce'); ?>
                            </label>
                            <textarea
                                id="yayrev-edit-content-<?php echo esc_attr($comment->comment_ID); ?>"
                                name="content"
                                rows="4"
                                class="yayrev-textarea"
                            ><?php echo esc_textarea($comment->comment_content); ?></textarea>
                        </div>
                    </div>
                    <div class="yayrev-form-actions">
                        <button type="button" class="yayrev-btn yayrev-btn-cancel" data-action="cancel">
                            <?php esc_html_e('Cancel', 'yay-customer-reviews-woocommerce'); ?>
                        </button>
                        <button type="button" class="yayrev-btn yayrev-btn-submit yayrev-btn-primary" data-action="submit-edit">
                            <?php esc_html_e('Save Changes', 'yay-customer-reviews-woocommerce'); ?>
                        </button>
                    </div>
                    <div class="yayrev-form-error" style="display:none;"></div>
                </div>
            <?php endif; ?>

            <?php if ($show_reply): ?>
                <div class="yayrev-form yayrev-reply-form" style="display:none;">
                    <div class="yayrev-form-header">
                        <h4><?php esc_html_e('Reply to Review', 'yay-customer-reviews-woocommerce'); ?></h4>
                    </div>
                    <div class="yayrev-form-body">
                        <div class="yayrev-form-field">
                            <textarea
                                id="yayrev-reply-content-<?php echo esc_attr($comment->comment_ID); ?>"
                                name="content"
                                rows="4"
                                class="yayrev-textarea"
                                placeholder="<?php esc_attr_e('Write your reply...', 'yay-customer-reviews-woocommerce'); ?>"
                            ></textarea>
                        </div>
                    </div>
                    <div class="yayrev-form-actions">
                        <button type="button" class="yayrev-btn yayrev-btn-cancel" data-action="cancel">
                            <?php esc_html_e('Cancel', 'yay-customer-reviews-woocommerce'); ?>
                        </button>
                        <button type="button" class="yayrev-btn yayrev-btn-submit yayrev-btn-primary" data-action="submit-reply">
                            <?php esc_html_e('Post Reply', 'yay-customer-reviews-woocommerce'); ?>
                        </button>
                    </div>
                    <div class="yayrev-form-error" style="display:none;"></div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render store replies for a review
     */
    public function render_store_replies(\WP_Comment $comment): void {
        // Skip if this is a reply (has parent) - handles both meta-flagged and admin replies
        if ($comment->comment_parent) {
            return;
        }

        $replies = $this->reply_service->get_store_replies($comment->comment_ID);

        if (empty($replies)) {
            return;
        }

        ?>
        <div class="yayrev-store-replies" data-review-id="<?php echo esc_attr($comment->comment_ID); ?>">
            <?php foreach ($replies as $reply): ?>
                <div class="yayrev-store-reply" id="yayrev-reply-<?php echo esc_attr($reply->comment_ID); ?>">
                    <div class="yayrev-reply-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        <?php esc_html_e('Store Response', 'yay-customer-reviews-woocommerce'); ?>
                    </div>
                    <div class="yayrev-reply-content">
                        <div class="yayrev-reply-meta">
                            <span class="yayrev-reply-author"><?php echo esc_html($reply->comment_author); ?></span>
                            <span class="yayrev-reply-date"><?php echo esc_html(get_comment_date('', $reply)); ?></span>
                        </div>
                        <div class="yayrev-reply-text">
                            <?php echo wp_kses_post($reply->comment_content); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Render edited badge
     */
    public function render_edited_badge(\WP_Comment $comment): void {

        if (!$this->reply_service->should_show_edited_badge()) {
            return;
        }

        if (!$this->reply_service->is_review_edited($comment->comment_ID)) {
            return;
        }

        $edited_at = $this->reply_service->get_edited_at($comment->comment_ID);
        $title = $edited_at ? sprintf(
            /* translators: %s: Date when review was edited */
            __('Edited on %s', 'yay-customer-reviews-woocommerce'),
            date_i18n(get_option('date_format'), strtotime($edited_at))
        ) : '';

        ?>
        <span class="yayrev-edited-badge" title="<?php echo esc_attr($title); ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
            </svg>
            <?php esc_html_e('Edited', 'yay-customer-reviews-woocommerce'); ?>
        </span>
        <?php
    }

    /**
     * Enqueue assets on product pages
     */
    public function enqueue_assets(): void {
        if (!is_product()) {
            return;
        }

        // Only load if either edit or reply could be shown
        $can_reply = current_user_can('manage_woocommerce');
        $edit_enabled = $this->reply_service->is_edit_enabled();

        if (!$edit_enabled && !$can_reply) {
            return; // No actions possible for guests who aren't admins
        }

        // CSS
        wp_enqueue_style(
            'yayrev-review-actions',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-actions.css',
            ['yayrev-review-display'],
            YAYREV_VERSION
        );

        // JS
        wp_enqueue_script(
            'yayrev-review-actions',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/review-actions.js',
            ['jquery'],
            YAYREV_VERSION,
            true
        );

        // Localize script data
        wp_localize_script('yayrev-review-actions', 'yayrevReviewActions', [
            'restUrl' => rest_url('yayrev/v1/reviews'),
            'nonce' => wp_create_nonce('wp_rest'),
            'i18n' => [
                'saving' => __('Saving...', 'yay-customer-reviews-woocommerce'),
                'posting' => __('Posting...', 'yay-customer-reviews-woocommerce'),
                'saveChanges' => __('Save Changes', 'yay-customer-reviews-woocommerce'),
                'postReply' => __('Post Reply', 'yay-customer-reviews-woocommerce'),
                'error' => __('An error occurred. Please try again.', 'yay-customer-reviews-woocommerce'),
                'confirmCancel' => __('Discard changes?', 'yay-customer-reviews-woocommerce'),
            ],
            'settings' => [
                'editEnabled' => $edit_enabled,
                'editWindowHours' => $this->reply_service->get_edit_window_hours(),
            ],
        ]);
    }

    /**
     * Render rating selector for edit form with display mode support
     *
     * @param array $type   Rating type configuration
     * @param int   $rating Current rating value (WC 1-5)
     */
    private function render_edit_rating_selector(array $type, int $rating): void {
        $levels = $this->rating_type_service->correct_levels((int) ($type['levels'] ?? 5));
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Get display icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        // Convert current WC rating to display level
        $current_level = $this->rating_type_service->wc_rating_to_level($rating, $levels);

        // Build level to WC rating map
        $level_to_wc_map = [];
        for ($level = 1; $level <= $levels; $level++) {
            $level_to_wc_map[$level] = $this->rating_type_service->level_to_wc_rating($level, $levels);
        }

        $mode_class = $display_mode === 'single' ? 'yayrev-edit-rating--single' : 'yayrev-edit-rating--progressive';
        ?>
        <div class="yayrev-edit-rating <?php echo esc_attr($mode_class); ?>"
             data-display-mode="<?php echo esc_attr($display_mode); ?>"
             data-levels="<?php echo esc_attr($levels); ?>"
             data-current-level="<?php echo esc_attr($current_level); ?>">
            <?php for ($level = 1; $level <= $levels; $level++) :
                $wc_rating = $level_to_wc_map[$level];
                $icon = $display_icons[$level] ?? '⭐';
                $label = $display_labels[$level] ?? '';
                $is_filled = false;
                $icon_markup = $this->rating_type_service->render_icon_markup($icon);
                if ( $display_mode === 'single' && $level === $current_level ) {
                    $is_filled = true;
                }
                if ( $display_mode === 'progressive' && $level <= $current_level ) {
                    $is_filled = true;
                }
                $filled_class = $is_filled ? 'yayrev-rating-icon--filled' : '';
            ?>
                <span class="yayrev-rating-icon <?php echo esc_attr($filled_class); ?>"
                      data-level="<?php echo esc_attr($level); ?>"
                      data-wc-rating="<?php echo esc_attr($wc_rating); ?>"
                      title="<?php echo esc_attr($label); ?>"
                      role="button"
                      tabindex="0">
                    <?php echo $icon_markup; ?>
                </span>
            <?php endfor; ?>
        </div>
        <?php
    }
}
