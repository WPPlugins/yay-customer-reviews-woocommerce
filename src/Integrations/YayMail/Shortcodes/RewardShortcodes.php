<?php
namespace YayRev\Integrations\YayMail\Shortcodes;

use YayMail\Abstracts\BaseShortcode;
use YayRev\SingletonTrait;
use YayRev\Integrations\YayMail\Bootstrap;
use YayRev\Integrations\YayMail\RenderDataResolver;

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
     * Resolve render_data for the current email (config/order-aware, sample fallback).
     */
    private function resolved(array $args): array {
        $email_id = '';
        $template = $args['template'] ?? null;
        if ($template && method_exists($template, 'get_name')) {
            $email_id = (string) $template->get_name();
        }
        return RenderDataResolver::resolve($email_id, $args['render_data'] ?? []);
    }

    /**
     * Reward amount shortcode
     */
    public function reward_amount(array $args) {
        return $this->resolved($args)['reward_amount'] ?? '';
    }

    /**
     * Reward code shortcode
     */
    public function reward_code(array $args) {
        return $this->resolved($args)['reward_code'] ?? '';
    }

    /**
     * Reward expiry date shortcode
     */
    public function reward_expiry(array $args) {
        return $this->resolved($args)['reward_expiry'] ?? '';
    }

    /**
     * Reviewed product name shortcode
     */
    public function reviewed_product_name(array $args) {
        return $this->resolved($args)['reviewed_product_name'] ?? '';
    }

    /**
     * Reward type shortcode (percent or fixed)
     */
    public function reward_type(array $args) {
        return $this->resolved($args)['reward_type'] ?? '';
    }
}
