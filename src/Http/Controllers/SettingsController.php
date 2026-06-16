<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

class SettingsController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'settings';

    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // GET /yayrev/v1/settings
        register_rest_route($this->namespace, '/' . $this->rest_base, [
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

        // GET /yayrev/v1/settings/{group}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<group>[a-z_]+)', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_settings_group'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'group' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_key',
                    ],
                ],
            ],
        ]);

        // POST /yayrev/v1/settings/reset
        register_rest_route($this->namespace, '/' . $this->rest_base . '/reset', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'reset_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // POST /yayrev/v1/onboarding/complete
        register_rest_route($this->namespace, '/onboarding/complete', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'complete_onboarding'],
                'permission_callback' => [$this, 'permissions_check'],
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
     * Get all settings
     */
    public function get_settings(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response([
            'success' => true,
            'data' => $this->get_masked_settings(),
        ], 200);
    }

    /**
     * Update settings
     */
    public function update_settings(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        if (empty($params)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('No settings provided.', 'yay-customer-reviews-woocommerce'),
            ], 400);
        }

        // Skip masked WhatsApp auth_token — user did not change it
        if (isset($params['whatsapp']['auth_token']) && str_starts_with((string) $params['whatsapp']['auth_token'], '••••')) {
            unset($params['whatsapp']['auth_token']);
        }

        // Sanitize and validate
        $sanitized = $this->sanitize_settings($params);
        $this->settings->update($sanitized);

        return new WP_REST_Response([
            'success' => true,
            'data' => $this->get_masked_settings(),
            'message' => __('Settings updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Returns all settings with sensitive fields masked
     */
    private function get_masked_settings(): array {
        $data = $this->settings->get_all();

        if (!empty($data['whatsapp']['auth_token'])) {
            $token = (string) $data['whatsapp']['auth_token'];
            $data['whatsapp']['auth_token'] = strlen($token) < 4 ? '••••' : ('••••' . substr($token, -4));
        }

        return $data;
    }

    /**
     * Get settings group
     */
    public function get_settings_group(WP_REST_Request $request): WP_REST_Response {
        $group = $request->get_param('group');
        $data = $this->settings->get_group($group);

        if (empty($data)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Settings group not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    /**
     * Reset settings
     */
    public function reset_settings(WP_REST_Request $request): WP_REST_Response {
        $this->settings->reset();

        return new WP_REST_Response([
            'success' => true,
            'data' => $this->settings->get_all(),
            'message' => __('Settings reset to defaults.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Complete onboarding and save initial settings
     */
    public function complete_onboarding(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        // Apply onboarding settings
        $settings_to_update = [];

        // Media enabled
        if (isset($params['mediaEnabled'])) {
            $settings_to_update['media'] = [
                'enable_media_uploads' => (bool) $params['mediaEnabled'],
            ];
        }

        // Update settings
        if (!empty($settings_to_update)) {
            $this->settings->update($settings_to_update);
        }

        // Email delay - update the default automation rule
        if (isset($params['emailDelayDays'])) {
            $delay_value = absint($params['emailDelayDays']);
            $this->settings->update_automation_rule('default_review_request', [
                'delay_value' => $delay_value,
                'delay_unit' => 'days',
            ]);
        }

        // Mark onboarding as complete
        update_option('yayrev_onboarding_complete', true);

        return new WP_REST_Response([
            'success' => true,
            'data' => $this->settings->get_all(),
            'message' => __('Onboarding completed successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Sanitize settings input
     */
    private function sanitize_settings(array $settings): array {
        $sanitized = [];

        foreach ($settings as $group => $values) {
            if (!is_array($values)) {
                continue;
            }

            $sanitized[$group] = [];

            foreach ($values as $key => $value) {
                $sanitized[$group][$key] = $this->sanitize_value($value);
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize single value
     */
    private function sanitize_value($value) {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return absint($value);
        }

        if (is_float($value)) {
            return (float) $value;
        }

        if (is_array($value)) {
            return array_map([$this, 'sanitize_value'], $value);
        }

        return sanitize_textarea_field($value);
    }
}
