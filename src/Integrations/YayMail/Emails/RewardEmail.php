<?php
namespace YayRev\Integrations\YayMail\Emails;

use YayMail\Abstracts\BaseEmail;
use YayMail\Elements\ElementsLoader;
use YayMail\Utils\TemplateHelpers;
use YayRev\Integrations\YayMail\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Reward Email Factory for YayMail (Premium)
 *
 * Creates dynamic email instances per reward item.
 * Each reward gets its own customizable template in YayMail.
 *
 * Render data keys available for shortcodes:
 * - customer_name: Customer first name
 * - reward_amount: Discount amount (e.g., "10%" or "$5")
 * - reward_code: Coupon code
 * - reward_expiry: Expiration date
 * - store_name: Site name
 * - reviewed_product_name: Name of reviewed product
 * - reward_id: Reward item ID
 * - shop_url: Shop page URL
 */
class RewardEmail extends BaseEmail {

    /** @var string Reward ID this instance belongs to */
    private string $reward_id = '';

    /** @var string Reward name for display */
    private string $reward_name = '';

    /**
     * Factory method - creates email instance for specific reward
     *
     * @param array $reward Reward item data with 'id' and 'name' keys
     * @return self New instance configured for this reward
     */
    public static function create_for_reward(array $reward): self {
        $instance = new self();
        $reward_id = $reward['id'] ?? '';

        // Validate reward ID format - must be alphanumeric with underscores/hyphens
        if (empty($reward_id) || !preg_match('/^[a-zA-Z0-9_-]+$/', $reward_id)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid reward ID format: %s', sanitize_text_field($reward_id))
            );
        }

        
        $settings_repository = yayrev_get_service('settings');
        
        if ( empty( $settings_repository ) ) {
            throw new \InvalidArgumentException(
                sprintf('Settings repository not found: %s', sanitize_text_field($template_id))
            );
        }
        
        $template_id = $reward['template_id'] ?? '';
        $templates = $settings_repository->get('email.templates', []);
        $current_template = $templates[$template_id] ?? null;

        if ( empty( $current_template ) ) {
            throw new \InvalidArgumentException(
                sprintf('Invalid reward template ID: %s', sanitize_text_field($template_id))
            );
        }

        $instance->reward_id = $reward_id;
        $instance->reward_name = $reward['name'] ?? __('Review Reward', 'yay-customer-reviews-woocommerce');

        // Dynamic ID based on reward - unique per reward item
        $instance->id = 'yayrev_reward_' . $instance->reward_id;

        // Display in YayMail customizer
        $instance->title = 'YayReviews Reward: ' . ( $current_template['name'] ?? $instance->reward_name );

        // Email recipient type
        $instance->recipient = 'customer';

        // Source plugin identification
        $instance->source = [
            'plugin_id'   => 'yayreviews',
            'plugin_name' => 'YayReviews',
        ];

        // No order context for reward emails - triggered after review submission
        $instance->email_types = [YAYMAIL_NON_ORDER_EMAILS];

        // Render priority
        $instance->render_priority = 10;

        return $instance;
    }

    /**
     * Get reward ID for this email instance
     */
    public function get_reward_id(): string {
        return $this->reward_id;
    }

    /**
     * Get reward name for this email instance
     */
    public function get_reward_name(): string {
        return $this->reward_name;
    }

    /**
     * Get default drag-drop elements for YayMail editor
     *
     * @return array Array of element configurations
     */
    public function get_default_elements() {
        $paragraph_style = TemplateHelpers::get_style([
            'margin'    => '0px 0px 15px',
            'font-size' => '14px',
            'color'     => '#333333',
        ]);

        return ElementsLoader::load_elements([
            // Logo element
            [
                'type' => 'Logo',
            ],
            // Email heading
            [
                'type'       => 'Heading',
                'attributes' => [
                    'rich_text' => __('Thank you for your review!', 'yay-customer-reviews-woocommerce'),
                ],
            ],
            // Main content with shortcodes
            [
                'type'       => 'Text',
                'attributes' => [
                    'padding'   => [
                        'top'    => 15,
                        'bottom' => 15,
                        'left'   => 50,
                        'right'  => 50,
                    ],
                    'rich_text' => $this->get_default_content($paragraph_style),
                ],
            ],
            // Divider
            [
                'type'       => 'Divider',
                'attributes' => [
                    'padding' => [
                        'top'    => 10,
                        'bottom' => 10,
                        'left'   => 0,
                        'right'  => 0,
                    ],
                ],
            ],
            // Coupon code display
            [
                'type'       => 'Text',
                'attributes' => [
                    'padding'   => [
                        'top'    => 10,
                        'bottom' => 20,
                        'left'   => 50,
                        'right'  => 50,
                    ],
                    'rich_text' =>
                        '<p style="text-align:center;font-size:14px;color:#666;margin:0 0 10px;">' .
                        __('Your coupon code:', 'yay-customer-reviews-woocommerce') .
                        '</p>' .
                        '<p style="text-align:center;font-size:28px;font-weight:bold;color:#2ecc71;margin:0 0 10px;letter-spacing:2px;">' .
                        '[yaymail_yayrev_reward_code]' .
                        '</p>' .
                        '<p style="text-align:center;font-size:16px;color:#333;margin:0;">' .
                        sprintf(
                            /* translators: %s: Reward amount shortcode */
                            __('Save %s on your next purchase', 'yay-customer-reviews-woocommerce'),
                            '[yaymail_yayrev_reward_amount]'
                        ) .
                        '</p>',
                ],
            ],
            // Expiry info
            [
                'type'       => 'Text',
                'attributes' => [
                    'padding'   => [
                        'top'    => 0,
                        'bottom' => 20,
                        'left'   => 50,
                        'right'  => 50,
                    ],
                    'rich_text' =>
                        '<p style="text-align:center;font-size:12px;color:#999;margin:0;">' .
                        sprintf(
                            /* translators: %s: Expiry date shortcode */
                            __('Valid until: %s', 'yay-customer-reviews-woocommerce'),
                            '[yaymail_yayrev_reward_expiry]'
                        ) .
                        '</p>',
                ],
            ],
            // CTA Button
            [
                'type'       => 'Button',
                'attributes' => [
                    'padding' => [
                        'top'    => 20,
                        'bottom' => 20,
                        'left'   => 0,
                        'right'  => 0,
                    ],
                    'text'             => __('Shop Now', 'yay-customer-reviews-woocommerce'),
                    'link'             => '[yaymail_yayrev_shop_url]',
                    'background_color' => '#2ecc71',
                ],
            ],
            // Footer element
            [
                'type' => 'Footer',
            ],
        ]);
    }

    /**
     * Get template path for YayMail rendering
     *
     * @return string Full path to template file
     */
    public function get_template_path() {
        return Bootstrap::get_template_path('reward.php');
    }

    /**
     * Build default email body content with shortcodes
     *
     * @param string $style CSS style string for paragraphs
     * @return string HTML content with YayMail shortcodes
     */
    private function get_default_content(string $style): string {
        ob_start();
        ?>
        <p style="<?php echo esc_attr($style); ?>">
            <?php
            printf(
                /* translators: %s: Customer name shortcode */
                esc_html__('Hi %s,', 'yay-customer-reviews-woocommerce'),
                '[yaymail_yayrev_customer_name]'
            );
            ?>
        </p>
        <p style="<?php echo esc_attr($style); ?>">
            <?php esc_html_e('Thank you for taking the time to share your feedback! We really appreciate it.', 'yay-customer-reviews-woocommerce'); ?>
        </p>
        <p style="<?php echo esc_attr($style); ?>">
            <?php esc_html_e('As a token of our appreciation, here is a special reward for your next purchase:', 'yay-customer-reviews-woocommerce'); ?>
        </p>
        <?php
        return ob_get_clean();
    }

    /**
     * Check if this email type exists/is valid
     *
     * Only returns true when premium RewardService is available.
     *
     * @return bool
     */
    public function is_existed() {
        return class_exists('YayRev\\Premium\\Services\\RewardService');
    }
}
