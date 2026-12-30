<?php
namespace YayRev\Repositories;

use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

class SettingsRepository implements SettingsInterface {
    private const OPTION_KEY = 'yayrev_settings';
    private ?array $settings = null;

    /**
     * Get setting using dot notation (e.g., 'review_form.title_mode')
     */
    public function get(string $key, $default = null) {
        $settings = $this->get_all();
        $keys = explode('.', $key);
        $value = $settings;

        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return $default;
            }
            $value = $value[$k];
        }

        return $value;
    }

    /**
     * Set setting using dot notation
     */
    public function set(string $key, $value): void {
        $settings = $this->get_all();
        $keys = explode('.', $key);
        $current = &$settings;

        foreach ($keys as $i => $k) {
            if ($i === count($keys) - 1) {
                $current[$k] = $value;
            } else {
                if (!isset($current[$k]) || !is_array($current[$k])) {
                    $current[$k] = [];
                }
                $current = &$current[$k];
            }
        }

        $this->save($settings);
    }

    /**
     * Get all settings merged with defaults
     */
    public function get_all(): array {
        if ($this->settings === null) {
            $saved = get_option(self::OPTION_KEY, []);
            $this->settings = $this->merge_recursive($this->get_defaults(), $saved);

            // Inject WooCommerce mirrored settings into general group
            $this->settings['general'] = array_merge(
                $this->settings['general'] ?? [],
                $this->get_woocommerce_general_settings()
            );

            // Inject WooCommerce mirrored settings into display group (verified badge only)
            $this->settings['display'] = array_merge(
                $this->settings['display'] ?? [],
                $this->get_woocommerce_display_settings()
            );

            // Inject WooCommerce mirrored settings into review_form group (star ratings)
            $this->settings['review_form'] = array_merge(
                $this->settings['review_form'] ?? [],
                $this->get_woocommerce_review_form_settings()
            );

            $this->settings['review_form']['form_style'] = 'classic';
            $this->settings['review_form']['form_layout'] = 'inline';
            }
        return $this->settings;
    }

    /**
     * Get WooCommerce general settings
     */
    private function get_woocommerce_general_settings(): array {
        return [
            'enable_reviews' => get_option('woocommerce_enable_reviews') === 'yes',
            'verified_owners_only' => get_option('woocommerce_review_rating_verification_required') === 'yes',
        ];
    }

    /**
     * Get WooCommerce display settings (verified badge only)
     */
    private function get_woocommerce_display_settings(): array {
        return [
            'show_verified_badge' => get_option('woocommerce_review_rating_verification_label') === 'yes',
        ];
    }

    /**
     * Get WooCommerce review form settings (star ratings)
     */
    private function get_woocommerce_review_form_settings(): array {
        return [
            'enable_ratings' => get_option('woocommerce_enable_review_rating') === 'yes',
            'ratings_required' => get_option('woocommerce_review_rating_required') === 'yes',
        ];
    }

    /**
     * Update WooCommerce general settings
     */
    private function update_woocommerce_general_settings(array $general): void {
        if (isset($general['enable_reviews'])) {
            update_option('woocommerce_enable_reviews', $general['enable_reviews'] ? 'yes' : 'no');
        }
        if (isset($general['verified_owners_only'])) {
            update_option('woocommerce_review_rating_verification_required', $general['verified_owners_only'] ? 'yes' : 'no');
        }
    }

    /**
     * Update WooCommerce display settings (verified badge only)
     */
    private function update_woocommerce_display_settings(array $display): void {
        if (isset($display['show_verified_badge'])) {
            update_option('woocommerce_review_rating_verification_label', $display['show_verified_badge'] ? 'yes' : 'no');
        }
    }

    /**
     * Update WooCommerce review form settings (star ratings)
     */
    private function update_woocommerce_review_form_settings(array $review_form): void {
        if (isset($review_form['enable_ratings'])) {
            update_option('woocommerce_enable_review_rating', $review_form['enable_ratings'] ? 'yes' : 'no');
        }
        if (isset($review_form['ratings_required'])) {
            update_option('woocommerce_review_rating_required', $review_form['ratings_required'] ? 'yes' : 'no');
        }
    }

    /**
     * Get settings group
     */
    public function get_group(string $group): array {
        $settings = $this->get_all();
        return $settings[$group] ?? [];
    }

    /**
     * Update multiple settings (partial update)
     */
    public function update(array $settings): void {
        // Handle WooCommerce settings sync for general group
        if (isset($settings['general'])) {
            $this->update_woocommerce_general_settings($settings['general']);
        }

        // Handle WooCommerce settings sync for display group
        if (isset($settings['display'])) {
            $this->update_woocommerce_display_settings($settings['display']);
        }

        // Handle WooCommerce settings sync for review_form group
        if (isset($settings['review_form'])) {
            $this->update_woocommerce_review_form_settings($settings['review_form']);
        }

        // Get saved settings WITHOUT WC injection to avoid storing WC data
        $saved = get_option(self::OPTION_KEY, []);
        $current = $this->merge_recursive($this->get_defaults(), $saved);
        $merged = $this->merge_recursive($current, $settings);

        // Reset cached settings so WC settings are re-fetched on next get_all()
        $this->settings = null;

        $this->save($merged);
    }

    /**
     * Get default settings
     */
    public function get_defaults(): array {
        return [
            'general' => [
                // Plugin-specific settings (stored in yayrev_settings)
                'reviews_per_page' => 10,
                'require_approval' => true,
                'auto_approve' => [
                    'enabled' => false,
                    'groups'  => [],
                ],
                // Allow guests (not logged in) to submit reviews; seeded once from WP's
                // comment_registration option, then plugin-owned (overrides it on product reviews)
                'guest_review_enabled' => true,
                // Guest reviewer field requirements: 'name_email', 'name_only', 'email_only'
                'guest_required_fields' => 'name_email',
                // Require visitors to be logged in to view the product review list
                'reviews_login_required' => false,
                // What the single-review limit counts when single_review is on:
                // 'customer' (one review per customer) or 'purchase' (one per order
                // containing the product). Defaults to today's behaviour, so no migration.
                'review_limit_by' => 'customer',
                // What one purchase is under the per-purchase limit: 'order' or 'item' (each order line).
                'purchase_unit' => 'order',
                'ask_purchased_option' => true,
                'show_purchased_option' => true,
                // WooCommerce settings are injected dynamically in get_all()
            ],
            // WooCommerce My Account tabs this plugin adds. Each tab's slug is
            // its URL segment under the account page and the key WooCommerce
            // builds its link from; its label is the menu entry's text. Both
            // default to empty and hold merchant overrides only: the fallbacks
            // live in Support\MyAccountEndpoints, so the default label stays
            // translatable instead of being frozen into the saved option.
            // `*_show_in_menu` only hides the menu entry: the endpoint stays
            // registered so emails and in-page links to the tab keep working.
            'my_account' => [
                'reviews_show_in_menu' => true,
                'reviews_slug' => '',
                'reviews_label' => '',
                // The "Review" button on each purchased item of the shopper's
                // My Account order view (MyAccountHooks::render_order_item_review_button()).
                'order_item_review_button' => true,
                ],
            'admin_notifications' => [
                'enabled' => false,
                'email'   => '', // falls back to admin_email option when empty
                'subject' => '[{site_name}] New review received for {product_name}',
                'body'    => "A new review has been submitted on your store.\n\nProduct: {product_name}\n\nReviewer: {reviewer_name}\n\nRating: {rating} / 5\n\nReview: {review_text}\n\nView full review: {review_link}",
            ],
            'review_form' => [
                'form_layout' => 'inline', // inline, popup, sidebar
                'title_mode' => 'optional', // disabled, optional, required
                'title_max_length' => 100,
                'title_placeholder' => '',
                'content_mode' => 'required', // disabled, optional, required
                'content_min_length' => 0,
                'content_max_length' => 0,
                'gdpr_enabled' => false,
                'gdpr_checkbox_text' => '',
                'gdpr_required' => true,
                // classic, steps (Pro). Steps run in the listed order: rating
                // first, about + confirm last, the middle reorderable. A step
                // shows whenever its field renders. Empty heading/reply
                // strings fall back to translated defaults.
                'form_style' => 'classic',
                'steps' => [
                    ['id' => 'rating', 'heading' => ''],
                    ['id' => 'write', 'heading' => ''],
                    ['id' => 'media', 'heading' => ''],
                    ['id' => 'topics', 'heading' => ''],
                    ['id' => 'about', 'heading' => ''],
                    ['id' => 'confirm', 'heading' => ''],
                ],
                'rating_replies' => [
                    'negative' => ['reaction' => '', 'prompt' => ''],
                    'neutral'  => ['reaction' => '', 'prompt' => ''],
                    'positive' => ['reaction' => '', 'prompt' => ''],
                ],
            ],
            'media' => [
                'enable_media_uploads' => true,
                'allowed_types' => 'both', // 'image', 'video', or 'both'
                // Image settings
                'image_max_size' => 5,
                'image_max_count' => 5,
                'image_allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                // Video settings
                'video_max_size' => 50,
                'video_max_count' => 2,
                'video_max_duration' => 60,
                'video_allowed_extensions' => ['mp4', 'webm', 'mov'],
                // Gallery display settings
                'gallery_thumbnails_count' => 6,
                // Folder under wp-content/uploads for customer uploads ('' = WordPress default); Support\UploadFolder
                'upload_folder' => '',
                'gallery_thumbnail_size' => 'thumbnail',
            ],
            'email' => [
                'tracking_enabled' => true,
                'tracking_anonymize_after_days' => 90,
                'only_verified_purchases' => true,
                'exclude_already_reviewed' => true,
                // Ask a repeat buyer again: '' follows the review limit, else 'never', 'after' (repeat_purchase_months) or 'every'.
                'repeat_purchase' => '',
                'repeat_purchase_months' => 12,
                // Variable products in the request email: one line per 'product' or per order 'item'.
                'variation_lines' => 'product',
                'templates' => [
                    'tpl_default_review_request' => [
                        'id' => 'tpl_default_review_request',
                        'name' => 'Review Request Template',
                        'subject' => 'How was your order, {customer_name}?',
                        'heading' => 'We\'d love your feedback!',
                        'body' => 'Thank you for your recent purchase. We\'d love to hear what you think about your order.',
                    ],
                    'tpl_default_reward' => [
                        'id' => 'tpl_default_reward',
                        'name' => 'Reward Notification',
                        'subject' => 'Thanks for your review! Here\'s your reward',
                        'heading' => 'You earned a reward!',
                        'body' => 'Hi {customer_name}, thanks for reviewing {product_name}. Use code {coupon_code} for {discount} off your next order. Valid for {expires_days} days.',
                    ],
                ],
            ],
            'rewards' => [
                'enabled' => true,
                'items' => [],
            ],
            'display' => [
                'show_review_title' => true,
                'show_media_gallery' => true,
                'show_verified_badge' => true,
                'show_location_badge' => true,
                // Review list layout
                'review_list_layout' => 'list', // list, grid, masonry, slider
                'review_list_grid_columns' => 2, // 2-5 columns
                'default_review_sort' => 'recent', // recent, helpful, highest, lowest
                // Reviewer name settings
                'reviewer_name_format' => 'full', // full, first_name, first_last_initial, masked, masked_words, custom
                'reviewer_name_custom_text' => 'Verified Customer',
                // Anonymous reviews
                'allow_anonymous_reviews' => true,
                'anonymous_display_text' => 'Anonymous',
                // Avatar style (gravatar or initials)
                'avatar_style' => 'gravatar',
                // Review count display
                'show_review_count' => false,
                // Date settings
                'show_review_date' => true,
                'date_format' => 'relative',
                // Product-page section: form beside the reviews, or one column (ReviewDisplayService::PRODUCT_REVIEWS_LAYOUTS; one column is Pro)
                'product_reviews_layout' => 'two_column',
                // Rating summary settings
                'show_rating_summary' => true,
                'rating_summary_layout' => 'classic', // RatingSummaryService::PRODUCT_PAGE_LAYOUTS; non-classic is Pro
                'show_recommendation_percentage' => true,
                'enable_rating_filter' => true,
                // Product media gallery
                'show_product_media_gallery' => true,
                'product_media_preview_count' => 6,
                // Floating anchor review button
                'show_review_anchor' => false,
                // WooCommerce settings are injected dynamically in get_all()
            ],
            'location' => [
                'store_ip_hash' => false,
                // Frontend settings
                'enable_location' => false,
            ],
            'seo' => [
                'rich_snippets_enabled' => true,
                'include_individual_reviews' => false,
                'max_reviews_in_schema' => 10,
            ],
            'social_proof' => [
                'popup_enabled' => false,
                'popup_position' => 'bottom-left',
                'popup_delay' => 5,
                'popup_duration' => 6,
                'popup_interval' => 30,
                'popup_max_per_session' => 5,
                'popup_review_age_days' => 30,
                'popup_min_rating' => 4,
                'popup_rating_mode' => 'min', // 'min' = popup_min_rating and up, 'exact' = exactly popup_min_rating
                'popup_show_on' => ['shop', 'product', 'home'],
                'popup_exclude_current' => true,
            ],
            'automation' => [
                'enabled' => true,
                'rules' => [
                    [
                        'id' => 'default_review_request',
                        'name' => 'Review Request',
                        'trigger' => 'order_completed',
                        'delay_value' => 7,
                        'delay_unit' => 'days', // 'days' or 'hours' (hours only in dev mode)
                        'template_id' => 'tpl_default_review_request',
                        'channel' => 'email', // 'email' | 'whatsapp'
                        'whatsapp_template_id' => 'tpl_wa_default_review_request',
                        'enabled' => true,
                        ],
                ],
            ],
            'rating_types' => [
                'custom' => [],           // User-created rating types
                'global_default' => 'stars', // Default type ID (stars = emoji stars)
            ],
            'reviews' => [
                'customer_edit_enabled' => true,      // Allow customers to edit their reviews
                'customer_edit_window' => 48,         // Hours (0 = unlimited until replied)
                'show_edited_badge' => true,          // Show "Edited" label on edited reviews
                'reply_email_enabled' => true,
                ],
            'ai_summary' => [
                'enabled' => false,
                'min_reviews' => 5,
                'regenerate_after_reviews' => 10,
                'regenerate_after_days' => 30,
                'manual_only' => false,
                'api_mode' => 'default', // 'default' (proxy) | 'byok' (user's key)
                'api_key' => '',         // BYOK API key, stored as entered
                'filter_verified_only' => false,
                'filter_months' => 0,    // 0 = no limit
                'filter_min_stars' => 0, // 0 = all ratings
                'filter_rating_mode' => 'min', // 'min' = filter_min_stars and up, 'exact' = exactly filter_min_stars
                ],
            'filter_bar' => [
                'enabled' => true,           // Master toggle for entire filter bar
                'sort_by' => true,           // Sort dropdown (recent, helpful, highest, lowest)
                'time_period' => true,       // Time period dropdown
                'content_length' => true,    // Content length dropdown
                'verified_only' => true,     // Verified purchase checkbox
                'has_media' => true,         // With photos/videos checkbox
                'has_reply' => true,         // With store reply checkbox
                'same_country' => true,      // My country reviews checkbox
            ],
            'qna' => [
                'enable_qna'                   => true,
                'allow_guest_questions'        => true,
                'show_unanswered_questions'    => false,
                'email_admin_on_new_question'  => true,
                'email_customer_when_answered' => true,
                'spam_protection'              => true,
                'email_templates'              => [
                    'answer_published' => [
                        'subject'            => '[{site_name}] Your question has been answered',
                        'heading'            => 'Your question has been answered',
                        'additional_message' => '',
                    ],
                    'answer_private' => [
                        'subject'            => '[{site_name}] A reply to your question',
                        'heading'            => 'A reply to your question',
                        'additional_message' => '',
                    ],
                ],
            ],
            'appearance' => [
                'mode'  => 'light',
                'brand' => '',
            ],
            ];
    }

    /**
     * Reset to defaults
     */
    public function reset(): void {
        delete_option(self::OPTION_KEY);
        $this->settings = null;
    }

    /**
     * Validate automation rule has required fields
     */
    public function validate_automation_rule(array $rule): bool {
        $required = ['id', 'name', 'trigger', 'delay_value', 'delay_unit', 'enabled'];
        foreach ($required as $field) {
            if (!isset($rule[$field])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if can add more rules (max 5)
     */
    public function can_add_rule(): bool {
        $rules = $this->get('automation.rules', []);
        return count($rules) < 5;
    }

    /**
     * Get automation rules
     */
    public function get_automation_rules(): array {
        $rules = $this->get('automation.rules', []);

        if ( count($rules) > 0 ) {
            $rules = array_map([$this, 'coerce_automation_rule_to_free_tier'], $rules);
            return [ array_shift($rules) ];
        }

        return [];
    }

    /**
     * Clamp a rule's premium-only fields to their free-tier value.
     *
     * A rule can carry premium-only data (custom delay unit/value, weekday
     * scheduling, follow-up chaining, WhatsApp, exclusions) if it was saved
     * while the site had a license, or restored from a pro backup/clone.
     * Without this, the raw stored value leaks to the REST response and the
     * UI shows it verbatim (e.g. a disabled "Minutes" dropdown) even though
     * the site is running free — inconsistent with the free-tier-only "7
     * days" summary shown elsewhere. Mirrors the client-side clamps in
     * apps/admin-settings/src/components/automation/RuleDialog.tsx.
     */
    private function coerce_automation_rule_to_free_tier(array $rule): array {
        $rule['channel'] = 'email';
        if (($rule['trigger'] ?? '') === 'follow_up_rule') {
            $rule['trigger'] = 'order_completed';
        }
        $rule['follow_up_rule_id'] = '';
        $rule['delay_type'] = 'days';
        $rule['delay_value'] = 7;
        $rule['delay_unit'] = 'days';
        $rule['delay_weekday'] = 1;
        $rule['exclude_mode'] = 'product';
        $rule['exclude_product_ids'] = [];
        $rule['exclude_category_ids'] = [];
        return $rule;
    }

    /**
     * Get single automation rule by ID
     */
    public function get_automation_rule(string $id): ?array {
        // Already clamped to free-tier values on free (single source of
        // truth — see coerce_automation_rule_to_free_tier() above).
        $rules = $this->get_automation_rules();
        foreach ($rules as $rule) {
            if ($rule['id'] === $id) {
                return $rule;
            }
        }
        return null;
    }

    /**
     * Get a review-request email template by ID. The rule's review link lives
     * here (rule.template_id → template.review_link), shared by every channel.
     */
    public function get_email_template(string $id): ?array {
        return $this->get('email.templates', [])[$id] ?? null;
    }

    /**
     * Add automation rule
     */
    public function add_automation_rule(array $rule): bool {
        if (!$this->can_add_rule()) {
            return false;
        }
        if (!$this->validate_automation_rule($rule)) {
            return false;
        }

        $rules = $this->get_automation_rules();
        $rules[] = $rule;
        $this->set('automation.rules', $rules);
        return true;
    }

    /**
     * Update automation rule
     */
    public function update_automation_rule(string $id, array $data): bool {
        $rules = $this->get_automation_rules();
        $updated = false;

        foreach ($rules as $index => $rule) {
            if ($rule['id'] === $id) {
                $rules[$index] = array_merge($rule, $data);
                $updated = true;
                break;
            }
        }

        if ($updated) {
            $this->set('automation.rules', $rules);
        }
        return $updated;
    }

    /**
     * Delete automation rule
     */
    public function delete_automation_rule(string $id): bool {
        $rules = $this->get_automation_rules();
        $filtered = array_filter($rules, fn($rule) => $rule['id'] !== $id);

        if (count($filtered) === count($rules)) {
            return false; // Rule not found
        }

        $this->set('automation.rules', array_values($filtered));
        return true;
    }

    /**
     * Reorder automation rules
     */
    public function reorder_automation_rules(array $ids): bool {
        $rules    = $this->get_automation_rules();
        $indexed  = [];
        foreach ($rules as $rule) {
            $indexed[$rule['id']] = $rule;
        }

        $reordered = [];
        foreach ($ids as $id) {
            if (isset($indexed[$id])) {
                $reordered[] = $indexed[$id];
            }
        }

        // Append any rules not included in $ids to preserve data integrity
        foreach ($rules as $rule) {
            if (!in_array($rule['id'], $ids, true)) {
                $reordered[] = $rule;
            }
        }

        $this->set('automation.rules', $reordered);
        return true;
    }

    /**
     * Validate reward item has required fields
     */
    public function validate_reward_item(array $item): bool {
        $required = ['id', 'name', 'enabled', 'conditions', 'coupon', 'template_id'];
        foreach ($required as $field) {
            if (!isset($item[$field])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if can add more rewards (max 10)
     */
    public function can_add_reward(): bool {
        $items = $this->get('rewards.items', []);
        return count($items) < 10;
    }

    /**
     * Get all reward items
     */
    public function get_reward_items(): array {
        return $this->get('rewards.items', []);
    }

    /**
     * Get single reward item by ID
     */
    public function get_reward_item(string $id): ?array {
        $items = $this->get_reward_items();
        foreach ($items as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Add reward item
     */
    public function add_reward_item(array $item): bool {
        if (!$this->can_add_reward()) {
            return false;
        }
        if (!$this->validate_reward_item($item)) {
            return false;
        }

        $items = $this->get_reward_items();
        $items[] = $item;
        $this->set('rewards.items', $items);
        return true;
    }

    /**
     * Update reward item
     */
    public function update_reward_item(string $id, array $data): bool {
        $items = $this->get_reward_items();
        $updated = false;

        foreach ($items as $index => $item) {
            if ($item['id'] === $id) {
                $items[$index] = array_merge($item, $data);
                $updated = true;
                break;
            }
        }

        if ($updated) {
            $this->set('rewards.items', $items);
        }
        return $updated;
    }

    /**
     * Delete reward item
     */
    public function delete_reward_item(string $id): bool {
        $items = $this->get_reward_items();
        $filtered = array_filter($items, fn($item) => $item['id'] !== $id);

        if (count($filtered) === count($items)) {
            return false; // Item not found
        }

        $this->set('rewards.items', array_values($filtered));
        return true;
    }

    /**
     * Reorder reward item (move up or down)
     *
     * @param string $id Reward ID to move
     * @param string $direction 'up' or 'down'
     * @return bool True if reordered, false if not found or at boundary
     */
    public function reorder_reward_item(string $id, string $direction): bool {
        $items = $this->get_reward_items();

        // Find current index
        $current_index = null;
        foreach ($items as $index => $item) {
            if ($item['id'] === $id) {
                $current_index = $index;
                break;
            }
        }

        if ($current_index === null) {
            return false; // Item not found
        }

        // Calculate target index
        $target_index = $direction === 'up' ? $current_index - 1 : $current_index + 1;

        // Check boundaries
        if ($target_index < 0 || $target_index >= count($items)) {
            return false; // Already at boundary
        }

        // Swap items
        $temp = $items[$current_index];
        $items[$current_index] = $items[$target_index];
        $items[$target_index] = $temp;

        $this->set('rewards.items', $items);
        return true;
    }

    /**
     * Save settings
     */
    private function save(array $settings): void {
        update_option(self::OPTION_KEY, $settings);
        // Clear cache so WC settings are re-injected on next get_all()
        $this->settings = null;
    }

    /**
     * Recursive merge preserving structure
     */
    private function merge_recursive(array $default, array $saved, string $path = ''): array {
        $merged = $default;

        foreach ($saved as $key => $value) {
            $current_path = $path ? "{$path}.{$key}" : $key;

            // For these paths, saved value completely replaces default (no merge)
            $replace_paths = ['automation.rules', 'email.templates', 'rating_types.custom', 'rewards.items', 'general.auto_approve.groups', 'display.related_reviews_signals', 'review_form.steps'];
            if (in_array($current_path, $replace_paths, true)) {
                $merged[$key] = $value;
            } elseif (isset($merged[$key]) && is_array($merged[$key]) && is_array($value) && ! empty($value)) {
                $merged[$key] = $this->merge_recursive($merged[$key], $value, $current_path);
            } else {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }
}