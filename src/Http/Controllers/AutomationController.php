<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * AutomationController - REST API for automation rules CRUD
 */
class AutomationController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'automation';

    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // GET /yayrev/v1/automation/rules
        register_rest_route($this->namespace, '/' . $this->rest_base . '/rules', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_rules'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            ]);

        // PUT/DELETE /yayrev/v1/automation/rules/{id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/rules/(?P<id>[a-zA-Z0-9_-]+)', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_rule'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'update_rule'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
            ]);

        // GET/PUT /yayrev/v1/automation/settings
        register_rest_route($this->namespace, '/' . $this->rest_base . '/settings', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'update_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // GET /yayrev/v1/automation/templates
        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_templates'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // POST /yayrev/v1/automation/templates/preview
        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/preview', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'preview_template'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // POST /yayrev/v1/automation/templates/test
        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/test', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'send_test_email'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // GET/PUT /yayrev/v1/automation/templates/{id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/(?P<id>[a-zA-Z0-9_-]+)', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_template'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'update_template'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Permission check
     */
    public function permissions_check(): bool {
        return current_user_can('manage_woocommerce');
    }

    /**
     * Get automation settings
     */
    public function get_settings(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'enabled' => (bool) $this->settings->get('automation.enabled', true),
            ],
        ], 200);
    }

    /**
     * Update automation settings
     */
    public function update_settings(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        if (isset($params['enabled'])) {
            $this->settings->set('automation.enabled', (bool) $params['enabled']);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'enabled' => (bool) $this->settings->get('automation.enabled', true),
            ],
            'message' => __('Settings updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Get all automation rules
     */
    public function get_rules(WP_REST_Request $request): WP_REST_Response {
        $rules = $this->settings->get_automation_rules();

        return new WP_REST_Response([
            'success' => true,
            'data' => $rules,
        ], 200);
    }

    /**
     * Get single automation rule
     */
    public function get_rule(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $rule = $this->settings->get_automation_rule($id);

        if (!$rule) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rule not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $rule,
        ], 200);
    }

    /**
     * Update automation rule
     */
    public function update_rule(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $params = $request->get_json_params();

        // Check rule exists
        $existing = $this->settings->get_automation_rule($id);
        if (!$existing) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rule not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        // Build update data
        $data = [];
        if (isset($params['name'])) {
            $data['name'] = sanitize_text_field($params['name']);
        }
        if (isset($params['trigger'])) {
            $data['trigger'] = sanitize_key($params['trigger']);
        }
        if (isset($params['delay_value'])) {
            $data['delay_value'] = absint($params['delay_value']);
        }
        if (isset($params['delay_unit'])) {
            $delay_unit = $params['delay_unit'];
            $data['delay_unit'] = in_array($delay_unit, ['days', 'hours', 'minutes'], true) ? $delay_unit : 'days';
        }
        if (isset($params['enabled'])) {
            $data['enabled'] = (bool) $params['enabled'];
        }

        // Update
        $success = $this->settings->update_automation_rule($id, $data);

        if (!$success) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Failed to update rule.', 'yay-customer-reviews-woocommerce'),
            ], 500);
        }

        // Get updated rule
        $updated = $this->settings->get_automation_rule($id);

        return new WP_REST_Response([
            'success' => true,
            'data' => $updated,
            'message' => __('Rule updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Clone default template for a new rule
     */
    private function clone_default_template(string $template_id, string $rule_name): void {
        // Get existing templates
        $templates = $this->settings->get('email.templates', []);

        // Clone from default or create new
        $default_template = [
            'id' => $template_id,
            'name' => $rule_name . ' Template',
            'subject' => __('How was your order, {customer_name}?', 'yay-customer-reviews-woocommerce'),
            'heading' => __('We\'d love your feedback!', 'yay-customer-reviews-woocommerce'),
            'body' => __('Thank you for your recent purchase. We\'d love to hear what you think about your order.', 'yay-customer-reviews-woocommerce'),
        ];

        $templates[$template_id] = $default_template;
        $this->settings->set('email.templates', $templates);
    }

    /**
     * Delete template associated with a rule
     */
    private function delete_template(string $template_id): void {
        $templates = $this->settings->get('email.templates', []);
        unset($templates[$template_id]);
        $this->settings->set('email.templates', $templates);
    }

    /**
     * Get all templates
     */
    public function get_templates(WP_REST_Request $request): WP_REST_Response {
        $templates = $this->settings->get('email.templates', []);

        // Convert associative array to indexed array for frontend
        $templates_list = array_values($templates);

        // Get rules and rewards for linking
        $rules = $this->settings->get_automation_rules();
        $rewards = $this->settings->get_reward_items();

        // Add linked rule/reward info and type to each template
        foreach ($templates_list as &$template) {
            $template['linked_rule'] = null;
            $template['linked_reward'] = null;
            $template['type'] = 'default'; // default, automation, or reward

            // Check if linked to automation rule
            foreach ($rules as $rule) {
                if (($rule['template_id'] ?? '') === $template['id']) {
                    $template['linked_rule'] = [
                        'id' => $rule['id'],
                        'name' => $rule['name'],
                    ];
                    $template['type'] = 'automation';
                    break;
                }
            }

            // Check if linked to reward (only if not already linked to rule)
            if ($template['type'] === 'default') {
                foreach ($rewards as $reward) {
                    if (($reward['template_id'] ?? '') === $template['id']) {
                        $template['linked_reward'] = [
                            'id' => $reward['id'],
                            'name' => $reward['name'],
                        ];
                        $template['type'] = 'reward';
                        break;
                    }
                }
            }
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $templates_list,
        ], 200);
    }

    /**
     * Get single template
     */
    public function get_template(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $templates = $this->settings->get('email.templates', []);

        if (!isset($templates[$id])) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Template not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $templates[$id],
        ], 200);
    }

    /**
     * Update template
     */
    public function update_template(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $params = $request->get_json_params();
        $templates = $this->settings->get('email.templates', []);

        if (!isset($templates[$id])) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Template not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        // Update allowed fields
        $allowed = ['name', 'subject', 'heading', 'body'];
        foreach ($allowed as $field) {
            if (isset($params[$field])) {
                $templates[$id][$field] = sanitize_text_field($params[$field]);
            }
        }

        // Body can have HTML, use wp_kses_post
        if (isset($params['body'])) {
            $templates[$id]['body'] = wp_kses_post($params['body']);
        }

        $this->settings->set('email.templates', $templates);

        return new WP_REST_Response([
            'success' => true,
            'data' => $templates[$id],
            'message' => __('Template updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Preview email template with WooCommerce styling
     *
     * Uses the same rendering path as real emails for accurate preview.
     */
    public function preview_template(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        $type = sanitize_key($params['type'] ?? 'automation');
        $subject = sanitize_text_field($params['subject'] ?? '');
        $heading = sanitize_text_field($params['heading'] ?? '');
        $body = wp_kses_post($params['body'] ?? '');

        // Sample placeholder data
        $placeholders = $this->get_preview_placeholders($type);

        // Replace placeholders in subject
        $subject = $this->replace_preview_placeholders($subject, $placeholders);

        // For automation emails, use the actual email template rendering
        if ($type === 'automation') {
            $html = $this->render_automation_preview($heading, $body, $placeholders);
        } else {
            // For reward emails, use preview rendering
            $heading = $this->replace_preview_placeholders($heading, $placeholders);
            $body = $this->replace_preview_placeholders($body, $placeholders);
            $html = $this->render_reward_preview($heading, $body);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'subject' => $subject,
                'html' => $html,
            ],
        ], 200);
    }

    /**
     * Send test email to specified recipient
     *
     * Uses the same rendering path as real emails for consistency.
     */
    public function send_test_email(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        $recipient = sanitize_email($params['recipient_email'] ?? '');

        // Validate email
        if (!is_email($recipient)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Invalid email address.', 'yay-customer-reviews-woocommerce'),
            ], 400);
        }

        $type = sanitize_key($params['type'] ?? 'automation');
        $subject = sanitize_text_field($params['subject'] ?? '');
        $heading = sanitize_text_field($params['heading'] ?? '');
        $body = wp_kses_post($params['body'] ?? '');

        // Sample placeholder data
        $placeholders = $this->get_preview_placeholders($type);

        // Replace placeholders in subject
        $subject = $this->replace_preview_placeholders($subject, $placeholders);

        // For automation emails, use the actual email template rendering
        if ($type === 'automation') {
            $html = $this->render_automation_preview($heading, $body, $placeholders);
        } else {
            // For reward emails, use preview rendering
            $heading = $this->replace_preview_placeholders($heading, $placeholders);
            $body = $this->replace_preview_placeholders($body, $placeholders);
            $html = $this->render_reward_preview($heading, $body);
        }

        // Add [TEST] prefix to subject
        $subject = '[TEST] ' . $subject;

        // Send via WooCommerce mailer or wp_mail
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        if (function_exists('WC') && WC()->mailer()) {
            $sent = WC()->mailer()->send($recipient, $subject, $html);
        } else {
            $sent = wp_mail($recipient, $subject, $html, $headers);
        }

        if (!$sent) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Failed to send test email.', 'yay-customer-reviews-woocommerce'),
            ], 500);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => ['sent' => true],
            'message' => __('Test email sent successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Render test email using the actual EmailTemplate class
     *
     * This ensures test emails look exactly like real emails.
     */
    private function render_automation_preview(string $heading, string $body, array $placeholders): string {
        $email_template = new \YayRev\Services\EmailTemplate($this->settings);

        // Build template content to pass to EmailTemplate
        $template_content = [
            'subject' => '', // Not used in render
            'heading' => $heading,
            'body' => $body,
        ];

        // Get a sample product for the preview
        $sample_products = $this->get_sample_products_for_preview();
        $review_url = home_url('/#reviews');
        $unsubscribe_url = home_url('/?yayrev_unsubscribe=1');

        return $email_template->render(\YayRev\Models\EmailQueue::TYPE_REVIEW_REQUEST, [
            'customer_name' => $placeholders['customer_name'] ?? 'Customer',
            'order' => null,
            'products' => $sample_products,
            'review_url' => $review_url,
            'unsubscribe_url' => $unsubscribe_url,
            'placeholders' => $placeholders,
            'email_template' => $template_content,
        ]);
    }

    /**
     * Get sample products for email preview
     */
    private function get_sample_products_for_preview(): array {
        // Try to get a real product for realistic preview
        $products = wc_get_products([
            'limit' => 1,
            'status' => 'publish',
            'orderby' => 'rand',
        ]);

        if (!empty($products)) {
            return $products;
        }

        // Return empty array - template will handle gracefully
        return [];
    }

    /**
     * Get sample placeholder data for preview
     */
    private function get_preview_placeholders(string $type): array {
        $common = [
            'customer_name' => 'Sarah',
            'store_name' => get_bloginfo('name') ?: 'Your Store',
        ];

        if ($type === 'reward') {
            return array_merge($common, [
                'product_name' => 'Wireless Headphones',
                'coupon_code' => 'REWARD-XXXX',
                'discount' => '10%',
                'expires_days' => '30',
            ]);
        }

        // Automation/reminder type
        return array_merge($common, [
            'order_id' => '1042',
            'product_name' => 'Wireless Headphones',
        ]);
    }

    /**
     * Replace placeholders in text
     */
    private function replace_preview_placeholders(string $text, array $placeholders): string {
        foreach ($placeholders as $key => $value) {
            $text = str_replace('{' . $key . '}', $value, $text);
        }
        return $text;
    }

    /**
     * Render reward email preview matching the actual reward email template
     */
    private function render_reward_preview(string $heading, string $body): string {
        $store_name = get_bloginfo('name') ?: 'Your Store';
        $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop');
        $sample_coupon = 'REWARD-XXXX';
        $sample_discount = '10%';
        $sample_expiry = date_i18n(get_option('date_format'), strtotime('+30 days'));

        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title><?php esc_html_e('Your Review Reward', 'yay-customer-reviews-woocommerce'); ?></title>
        </head>
        <body style="margin: 0; padding: 0; background-color: #f7f7f7; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
            <table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f7f7f7;">
                <tr>
                    <td align="center" style="padding: 40px 20px;">
                        <table border="0" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #ffffff; border-radius: 8px; overflow: hidden;">
                            <tr>
                                <td align="center" style="padding: 30px 40px 20px;">
                                    <h1 style="margin: 0; font-size: 24px; color: #333; text-align: center;">
                                        <?php echo esc_html($store_name); ?>
                                    </h1>
                                </td>
                            </tr>
                            <?php if (!empty($heading)) : ?>
                            <tr>
                                <td align="center" style="padding: 0 40px 10px;">
                                    <h2 style="margin: 0; font-size: 20px; color: #333; text-align: center;">
                                        <?php echo esc_html($heading); ?>
                                    </h2>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr>
                                <td style="padding: 20px 40px;">
                                    <p style="margin: 0 0 20px; color: #333; line-height: 1.6; text-align: center;">
                                        <?php echo nl2br(wp_kses_post($body)); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 0 40px 30px;">
                                    <div style="background: #f8f9fa; border-radius: 8px; padding: 25px; text-align: center;">
                                        <p style="margin: 0 0 10px; font-size: 14px; color: #666;">
                                            <?php esc_html_e('Your coupon code:', 'yay-customer-reviews-woocommerce'); ?>
                                        </p>
                                        <p style="margin: 0; font-size: 28px; font-weight: bold; color: #333; letter-spacing: 2px;">
                                            <?php echo esc_html($sample_coupon); ?>
                                        </p>
                                        <p style="margin: 15px 0 0; font-size: 18px; color: #047857;">
                                            <?php echo esc_html($sample_discount); ?>
                                            <?php esc_html_e('off your next order', 'yay-customer-reviews-woocommerce'); ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 0 40px 20px; text-align: center;">
                                    <p style="margin: 0; color: #666; font-size: 14px;">
                                        <?php
                                        printf(
                                            esc_html__('Valid until: %s', 'yay-customer-reviews-woocommerce'),
                                            $sample_expiry
                                        );
                                        ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <td align="center" style="padding: 0 40px 40px;">
                                    <a href="<?php echo esc_url($shop_url); ?>"
                                       style="display: inline-block; padding: 14px 32px; font-size: 16px; font-weight: 600; color: #ffffff; text-decoration: none; background-color: #3498db; border-radius: 6px;">
                                        <?php esc_html_e('Shop Now', 'yay-customer-reviews-woocommerce'); ?>
                                    </a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

}
