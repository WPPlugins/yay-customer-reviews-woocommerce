<?php
namespace YayRev\Integrations\YayMail\Emails;

use YayMail\Abstracts\BaseEmail;
use YayMail\Elements\ElementsLoader;
use YayMail\Utils\TemplateHelpers;
use YayRev\Integrations\YayMail\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Review Request Email Factory for YayMail
 *
 * Creates dynamic email instances per automation rule.
 * Each rule gets its own customizable template in YayMail.
 *
 * Unlike WooCommerce emails, YayReviews emails are triggered by
 * Action Scheduler, not WC order hooks. This class does NOT hook
 * into wc_get_template - rendering is handled by YayMailBridge.
 *
 * Render data keys available for shortcodes:
 * - customer_name: Customer first name
 * - order_id: WC order number
 * - order: WC_Order object
 * - products: Array of WC_Product objects
 * - review_url: URL to leave review
 * - unsubscribe_url: Unsubscribe link
 * - store_name: Site name
 * - product_name: Comma-separated product names
 * - rule_id: Automation rule ID
 */
class ReviewRequestEmail extends BaseEmail {

    /** @var string Rule ID this instance belongs to */
    private string $rule_id = '';

    /** @var string Rule name for display */
    private string $rule_name = '';

    /**
     * Factory method - creates email instance for specific rule
     *
     * @param array $rule Automation rule data with 'id' and 'name' keys
     * @return self New instance configured for this rule
     */
    public static function create_for_rule(array $rule): self {
        $instance = new self();
        $rule_id = $rule['id'] ?? '';

        if ( ( $rule['channel'] ?? 'email' ) === 'whatsapp' ) {
            throw new \InvalidArgumentException(
                sprintf('Invalid channel: %s', sanitize_text_field($rule['channel']))
            );
        }

        // Validate rule ID format - must be alphanumeric with underscores/hyphens
        if (empty($rule_id) || !preg_match('/^[a-zA-Z0-9_-]+$/', $rule_id)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid rule ID format: %s', sanitize_text_field($rule_id))
            );
        }

        
        $settings_repository = yayrev_get_service('settings');
        
        if ( empty( $settings_repository ) ) {
            throw new \InvalidArgumentException(
                sprintf('Settings repository not found: %s', sanitize_text_field($template_id))
            );
        }
        
        $template_id = $rule['template_id'] ?? '';
        $templates = $settings_repository->get('email.templates', []);
        $current_template = $templates[$template_id] ?? null;

        if ( empty( $current_template ) ) {
            throw new \InvalidArgumentException(
                sprintf('Invalid review request template ID: %s', sanitize_text_field($template_id))
            );
        }

        $instance->rule_id = $rule_id;
        $instance->rule_name = $rule['name'] ?? __('Review Request', 'yay-customer-reviews-woocommerce');

        // Dynamic ID based on rule - unique per automation rule
        $instance->id = 'yayrev_review_request_' . $instance->rule_id;

        // Display in YayMail customizer
        $instance->title = 'YayReviews: ' . ( $current_template['name'] ?? $instance->rule_name );

        // Email recipient type
        $instance->recipient = 'customer';

        // Source plugin identification
        $instance->source = [
            'plugin_id'   => 'yayreviews',
            'plugin_name' => 'YayReviews',
        ];

        // Has order context - enables order-related shortcodes
        $instance->email_types = [YAYMAIL_WITH_ORDER_EMAILS];

        // Render priority
        $instance->render_priority = 10;

        return $instance;
    }

    /**
     * Get rule ID for this email instance
     */
    public function get_rule_id(): string {
        return $this->rule_id;
    }

    /**
     * Get rule name for this email instance
     */
    public function get_rule_name(): string {
        return $this->rule_name;
    }

    /**
     * Get default drag-drop elements for YayMail editor
     *
     * These elements appear when user first opens template in YayMail.
     * User can customize, reorder, or remove these elements.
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
                    'rich_text' => __('How was your purchase?', 'yay-customer-reviews-woocommerce'),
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
            // Product cards stay out of the default layout; the element is still
            // registered, so it can be added in the YayMail editor.
            // [
            //     'type'       => 'yayrev_product_cards',
            //     'attributes' => [],
            // ],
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
                    'text' => __('Write a Review', 'yay-customer-reviews-woocommerce'),
                    'url' => '[yaymail_yayrev_review_url]',
                ],
            ],
            // Footer text with unsubscribe link
            [
                'type'       => 'Text',
                'attributes' => [
                    'padding'   => [
                        'top'    => 20,
                        'bottom' => 10,
                        'left'   => 50,
                        'right'  => 50,
                    ],
                    'rich_text' => '<p style="text-align:center;font-size:12px;color:#666;">' .
                        __('It only takes a minute and helps us improve!', 'yay-customer-reviews-woocommerce') .
                        '<br><a href="[yaymail_yayrev_unsubscribe_url]">' .
                        __('Unsubscribe from review requests', 'yay-customer-reviews-woocommerce') .
                        '</a></p>',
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
        return Bootstrap::get_template_path('review-request.php');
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
            <?php
            printf(
                /* translators: %s: Store name shortcode */
                esc_html__('Thank you for your recent purchase from %s!', 'yay-customer-reviews-woocommerce'),
                '[yaymail_yayrev_store_name]'
            );
            ?>
        </p>
        <p style="<?php echo esc_attr($style); ?>">
            <?php esc_html_e("We'd love to hear your thoughts on the products you received. Your feedback helps other customers and helps us improve.", 'yay-customer-reviews-woocommerce'); ?>
        </p>
        <p style="<?php echo esc_attr($style); ?>">
            <strong><?php esc_html_e('Order:', 'yay-customer-reviews-woocommerce'); ?></strong> #[yaymail_yayrev_order_id]
        </p>
        <?php
        return ob_get_clean();
    }

    /**
     * Check if this email type exists/is valid
     *
     * For YayReviews emails, this always returns true when the plugin is active.
     * Unlike WC emails, we don't need to check WC_Emails::instance().
     *
     * @return bool
     */
    public function is_existed() {
        return true;
    }
}
