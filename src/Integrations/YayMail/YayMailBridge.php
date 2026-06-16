<?php
namespace YayRev\Integrations\YayMail;

use YayMail\YayMailTemplate;

defined('ABSPATH') || exit;

/**
 * YayMailBridge
 *
 * Bridges YayReviews email sending with YayMail template system.
 * Handles dynamic template lookup based on rule_id or reward_id.
 */
class YayMailBridge {

    private static ?self $instance = null;

    public static function get_instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Check if YayMail is active and available
     */
    public function is_available(): bool {
        return Bootstrap::is_yaymail_active() && class_exists('YayMail\\YayMailTemplate');
    }

    /**
     * Check if a YayMail template exists and is enabled for specific email ID
     *
     * @param string $email_id Full YayMail email ID (e.g., yayrev_review_request_rule_abc123)
     * @return bool True if template exists and is active
     */
    public function has_template(string $email_id): bool {
        if (!$this->is_available()) {
            return false;
        }

        try {
            // Create template instance - YayMail will auto-create if it doesn't exist
            // for supported emails, but we need to check if it's enabled
            $template = new YayMailTemplate($email_id);

            return $template->is_exists() && $template->is_enabled();
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get YayMail email ID for a rule
     */
    public function get_email_id_for_rule(string $rule_id): string {
        return Bootstrap::get_email_id_for_rule($rule_id);
    }

    /**
     * Get YayMail email ID for a reward
     */
    public function get_email_id_for_reward(string $reward_id): string {
        return Bootstrap::get_email_id_for_reward($reward_id);
    }

    /**
     * Render email content via YayMail
     *
     * @param string $email_id YayMail email ID
     * @param array $data Email data (order, products, customer_name, etc.)
     * @return string|null Rendered HTML or null on failure
     */
    public function render(string $email_id, array $data): ?string {
        if (!$this->is_available()) {
            return null;
        }

        // Validate input data type
        if (!is_array($data)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf(
                    'YayReviews YayMail Bridge render error [email_id: %s]: Invalid data type %s',
                    $email_id,
                    gettype($data)
                ));
            }
            return null;
        }

        try {
            // Get language from order if available (for WPML/Polylang)
            $language = $this->get_language($data);

            // Create YayMail template instance
            $template = new YayMailTemplate($email_id, $language);

            if (!$template->is_exists() || !$template->is_enabled()) {
                return null;
            }

            // Build render_data for YayMail shortcodes
            $render_data = $this->prepare_render_data($email_id, $data);

            // Render the template
            $content = $template->get_content($render_data);

            if (empty($content)) {
                return null;
            }

            return $content;

        } catch (\Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf(
                    'YayReviews YayMail Bridge render error [email_id: %s]: %s',
                    $email_id,
                    $e->getMessage()
                ));
            }
            return null;
        }
    }

    /**
     * Prepare render_data array for YayMail shortcodes
     *
     * Delegates to the shared RenderDataResolver so the send path and the
     * YayMail editor preview build render_data through one code path.
     * This data is passed to all shortcode callbacks via $args['render_data'].
     */
    private function prepare_render_data(string $email_id, array $data): array {
        return RenderDataResolver::resolve($email_id, $data);
    }

    /**
     * Get language from order for translation plugins (WPML/Polylang)
     */
    private function get_language(array $data): string {
        $order = $data['order'] ?? null;

        if (!$order) {
            return '';
        }

        // Allow plugins to filter the language
        $language = apply_filters('yayrev_email_language', '', $order);

        // Try to get from order meta (WPML stores language in order)
        if (empty($language) && $order instanceof \WC_Order) {
            $language = $order->get_meta('wpml_language') ?: '';
        }

        return $language;
    }
}
