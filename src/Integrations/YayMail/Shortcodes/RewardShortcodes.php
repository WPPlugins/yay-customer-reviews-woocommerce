<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Shortcodes for Reward emails (Premium)
 *
 * These shortcodes provide coupon and reward-related data.
 */
class RewardShortcodes extends BaseShortcode {
    use SingletonTrait;

    protected function __construct() {
        // Only initialize if premium features available
        if (!class_exists('YayRev\\Premium\\Services\\RewardService')) {
            return;
        }

        // Get only reward email IDs
        $this->available_email_ids = Bootstrap::get_reward_email_ids();

        if (!empty($this->available_email_ids)) {
            parent::__construct();
        }
    }

    /**
     * Define reward specific shortcodes
     */
    public function get_shortcodes() {
        $group = 'yayreviews_reward';

        return [
            [
                'name'        => 'yaymail_yayrev_reward_amount',
                'description' => __('Reward/discount amount (e.g., "$10" or "10%")', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'reward_amount'],
            ],
            [
                'name'        => 'yaymail_yayrev_reward_code',
                'description' => __('Reward coupon code', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'reward_code'],
            ],
            [
                'name'        => 'yaymail_yayrev_reward_expiry',
                'description' => __('Reward expiry date', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'reward_expiry'],
            ],
            [
                'name'        => 'yaymail_yayrev_reviewed_product_name',
                'description' => __('Name of the reviewed product', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'reviewed_product_name'],
            ],
            [
                'name'        => 'yaymail_yayrev_reward_type',
                'description' => __('Reward type (percent or fixed)', 'yay-customer-reviews-woocommerce'),
                'group'       => $group,
                'callback'    => [$this, 'reward_type'],
            ],
        ];
    }

    /**
     * Check if in sample/preview mode
     */
    private function is_sample(array $args): bool {
        $render_data = $args['render_data'] ?? [];
        return !empty($render_data['is_sample'])
            || !empty($args['is_placeholder'])
            || !empty($render_data['is_customized_preview']);
    }

    /**
     * Get render data value
     */
    private function get_data(array $args, string $key, $default = '') {
        $render_data = $args['render_data'] ?? [];
        return $render_data[$key] ?? $default;
    }

    /**
     * Reward amount shortcode
     */
    public function reward_amount(array $args) {
        if ($this->is_sample($args)) {
            return '10%';
        }
        return $this->get_data($args, 'reward_amount', '');
    }

    /**
     * Reward code shortcode
     */
    public function reward_code(array $args) {
        if ($this->is_sample($args)) {
            return 'THANKYOU10';
        }
        return $this->get_data($args, 'reward_code', '');
    }

    /**
     * Reward expiry date shortcode
     */
    public function reward_expiry(array $args) {
        if ($this->is_sample($args)) {
            return date_i18n(get_option('date_format'), strtotime('+30 days'));
        }
        return $this->get_data($args, 'reward_expiry', '');
    }

    /**
     * Reviewed product name shortcode
     */
    public function reviewed_product_name(array $args) {
        if ($this->is_sample($args)) {
            return __('Sample Product', 'yay-customer-reviews-woocommerce');
        }
        return $this->get_data($args, 'reviewed_product_name', '');
    }

    /**
     * Reward type shortcode (percent or fixed)
     */
    public function reward_type(array $args) {
        if ($this->is_sample($args)) {
            return __('percent', 'yay-customer-reviews-woocommerce');
        }
        return $this->get_data($args, 'reward_type', '');
    }
}
