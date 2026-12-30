<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Contracts\SettingsInterface;
use YayRev\Services\AppearanceService;
use YayRev\Support\Capabilities;
use YayRev\Support\RatingFilter;
use YayRev\Support\UploadFolder;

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
                'permission_callback' => [$this, 'view_permission'],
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
                'permission_callback' => [$this, 'view_permission'],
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
        return Capabilities::can(Capabilities::MANAGE_SETTINGS);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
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

        // The SPA sends the whole settings blob back; a still-masked secret means the user did not change it.
        $params = $this->strip_masked_secrets($params);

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
     * Secrets never returned in clear: settings GETs are readable by every
     * YayReviews viewer (yayrev_view), not only settings managers.
     * group => keys.
     */
    private const SECRET_KEYS = [
        'whatsapp'      => ['auth_token'],
        'ai_summary'    => ['api_key'],
        'store_reviews' => ['trustpilot_api_key'],
    ];

    private const MASK_PREFIX = '••••';

    /**
     * Returns all settings with sensitive fields masked
     */
    private function get_masked_settings(): array {
        $data = $this->settings->get_all();
        foreach (self::SECRET_KEYS as $group => $keys) {
            if (isset($data[$group]) && is_array($data[$group])) {
                $data[$group] = $this->mask_group($group, $data[$group]);
            }
        }
        return $data;
    }

    /**
     * Mask the secrets of one settings group (last 4 characters kept as a hint).
     */
    private function mask_group(string $group, array $data): array {
        foreach (self::SECRET_KEYS[$group] ?? [] as $key) {
            if (!empty($data[$key])) {
                $secret     = (string) $data[$key];
                $data[$key] = strlen($secret) < 4 ? self::MASK_PREFIX : (self::MASK_PREFIX . substr($secret, -4));
            }
        }
        return $data;
    }

    /**
     * Drop secrets that come back still masked so a save never overwrites a
     * stored key with its mask.
     */
    private function strip_masked_secrets(array $params): array {
        foreach (self::SECRET_KEYS as $group => $keys) {
            foreach ($keys as $key) {
                if (isset($params[$group][$key]) && str_starts_with((string) $params[$group][$key], self::MASK_PREFIX)) {
                    unset($params[$group][$key]);
                }
            }
        }
        return $params;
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
            'data' => $this->mask_group($group, $data),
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

            // Saved only through /ai-summary/settings, which checks each value and the own-key setup.
            if ($group === 'ai_summary') {
                continue;
            }

            // Colours land in a <style> block: hex only, never free text.
            if ($group === 'appearance') {
                $sanitized[$group] = AppearanceService::sanitize($values);
                continue;
            }

            // Email templates and sender settings have their own routes; this one saves only the review-request keys.
            if ($group === 'email') {
                $values = array_intersect_key($values, array_flip(['repeat_purchase', 'repeat_purchase_months', 'variation_lines']));
            }

            $sanitized[$group] = [];

            // A folder name, never a path (Support\UploadFolder).
            if ($group === 'media' && array_key_exists('upload_folder', $values)) {
                $values['upload_folder'] = UploadFolder::sanitize($values['upload_folder']);
            }

            foreach ($values as $key => $value) {
                $sanitized[$group][$key] = $this->sanitize_value($value);
            }

            if ($group === 'social_proof' && array_key_exists('popup_rating_mode', $sanitized[$group])) {
                $sanitized[$group]['popup_rating_mode'] = RatingFilter::normalize_mode($sanitized[$group]['popup_rating_mode']);
            }

            if ($group === 'general' && array_key_exists('review_limit_by', $sanitized[$group])) {
                $sanitized[$group]['review_limit_by'] = $sanitized[$group]['review_limit_by'] === 'purchase' ? 'purchase' : 'customer';
            }

            if ($group === 'general' && array_key_exists('purchase_unit', $sanitized[$group])) {
                $sanitized[$group]['purchase_unit'] = $sanitized[$group]['purchase_unit'] === 'item' ? 'item' : 'order';
            }

            if ($group === 'email') {
                if (array_key_exists('repeat_purchase', $sanitized[$group])) {
                    $sanitized[$group]['repeat_purchase'] = in_array($sanitized[$group]['repeat_purchase'], ['never', 'after', 'every'], true) ? $sanitized[$group]['repeat_purchase'] : '';
                }
                if (array_key_exists('repeat_purchase_months', $sanitized[$group])) {
                    $sanitized[$group]['repeat_purchase_months'] = max(1, min(120, (int) $sanitized[$group]['repeat_purchase_months']));
                }
                if (array_key_exists('variation_lines', $sanitized[$group])) {
                    $sanitized[$group]['variation_lines'] = $sanitized[$group]['variation_lines'] === 'item' ? 'item' : 'product';
                }
            }

            if ($group === 'review_form') {
                if (array_key_exists('form_style', $sanitized[$group])) {
                    $sanitized[$group]['form_style'] = $sanitized[$group]['form_style'] === 'steps' ? 'steps' : 'classic';
                }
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
