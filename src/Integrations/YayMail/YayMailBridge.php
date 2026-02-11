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
            $content = $template->get_content([
                'render_data' => $render_data,
                'template'    => $template,
            ]);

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
     * This data is passed to all shortcode callbacks via $args['render_data']
     */
    private function prepare_render_data(string $email_id, array $data): array {
        $order = $data['order'] ?? null;
        $products = $data['products'] ?? [];

        $render_data = [
            'is_sample'  => false,
            'email_id'   => $email_id,

            // Shared data for all email types
            'customer_name'   => $data['customer_name'] ?? '',
            'order_id'        => $order ? $order->get_order_number() : '',
            'order'           => $order,
            'store_name'      => get_bloginfo('name') ?: 'Your Store',
            'unsubscribe_url' => $data['unsubscribe_url'] ?? '',
        ];

        // Review request specific data
        if (strpos($email_id, 'yayrev_review_request_') === 0) {
            $render_data['products']     = $products;
            $render_data['review_url']   = $data['review_url'] ?? '';
            $render_data['product_name'] = $this->get_product_names($products);
            $render_data['rule_id']      = $data['rule_id'] ?? '';
        }

        // Reward email specific data
        if (strpos($email_id, 'yayrev_reward_') === 0) {
            $render_data['reward_amount']         = $data['reward_amount'] ?? '';
            $render_data['reward_code']           = $data['reward_code'] ?? '';
            $render_data['reward_expiry']         = $data['reward_expiry'] ?? '';
            $render_data['reviewed_product_name'] = $data['reviewed_product_name'] ?? '';
            $render_data['reward_id']             = $data['reward_id'] ?? '';
            $render_data['reward_type']           = $data['reward_type'] ?? '';
        }

        return apply_filters('yayrev_yaymail_render_data', $render_data, $email_id, $data);
    }

    /**
     * Get comma-separated product names
     */
    private function get_product_names(array $products): string {
        $names = [];
        foreach ($products as $product) {
            if ($product instanceof \WC_Product) {
                $names[] = $product->get_name();
            }
        }
        return implode(', ', $names);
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
