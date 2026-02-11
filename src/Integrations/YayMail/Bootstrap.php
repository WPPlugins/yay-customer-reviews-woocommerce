<?php
namespace YayRev\Integrations\YayMail;

use YayRev\SingletonTrait;
use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * YayMail Integration Bootstrap
 *
 * Conditionally loads YayMail integration when YayMail plugin is active.
 * Implements dynamic template registration - one email per automation rule/reward item.
 */
class Bootstrap {
    use SingletonTrait;

    private SettingsInterface $settings;
    private bool $initialized = false;

    /** @var array Registered email instances for lookup during rendering */
    private static array $registered_emails = [];

    /**
     * Constructor - accepts settings from container
     */
    protected function __construct(SettingsInterface $settings) {
        $this->settings = $settings;

        // Hook into YayMail initialization if available
        if (self::is_yaymail_active()) {
            add_action('yaymail_init_start', [$this, 'init']);

            add_action( 'admin_enqueue_scripts', [$this, 'enqueue_scripts'] );
        }
    }

    /**
     * Check if YayMail is available and active
     */
    public static function is_yaymail_active(): bool {
        return class_exists('YayMail\\Initialize');
    }

    /**
     * Initialize the integration
     * Called via yaymail_init_start hook
     */
    public function init(): void {
        if ($this->initialized) {
            return;
        }

        if (!self::is_yaymail_active()) {
            return;
        }

        // Register emails dynamically
        add_action('yaymail_register_emails', [$this, 'register_emails']);

        // Register shortcodes
        add_action('yaymail_register_shortcodes', [$this, 'register_shortcodes']);

        // Register elements
        add_action('yaymail_register_elements', [$this, 'register_elements']);

        // Cleanup hooks - delete YayMail template when rule/reward deleted
        add_action('yayrev_automation_rule_deleted', [$this, 'delete_template_for_rule']);
        add_action('yayrev_reward_item_deleted', [$this, 'delete_template_for_reward']);

        $this->initialized = true;

        do_action('yayrev_yaymail_integration_loaded');
    }

    /**
     * Register YayMail email types dynamically
     *
     * Creates one email per enabled automation rule and reward item.
     * Each rule/reward gets its own customizable template in YayMail.
     *
     * @param object $yaymail_emails YayMail email registry
     */
    public function register_emails($yaymail_emails): void {
        // Register one email per automation rule
        $rules = $this->settings->get_automation_rules();
        foreach ($rules as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }

            try {
                // Create email instance for this rule
                $email = Emails\ReviewRequestEmail::create_for_rule($rule);
                $yaymail_emails->register($email);

                // Store for lookup during rendering
                self::$registered_emails[$email->get_id()] = $email;
            } catch (\InvalidArgumentException $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf(
                        'YayReviews: Failed to register email for rule: %s',
                        $e->getMessage()
                    ));
                }
            }
        }

        // Register one email per reward item (premium feature)
        if (method_exists($this->settings, 'get_reward_items')) {
            $rewards = $this->settings->get_reward_items();
            foreach ($rewards as $reward) {
                if (empty($reward['enabled'])) {
                    continue;
                }

                try {
                    $email = Emails\RewardEmail::create_for_reward($reward);
                    $yaymail_emails->register($email);

                    self::$registered_emails[$email->get_id()] = $email;
                } catch (\InvalidArgumentException $e) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log(sprintf(
                            'YayReviews: Failed to register email for reward: %s',
                            $e->getMessage()
                        ));
                    }
                }
            }
        }
    }

    /**
     * Register YayMail shortcodes
     */
    public function register_shortcodes(): void {
        // Shared shortcodes (available in all YayReviews emails)
        Shortcodes\SharedShortcodes::get_instance();

        // Review request specific shortcodes
        Shortcodes\ReviewRequestShortcodes::get_instance();

        // Reward specific shortcodes (premium)
        if (class_exists('YayRev\\Premium\\Services\\RewardService')) {
            Shortcodes\RewardShortcodes::get_instance();
        }
    }

    /**
     * Register YayMail drag-drop elements
     *
     * @param object $elements_service YayMail elements registry
     */
    public function register_elements($elements_service): void {
        // Product cards element for review request emails
        $elements_service->register_element(Elements\ProductCardsElement::get_instance());

        // Star rating element for review request emails
        $elements_service->register_element(Elements\StarRatingElement::get_instance());
    }

    /**
     * Get YayMail email ID for a rule
     *
     * @param string $rule_id The automation rule ID
     * @return string YayMail email ID
     */
    public static function get_email_id_for_rule(string $rule_id): string {
        return 'yayrev_review_request_' . $rule_id;
    }

    /**
     * Get YayMail email ID for a reward
     *
     * @param string $reward_id The reward item ID
     * @return string YayMail email ID
     */
    public static function get_email_id_for_reward(string $reward_id): string {
        return 'yayrev_reward_' . $reward_id;
    }

    /**
     * Get registered email instance by ID
     *
     * @param string $email_id YayMail email ID
     * @return object|null Email instance or null
     */
    public static function get_registered_email(string $email_id): ?object {
        return self::$registered_emails[$email_id] ?? null;
    }

    /**
     * Get all registered YayReviews email IDs
     *
     * Used by shortcode classes to know which emails to register for.
     *
     * @return array List of email IDs
     */
    public static function get_all_registered_email_ids(): array {
        return array_keys(self::$registered_emails);
    }

    /**
     * Get review request email IDs only
     *
     * @return array List of review request email IDs
     */
    public static function get_review_request_email_ids(): array {
        return array_filter(
            array_keys(self::$registered_emails),
            fn($id) => strpos($id, 'yayrev_review_request_') === 0
        );
    }

    /**
     * Get reward email IDs only
     *
     * @return array List of reward email IDs
     */
    public static function get_reward_email_ids(): array {
        return array_filter(
            array_keys(self::$registered_emails),
            fn($id) => strpos($id, 'yayrev_reward_') === 0
        );
    }

    /**
     * Delete YayMail template when automation rule is deleted
     *
     * @param string $rule_id The deleted rule ID
     */
    public function delete_template_for_rule(string $rule_id): void {
        $email_id = self::get_email_id_for_rule($rule_id);
        $this->delete_yaymail_template($email_id);

        // Remove from registered emails
        unset(self::$registered_emails[$email_id]);
    }

    /**
     * Delete YayMail template when reward item is deleted
     *
     * @param string $reward_id The deleted reward ID
     */
    public function delete_template_for_reward(string $reward_id): void {
        $email_id = self::get_email_id_for_reward($reward_id);
        $this->delete_yaymail_template($email_id);

        // Remove from registered emails
        unset(self::$registered_emails[$email_id]);
    }

    /**
     * Delete YayMail template from database
     *
     * YayMail stores templates as custom post type 'yaymail_template'
     *
     * @param string $email_id YayMail email ID to delete
     */
    private function delete_yaymail_template(string $email_id): void {
        if (!self::is_yaymail_active()) {
            return;
        }

        // Find template post by email ID
        $posts = get_posts([
            'post_type'      => 'yaymail_template',
            'meta_key'       => '_yaymail_template_name',
            'meta_value'     => $email_id,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);

        foreach ($posts as $post_id) {
            wp_delete_post($post_id, true);
        }
    }

    /**
     * Get template path for YayMail email templates
     *
     * @param string $filename Template filename
     * @return string Full path to template file
     */
    public static function get_template_path(string $filename): string {
        return YAYREV_PLUGIN_DIR . 'src/Integrations/YayMail/templates/emails/' . $filename;
    }

    /**
     * Check if integration is initialized
     */
    public function is_initialized(): bool {
        return $this->initialized;
    }

    /**
     * Enqueue scripts for YayMail editor
     * Only loads on YayMail settings page
     */
    public function enqueue_scripts(): void {
        // Only load on YayMail settings page
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'yaycommerce_page_yaymail-settings') {
            return;
        }

        wp_enqueue_script(
            'yayrev-yaymail-integration',
            YAYREV_PLUGIN_URL . 'src/Integrations/YayMail/assets/main.js',
            ['wp-element'],
            YAYREV_VERSION,
            true
        );
    }
}
