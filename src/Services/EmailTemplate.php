<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\EmailQueue;
use YayRev\Support\EmailText;

defined('ABSPATH') || exit;

/**
 * EmailTemplate - Renders email templates with WooCommerce styling
 *
 * Supports theme overrides and plugin filters:
 *
 * Theme Override Locations (in order of priority):
 *   1. theme/woocommerce/emails/yayrev-{template}.php
 *   2. theme/yay-customer-reviews-woocommerce/emails/{template}.php
 *   3. plugin/templates/emails/{template}.php
 *
 * Available Filters:
 *   - yayrev_email_subject
 *   - yayrev_email_heading
 *   - yayrev_email_content
 *   - yayrev_email_template_data
 *   - yayrev_email_button_html
 *   - yayrev_email_product_card_html
 *
 * Available Actions:
 *   - yayrev_email_before_content
 *   - yayrev_email_after_content
 *   - yayrev_email_before_products
 *   - yayrev_email_after_products
 */
class EmailTemplate {
    private SettingsInterface $settings;
    private ?EmailTrackingService $tracking_service = null;
    private ?int $current_queue_id = null;
    private string $email_heading = '';
    private string $current_email_type = '';

    /**
     * Template directory within WooCommerce theme folder
     */
    private const WC_TEMPLATE_PATH = 'emails/';

    /**
     * Plugin template base directory
     */
    private const PLUGIN_TEMPLATE_PATH = 'templates/emails/';

    public function __construct(SettingsInterface $settings, ?EmailTrackingService $tracking_service = null) {
        $this->settings = $settings;
        $this->tracking_service = $tracking_service;
    }

    /**
     * Set current queue ID for tracking
     */
    public function set_queue_id(int $queue_id): void {
        $this->current_queue_id = $queue_id;
    }

    /**
     * Get email subject
     *
     * @param string $email_type Email type constant
     * @param array $placeholders Placeholder replacements
     * @param array|null $template Optional template with 'subject' key
     * @return string Filtered subject
     */
    public function get_subject(string $email_type, array $placeholders = [], ?array $template = null): string {
        // Use template subject if provided, fallback to default
        $subject = $template['subject'] ?? $this->settings->get(
            'email.templates.tpl_default_review_request.subject',
            __('How was your recent purchase, {customer_name}?', 'yay-customer-reviews-woocommerce')
        );

        $subject = EmailText::plain($this->replace_placeholders($subject, $placeholders));

        /**
         * Filter the email subject
         *
         * @param string $subject The email subject
         * @param string $email_type The email type
         * @param array $placeholders Available placeholders
         */
        return apply_filters('yayrev_email_subject', $subject, $email_type, $placeholders);
    }

    /**
     * Get email heading
     *
     * @param string $email_type Email type constant
     * @param array $placeholders Placeholder replacements
     * @param array|null $template Optional template with 'heading' key
     * @return string Filtered heading
     */
    public function get_heading(string $email_type, array $placeholders = [], ?array $template = null): string {
        // Use template heading if provided, fallback to default
        $heading = $template['heading'] ?? $this->settings->get(
            'email.templates.tpl_default_review_request.heading',
            __('How was your purchase?', 'yay-customer-reviews-woocommerce')
        );

        $heading = $this->replace_placeholders($heading, $placeholders);

        /**
         * Filter the email heading
         *
         * @param string $heading The email heading
         * @param string $email_type The email type
         * @param array $placeholders Available placeholders
         */
        return apply_filters('yayrev_email_heading', $heading, $email_type, $placeholders);
    }

    /**
     * Render email template with WooCommerce styling
     *
     * @param string $email_type Email type constant
     * @param array $data Template data (may include 'template' key with template content)
     * @return string Rendered email HTML
     */
    public function render(string $email_type, array $data = []): string {
        $this->current_email_type = $email_type;

        // Extract email template content if provided (subject, heading, body)
        $email_template_content = $data['email_template'] ?? null;

        // Set email heading
        $this->email_heading = $this->get_heading($email_type, $data['placeholders'] ?? [], $email_template_content);

        // Make template helper and email type available
        $data['template'] = $this;
        $data['email_type'] = $email_type;
        $data['email_template_content'] = $email_template_content;
        $data['email_heading'] = $this->email_heading;

        /**
         * Filter template data before rendering
         *
         * @param array $data Template data
         * @param string $email_type The email type
         */
        $data = apply_filters('yayrev_email_template_data', $data, $email_type);

        // Get template name
        $template_name = $this->get_template_name($email_type);

        if (!$template_name) {
            return '';
        }

        // Buffer output
        ob_start();

        // Use WooCommerce email header
        $this->render_wc_header();

        /**
         * Action before email content
         *
         * @param string $email_type The email type
         * @param array $data Template data
         */
        do_action('yayrev_email_before_content', $email_type, $data);

        // Render the template using WooCommerce's template system
        $this->render_template($template_name, $data);

        /**
         * Action after email content
         *
         * @param string $email_type The email type
         * @param array $data Template data
         */
        do_action('yayrev_email_after_content', $email_type, $data);

        // Use WooCommerce email footer
        $this->render_wc_footer();

        $content = ob_get_clean();

        /**
         * Filter the final email content
         *
         * @param string $content The email HTML content
         * @param string $email_type The email type
         * @param array $data Template data
         */
        $content = apply_filters('yayrev_email_content', $content, $email_type, $data);

        // Apply tracking
        return $this->apply_styles($content);
    }

    /**
     * Wrap pre-rendered body HTML in the WooCommerce email header/footer.
     *
     * For emails that render their own body outside the review-request template
     * map (e.g. store review requests) but still want WC branding and styling.
     *
     * @param string $body Rendered inner HTML
     * @param string $heading Heading shown in the WC email header
     * @param string $email_type Email type, exposed to the header/content filters
     * @return string Full email HTML
     */
    public function wrap(string $body, string $heading, string $email_type = ''): string {
        $this->current_email_type = $email_type;
        $this->email_heading = $heading;

        ob_start();
        $this->render_wc_header();
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already-rendered template HTML
        $this->render_wc_footer();
        $content = ob_get_clean();

        $content = apply_filters('yayrev_email_content', $content, $email_type, ['body' => $body]);

        return $this->apply_styles($content);
    }

    /**
     * Get template name for email type
     */
    private function get_template_name(string $email_type): ?string {
        $template_map = [
            EmailQueue::TYPE_REVIEW_REQUEST => 'review-request.php',
        ];

        /**
         * Filter the template filename for an email type
         *
         * @param string|null $template The template filename
         * @param string $email_type The email type
         */
        return apply_filters('yayrev_email_template_name', $template_map[$email_type] ?? null, $email_type);
    }

    /**
     * Render template using WooCommerce's template loading system
     *
     * This allows themes to override templates in:
     *   - theme/woocommerce/emails/yayrev-{template}
     *   - theme/yay-customer-reviews-woocommerce/emails/{template}
     *
     * @param string $template_name Template filename
     * @param array $data Template variables
     */
    private function render_template(string $template_name, array $data): void {
        // Extract data for template
        extract($data);

        // Try WooCommerce template path first (theme/woocommerce/emails/yayrev-*)
        $wc_template = 'yayrev-' . $template_name;
        $wc_template_path = locate_template([
            'woocommerce/' . self::WC_TEMPLATE_PATH . $wc_template,
        ]);

        if ($wc_template_path) {
            include $wc_template_path;
            return;
        }

        // Try plugin's own theme override path (theme/yay-customer-reviews-woocommerce/emails/*)
        $theme_template = locate_template([
            'yay-customer-reviews-woocommerce/emails/' . $template_name,
        ]);

        if ($theme_template) {
            include $theme_template;
            return;
        }

        // Fall back to plugin template
        $plugin_template = YAYREV_PLUGIN_DIR . self::PLUGIN_TEMPLATE_PATH . $template_name;

        if (file_exists($plugin_template)) {
            include $plugin_template;
            return;
        }

        // Template not found - allow plugins to provide content
        /**
         * Action when template is not found - plugins can output content here
         *
         * @param string $template_name The template filename
         * @param string $email_type The email type
         * @param array $data Template data
         */
        do_action('yayrev_email_template_not_found', $template_name, $this->current_email_type, $data);
    }

    /**
     * Render WooCommerce email header
     */
    private function render_wc_header(): void {
        /**
         * Filter email heading before rendering header
         *
         * @param string $email_heading The email heading
         * @param string $email_type The email type
         */
        $heading = apply_filters('yayrev_email_header_heading', $this->email_heading, $this->current_email_type);

        wc_get_template(
            'emails/email-header.php',
            ['email_heading' => $heading]
        );
        echo '<style>#template_header_image *, #header_wrapper *, #template_footer * {text-align:center !important;}</style>';
    }

    /**
     * Render WooCommerce email footer
     */
    private function render_wc_footer(): void {
        wc_get_template('emails/email-footer.php');
    }

    /**
     * Apply inline styles
     */
    private function apply_styles(string $content): string {
        /**
         * Filter the rendered content. Tracking (pixel + link wrapping) is
         * applied afterwards by the sender via apply_tracking(), so it runs
         * once for both the built-in and the YayMail render paths.
         *
         * @param string $content The email content
         * @param string $email_type The email type
         * @param int|null $queue_id The queue ID for tracking
         */
        return apply_filters('yayrev_email_styled_content', $content, $this->current_email_type, $this->current_queue_id);
    }

    /**
     * Add the open-tracking pixel and wrap every link for click tracking.
     * No-op when tracking is disabled or no tracking service is wired.
     */
    public function apply_tracking(string $content, int $queue_id): string {
        $this->current_queue_id = $queue_id;

        if (!$this->should_track()) {
            return $content;
        }

        $content = $this->add_tracking_pixel($content);

        return $this->wrap_links_for_tracking($content);
    }

    /**
     * Check if tracking is enabled and available
     */
    private function should_track(): bool {
        if (!$this->tracking_service || !$this->current_queue_id) {
            return false;
        }

        return (bool) $this->settings->get('email.tracking_enabled', true);
    }

    /**
     * Add tracking pixel to email content
     */
    private function add_tracking_pixel(string $content): string {
        $pixel_url = $this->tracking_service->get_pixel_url($this->current_queue_id);

        $tracking_pixel = sprintf(
            '<img src="%s" alt="" width="1" height="1" style="display:block;width:1px;height:1px;border:0;" />',
            esc_url($pixel_url)
        );

        /**
         * Filter the tracking pixel HTML
         *
         * @param string $tracking_pixel The tracking pixel HTML
         * @param int $queue_id The queue ID
         */
        $tracking_pixel = apply_filters('yayrev_email_tracking_pixel', $tracking_pixel, $this->current_queue_id);

        // Debug: Log the pixel URL being added
        if (defined('WP_DEBUG') && WP_DEBUG) {
            yayrev_log('Adding tracking pixel to email', [
                'queue_id' => $this->current_queue_id,
                'pixel_url' => $pixel_url,
                'has_body_tag' => stripos($content, '</body>') !== false,
            ]);
        }

        if (stripos($content, '</body>') !== false) {
            $content = str_ireplace('</body>', $tracking_pixel . '</body>', $content);
        } else {
            $content .= $tracking_pixel;
        }

        return $content;
    }

    /**
     * Wrap links for click tracking
     */
    private function wrap_links_for_tracking(string $content): string {
        $pattern = '/<a\s+([^>]*?)href=["\']([^"\']+)["\']([^>]*?)>/i';

        $content = preg_replace_callback($pattern, function ($matches) {
            $before_href = $matches[1];
            // The attribute value is HTML (esc_url() wrote `&` as `&#038;`); decode it
            // back to the real URL before it is urlencoded into the tracking redirect,
            // otherwise the entity survives the round trip and `#038;…` becomes a
            // fragment on the landing page, dropping the query and the #reviews anchor.
            $url = html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $after_href = $matches[3];

            // Skip tracking for certain URLs
            if (
                strpos($url, 'yayrev_track') !== false ||
                strpos($url, 'mailto:') === 0 ||
                strpos($url, 'tel:') === 0 ||
                strpos($url, '#') === 0
            ) {
                return $matches[0];
            }

            /**
             * Filter whether to track this specific link
             *
             * @param bool $should_track Whether to track
             * @param string $url The URL
             * @param int|null $queue_id The queue ID
             */
            if (!apply_filters('yayrev_email_should_track_link', true, $url, $this->current_queue_id)) {
                return $matches[0];
            }

            $link_type = $this->detect_link_type($url);

            $tracked_url = $this->tracking_service->get_tracked_link(
                $this->current_queue_id,
                $url,
                $link_type
            );

            return sprintf('<a %shref="%s"%s>', $before_href, esc_url($tracked_url), $after_href);
        }, $content);

        return $content;
    }

    /**
     * Detect link type for analytics
     */
    private function detect_link_type(string $url): string {
        if (strpos($url, '#reviews') !== false || strpos($url, 'yayrev_order') !== false || strpos($url, RatingLinkService::ARG_TOKEN . '=') !== false) {
            return 'review';
        }

        if (strpos($url, 'yayrev_unsubscribe') !== false) {
            return 'unsubscribe';
        }

        if (strpos($url, '/product/') !== false || strpos($url, '?product=') !== false) {
            return 'product';
        }

        /**
         * Filter detected link type for custom link types
         *
         * @param string $type The detected link type
         * @param string $url The URL
         */
        return apply_filters('yayrev_email_link_type', 'general', $url);
    }

    /**
     * Replace placeholders in text
     */
    public function replace_placeholders(string $text, array $placeholders): string {
        /**
         * Filter available placeholders
         *
         * @param array $placeholders The placeholder key => value pairs
         * @param string $text The original text
         */
        $placeholders = apply_filters('yayrev_email_placeholders', $placeholders, $text);

        foreach ($placeholders as $key => $value) {
            $text = str_replace('{' . $key . '}', $value, $text);
        }

        return $text;
    }

    /**
     * Get button HTML
     *
     * @param string $text Button text
     * @param string $url Button URL
     * @param string $color Background color
     * @return string Button HTML
     */
    public function get_button(string $text, string $url, string $color = ''): string {
        // Use WC button color if not specified
        if (empty($color)) {
            $color = get_option('woocommerce_email_base_color', '#3858e9');
        }

        $html = sprintf(
            '<table border="0" cellpadding="0" cellspacing="0" style="margin: 20px 0;">
                <tr>
                    <td align="center" style="border-radius: 6px; background-color: %s;padding:0px;">
                        <a href="%s" target="_blank" style="display: inline-block; padding: 14px 32px; font-size: 16px; font-weight: 600; color: #ffffff; text-decoration: none; border-radius: 6px;">%s</a>
                    </td>
                </tr>
            </table>',
            esc_attr($color),
            esc_url($url),
            esc_html($text)
        );

        /**
         * Filter button HTML
         *
         * @param string $html The button HTML
         * @param string $text Button text
         * @param string $url Button URL
         * @param string $color Button color
         */
        return apply_filters('yayrev_email_button_html', $html, $text, $url, $color);
    }

    /**
     * Get product card HTML
     *
     * @param \WC_Product $product The product
     * @param string $review_url URL to write review
     * @param \WC_Order|null $order Order the email is for; when given, the card gets one-click rating stars
     * @param \WC_Product|null $shown Option bought, whose name and image the card shows; the stars still rate $product
     * @return string Product card HTML
     */
    public function get_product_card(\WC_Product $product, string $review_url, ?\WC_Order $order = null, ?\WC_Product $shown = null): string {
        $shown     = $shown ?? $product;
        $image_url = wp_get_attachment_image_url($shown->get_image_id(), 'thumbnail') ?: wc_placeholder_img_src('thumbnail');

        $html = sprintf(
            '<table border="0" cellpadding="0" cellspacing="0" width="100%%" style="margin: 15px 0; border: 1px solid #e5e5e5; border-radius: 8px; overflow: hidden;">
                <tr>
                    <td width="80" style="padding: 15px;">
                        <img src="%s" alt="%s" width="60" height="60" style="border-radius: 4px; object-fit: cover;" />
                    </td>
                    <td style="padding: 15px 15px 15px 0;">
                        <p style="margin: 0 0 8px; font-weight: 600; color: #333;">%s</p>
                        %s
                        <a href="%s" style="color: %s; text-decoration: none; font-size: 14px;">%s →</a>
                    </td>
                </tr>
            </table>',
            esc_url($image_url),
            esc_attr($shown->get_name()),
            esc_html($shown->get_name()),
            $order ? $this->get_rating_star_links($product, $order) : '',
            esc_url($review_url),
            esc_attr(get_option('woocommerce_email_base_color', '#3858e9')),
            esc_html__('Write a review', 'yay-customer-reviews-woocommerce')
        );

        /**
         * Filter product card HTML
         *
         * @param string $html The product card HTML
         * @param \WC_Product $product The product
         * @param string $review_url The review URL
         */
        return apply_filters('yayrev_email_product_card_html', $html, $product, $review_url);
    }

    /**
     * Five star links, each saving that rating for the product in one click.
     *
     * @param \WC_Product $product Product to rate
     * @param \WC_Order   $order   Order the email is for
     * @param string      $color   Star color
     * @param int         $size    Star size in px
     * @return string Star links HTML (a table, so Outlook keeps the row), or '' when one star can't rate the product
     * @since 1.5.0
     */
    public function get_rating_star_links(\WC_Product $product, \WC_Order $order, string $color = '#f59e0b', int $size = 24): string {
        $links = yayrev_container()->get(RatingLinkService::class);
        if (!$links->supports($product)) {
            return '';
        }

        $cells = '';
        for ($rating = 1; $rating <= 5; $rating++) {
            /* translators: %d: star number, 1 to 5 */
            $label = sprintf(__('Rate %d out of 5', 'yay-customer-reviews-woocommerce'), $rating);
            $cells .= sprintf(
                '<td style="padding: 0 2px;"><a href="%s" title="%s" aria-label="%s" style="color: %s; font-size: %dpx; line-height: 1; text-decoration: none;">★</a></td>',
                esc_url($links->star_url($product, $order, $rating)),
                esc_attr($label),
                esc_attr($label),
                esc_attr($color),
                $size
            );
        }

        return '<table border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 0 8px;"><tr>' . $cells . '</tr></table>';
    }

    /**
     * Get star rating HTML
     *
     * @param int $count Number of stars
     * @return string Star icons HTML
     */
    public function get_star_icons(int $count = 5): string {
        $stars = '';
        for ($i = 0; $i < $count; $i++) {
            $stars .= '<span style="color: #f59e0b; font-size: 24px;">★</span>';
        }

        /**
         * Filter star icons HTML
         *
         * @param string $stars The star icons HTML
         * @param int $count Number of stars
         */
        return apply_filters('yayrev_email_star_icons', $stars, $count);
    }

    /**
     * Get current email type
     */
    public function get_email_type(): string {
        return $this->current_email_type;
    }

    /**
     * Get current queue ID
     */
    public function get_queue_id(): ?int {
        return $this->current_queue_id;
    }
}
