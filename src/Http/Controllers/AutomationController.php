<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Contracts\SettingsInterface;
use YayRev\Support\Capabilities;
use YayRev\Support\EmailText;
use YayRev\Support\ReviewLinkBuilder;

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

    public function register_routes(): void {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/rules', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_rules'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/rules/reorder', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'reorder_rules'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // Catch-all: also matches /rules/reorder. WP takes the first registered
        // match, so the literal route above must stay registered before this one.
        register_rest_route($this->namespace, '/' . $this->rest_base . '/rules/(?P<id>[a-zA-Z0-9_-]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_rule'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => ['id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field']],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'update_rule'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => ['id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field']],
            ],
            ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/settings', [
            ['methods' => 'GET', 'callback' => [$this, 'get_settings'],    'permission_callback' => [$this, 'view_permission']],
            ['methods' => 'PUT', 'callback' => [$this, 'update_settings'], 'permission_callback' => [$this, 'permissions_check']],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates', [
            ['methods' => 'GET', 'callback' => [$this, 'get_templates'], 'permission_callback' => [$this, 'permissions_check']],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/preview', [
            ['methods' => 'POST', 'callback' => [$this, 'preview_template'], 'permission_callback' => [$this, 'permissions_check']],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/test', [
            ['methods' => 'POST', 'callback' => [$this, 'send_test_email'], 'permission_callback' => [$this, 'permissions_check']],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/templates/(?P<id>[a-zA-Z0-9_-]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_template'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => ['id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field']],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'update_template'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => ['id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field']],
            ],
        ]);
    }

    public function permissions_check(): bool {
        return Capabilities::can(Capabilities::MANAGE_SETTINGS);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    public function get_settings(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response([
            'success' => true,
            'data'    => ['enabled' => (bool) $this->settings->get('automation.enabled', true)],
        ], 200);
    }

    public function update_settings(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();

        if (isset($params['enabled'])) {
            $this->settings->set('automation.enabled', (bool) $params['enabled']);
        }

        return new WP_REST_Response([
            'success' => true,
            'data'    => ['enabled' => (bool) $this->settings->get('automation.enabled', true)],
            'message' => __('Settings updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    public function get_rules(WP_REST_Request $request): WP_REST_Response {
        $rules = $this->settings->get_automation_rules();
        return new WP_REST_Response(['success' => true, 'data' => $rules], 200);
    }

    public function reorder_rules(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params();
        $ids    = isset($params['ids']) && is_array($params['ids'])
            ? array_map('sanitize_text_field', $params['ids'])
            : [];

        if (empty($ids)) {
            return new WP_REST_Response(['success' => false, 'message' => __('No rule IDs provided.', 'yay-customer-reviews-woocommerce')], 400);
        }

        $this->settings->reorder_automation_rules($ids);

        return new WP_REST_Response([
            'success' => true,
            'data'    => $this->settings->get_automation_rules(),
            'message' => __('Rules reordered successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    public function get_rule(WP_REST_Request $request): WP_REST_Response {
        $rule = $this->settings->get_automation_rule($request->get_param('id'));

        if (!$rule) {
            return new WP_REST_Response(['success' => false, 'message' => __('Rule not found.', 'yay-customer-reviews-woocommerce')], 404);
        }

        return new WP_REST_Response(['success' => true, 'data' => $rule], 200);
    }

    public function update_rule(WP_REST_Request $request): WP_REST_Response {
        $id       = $request->get_param('id');
        $params   = $request->get_json_params();
        $existing = $this->settings->get_automation_rule($id);

        if (!$existing) {
            return new WP_REST_Response(['success' => false, 'message' => __('Rule not found.', 'yay-customer-reviews-woocommerce')], 404);
        }

        $data = [];
        if (isset($params['name']))                 $data['name']                 = sanitize_text_field($params['name']);
        if (isset($params['trigger'])) {
            $incoming_trigger = in_array($params['trigger'], ['order_completed', 'follow_up_rule'], true) ? sanitize_key($params['trigger']) : 'order_completed';
            if (!isset($data['trigger'])) {
                $data['trigger'] = 'order_completed';
            }
        }
        if (isset($params['follow_up_rule_id'])) {
            $incoming_fup_id = sanitize_text_field($params['follow_up_rule_id']);
            }
        if (isset($params['skip_if_opened']))       $data['skip_if_opened']       = !empty($params['skip_if_opened']);
        if (isset($params['enabled']))              $data['enabled']              = (bool) $params['enabled'];
        // Custom delay value/unit, weekday scheduling, and WhatsApp are premium-only —
        // gated the same way as trigger/follow_up_rule_id above so a free-tier request
        // (bypassing the disabled form fields) can't persist a value the free UI has
        // no way to display or edit back. Read-side fallback in
        // SettingsRepository::coerce_automation_rule_to_free_tier() covers rules that
        // already carry such data from before a downgrade.
        if (isset($params['delay_value'])) {
            $incoming_delay_value = absint($params['delay_value']);
            if (!isset($data['delay_value'])) {
                $data['delay_value'] = 7;
            }
        }
        if (isset($params['delay_unit'])) {
            $incoming_delay_unit = in_array($params['delay_unit'], ['days', 'hours', 'minutes'], true) ? $params['delay_unit'] : 'days';
            if (!isset($data['delay_unit'])) {
                $data['delay_unit'] = 'days';
            }
        }
        if (isset($params['delay_type'])) {
            $incoming_delay_type = in_array($params['delay_type'], ['days', 'weekday'], true) ? $params['delay_type'] : 'days';
            if (!isset($data['delay_type'])) {
                $data['delay_type'] = 'days';
            }
        }
        if (isset($params['delay_weekday'])) {
            $incoming_delay_weekday = min(6, max(0, absint($params['delay_weekday'])));
            }
        if (isset($params['channel'])) {
            $incoming_channel = in_array($params['channel'], ['email', 'whatsapp'], true) ? $params['channel'] : 'email';
            if (!isset($data['channel'])) {
                $data['channel'] = 'email';
            }
        }
        if (isset($params['whatsapp_template_id'])) {
            $incoming_whatsapp_template_id = sanitize_text_field($params['whatsapp_template_id']);
            }

        // Resolved early so the exclusion fields below can be gated on the FINAL trigger (a
        // request may change trigger and send stale exclusion fields in the same payload).
        $final_enabled = $data['enabled'] ?? ($existing['enabled'] ?? false);
        $final_trigger = $data['trigger'] ?? ($existing['trigger'] ?? 'order_completed');
        $final_fup_id  = $data['follow_up_rule_id'] ?? ($existing['follow_up_rule_id'] ?? '');

        // Follow-up rules never persist their own exclusion config — it's always resolved live from the parent rule instead
        // Existing stored values are left untouched (simply omitted from $data) so
        // switching the trigger back to order_completed later restores them.
        // Exclusions are also premium-only (gated the same way as delay/channel above).
        if ($final_trigger !== 'follow_up_rule') {
            }

        // Block enabling a follow_up_rule rule whose source rule is missing or disabled
        if ($final_enabled && $final_trigger === 'follow_up_rule' && !empty($final_fup_id)) {
            $followed = $this->settings->get_automation_rule($final_fup_id);
            if (!$followed) {
                return new WP_REST_Response(['success' => false, 'message' => __('The linked rule no longer exists. Please update the trigger before enabling.', 'yay-customer-reviews-woocommerce')], 400);
            }
            if (empty($followed['enabled'])) {
                return new WP_REST_Response(['success' => false, 'message' => sprintf(__('This rule depends on "%s" which is currently disabled. Please enable it first or change the trigger.', 'yay-customer-reviews-woocommerce'), $followed['name'])], 400);
            }
        }

        if (!$this->settings->update_automation_rule($id, $data)) {
            return new WP_REST_Response(['success' => false, 'message' => __('Failed to update rule.', 'yay-customer-reviews-woocommerce')], 500);
        }

        // Cascade-disable / cascade-enable all dependent follow-up rules
        if (isset($data['enabled'])) {
            if ($data['enabled']) {
                $this->enable_dependent_rules($id);
            } else {
                $this->disable_dependent_rules($id);
            }
        }

        return new WP_REST_Response([
            'success' => true,
            'data'    => $this->settings->get_automation_rules(),
            'message' => __('Rule updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    private function coerce_channel_to_email(array $rule): array {
        $rule['channel'] = 'email';
        return $rule;
    }

    /**
     * Recursively disable enabled dependents and mark them so they can be restored later.
     * Rules already disabled independently (disabled_by_parent=false) are left untouched.
     */
    private function disable_dependent_rules(string $rule_id): void {
        $all_rules = $this->settings->get_automation_rules();
        foreach ($all_rules as $rule) {
            if (
                ($rule['trigger'] ?? '') !== 'follow_up_rule' ||
                ($rule['follow_up_rule_id'] ?? '') !== $rule_id
            ) {
                continue;
            }

            if (!empty($rule['enabled'])) {
                $this->settings->update_automation_rule($rule['id'], [
                    'enabled'           => false,
                    'disabled_by_parent' => true,
                ]);
                $this->disable_dependent_rules($rule['id']);
            }
        }
    }

    /**
     * Recursively re-enable only rules that were disabled by a parent cascade.
     * Rules independently disabled (disabled_by_parent=false/unset) are left untouched.
     */
    private function enable_dependent_rules(string $rule_id): void {
        $all_rules = $this->settings->get_automation_rules();
        foreach ($all_rules as $rule) {
            if (
                ($rule['trigger'] ?? '') !== 'follow_up_rule' ||
                ($rule['follow_up_rule_id'] ?? '') !== $rule_id
            ) {
                continue;
            }

            if (!empty($rule['disabled_by_parent'])) {
                $this->settings->update_automation_rule($rule['id'], [
                    'enabled'           => true,
                    'disabled_by_parent' => false,
                ]);
                $this->enable_dependent_rules($rule['id']);
            }
        }
    }

    /**
     * Sanitize the template's review link (URL template).
     *
     * Kept as text (not esc_url_raw) because it may hold {placeholders}, which
     * esc_url strips, and not sanitize_text_field(), which drops every %xx
     * escape (a "%20" in a query string would vanish). ReviewLinkBuilder
     * validates the URL after filling the placeholders in.
     */
    private function sanitize_review_link($value): string {
        return trim(wp_strip_all_tags((string) $value, true));
    }

    private function clone_default_template(string $template_id, string $rule_name): void {
        $templates               = $this->settings->get('email.templates', []);
        $templates[$template_id] = [
            'id'      => $template_id,
            'name'    => $rule_name . ' Template',
            'subject' => __('How was your order, {customer_name}?', 'yay-customer-reviews-woocommerce'),
            'heading' => __('We\'d love your feedback!', 'yay-customer-reviews-woocommerce'),
            'body'    => __('Thank you for your recent purchase. We\'d love to hear what you think about your order.', 'yay-customer-reviews-woocommerce'),
            'review_link' => '',
        ];
        $this->settings->set('email.templates', $templates);
    }

    private function delete_template(string $template_id): void {
        $templates = $this->settings->get('email.templates', []);
        unset($templates[$template_id]);
        $this->settings->set('email.templates', $templates);
    }

    public function get_templates(WP_REST_Request $request): WP_REST_Response {
        $templates_list = array_values($this->settings->get('email.templates', []));
        $rules          = $this->settings->get_automation_rules();
        $rewards        = $this->settings->get_reward_items();

        foreach ($templates_list as &$template) {
            $template['linked_rule']   = null;
            $template['linked_reward'] = null;
            $template['type']          = 'default';

            foreach ($rules as $rule) {
                if (($rule['template_id'] ?? '') === $template['id']) {
                    $template['linked_rule'] = ['id' => $rule['id'], 'name' => $rule['name']];
                    $template['type']        = 'automation';
                    break;
                }
            }

            if ($template['type'] === 'default') {
                foreach ($rewards as $reward) {
                    if (($reward['template_id'] ?? '') === $template['id']) {
                        $template['linked_reward'] = [
                            'id' => $reward['id'],
                            'name' => $reward['name'],
                            'type' => $reward['type'] ?? 'personal',
                        ];
                        $template['type']          = 'reward';
                        break;
                    }
                }
            }
        }

        return new WP_REST_Response(['success' => true, 'data' => $templates_list], 200);
    }

    public function get_template(WP_REST_Request $request): WP_REST_Response {
        $templates = $this->settings->get('email.templates', []);
        $id        = $request->get_param('id');

        if (!isset($templates[$id])) {
            return new WP_REST_Response(['success' => false, 'message' => __('Template not found.', 'yay-customer-reviews-woocommerce')], 404);
        }

        return new WP_REST_Response(['success' => true, 'data' => $templates[$id]], 200);
    }

    public function update_template(WP_REST_Request $request): WP_REST_Response {
        $id        = $request->get_param('id');
        $params    = $request->get_json_params();
        $templates = $this->settings->get('email.templates', []);

        if (!isset($templates[$id])) {
            return new WP_REST_Response(['success' => false, 'message' => __('Template not found.', 'yay-customer-reviews-woocommerce')], 404);
        }

        foreach (['name', 'subject', 'heading'] as $field) {
            if (isset($params[$field])) {
                $templates[$id][$field] = sanitize_text_field($params[$field]);
            }
        }
        if (isset($params['body'])) {
            $templates[$id]['body'] = wp_kses_post($params['body']);
        }
        if (isset($params['review_link'])) {
            $templates[$id]['review_link'] = $this->sanitize_review_link($params['review_link']);
        }

        $this->settings->set('email.templates', $templates);

        return new WP_REST_Response([
            'success' => true,
            'data'    => $templates[$id],
            'message' => __('Template updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    public function preview_template(WP_REST_Request $request): WP_REST_Response {
        $params       = $request->get_json_params();
        $type         = sanitize_key($params['type'] ?? 'automation');
        $reward_type  = sanitize_key($params['reward_type'] ?? 'personal');
        $subject      = sanitize_text_field($params['subject'] ?? '');
        $heading      = sanitize_text_field($params['heading'] ?? '');
        $body         = wp_kses_post($params['body'] ?? '');
        $placeholders = $this->get_preview_placeholders($type, $reward_type);
        $subject      = $this->replace_preview_placeholders($subject, $placeholders);
        $review_link  = $this->sanitize_review_link($params['review_link'] ?? '');

        if ($type === 'automation') {
            $html = $this->render_automation_preview($heading, $body, $placeholders, $review_link);
        } else {
            $html = $this->render_reward_preview(
                $this->replace_preview_placeholders($heading, $placeholders),
                $this->replace_preview_placeholders($body, $placeholders),
                $reward_type
            );
        }

        return new WP_REST_Response(['success' => true, 'data' => ['subject' => $subject, 'html' => $html]], 200);
    }

    public function send_test_email(WP_REST_Request $request): WP_REST_Response {
        $params    = $request->get_json_params();
        $recipient = sanitize_email($params['recipient_email'] ?? '');

        if (!is_email($recipient)) {
            return new WP_REST_Response(['success' => false, 'message' => __('Invalid email address.', 'yay-customer-reviews-woocommerce')], 400);
        }

        $type         = sanitize_key($params['type'] ?? 'automation');
        $reward_type  = sanitize_key($params['reward_type'] ?? 'personal');
        $subject      = sanitize_text_field($params['subject'] ?? '');
        $heading      = sanitize_text_field($params['heading'] ?? '');
        $body         = wp_kses_post($params['body'] ?? '');
        $placeholders = $this->get_preview_placeholders($type, $reward_type);
        $subject      = EmailText::plain('[TEST] ' . $this->replace_preview_placeholders($subject, $placeholders));
        $review_link  = $this->sanitize_review_link($params['review_link'] ?? '');

        if ($type === 'automation') {
            $html = $this->render_automation_preview($heading, $body, $placeholders, $review_link);
        } else {
            $html = $this->render_reward_preview(
                $this->replace_preview_placeholders($heading, $placeholders),
                $this->replace_preview_placeholders($body, $placeholders),
                $reward_type
            );
        }

        $sent = (function_exists('WC') && WC()->mailer())
            ? WC()->mailer()->send($recipient, $subject, $html)
            : wp_mail($recipient, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);

        if (!$sent) {
            return new WP_REST_Response(['success' => false, 'message' => __('Failed to send test email.', 'yay-customer-reviews-woocommerce')], 500);
        }

        return new WP_REST_Response(['success' => true, 'data' => ['sent' => true], 'message' => __('Test email sent successfully.', 'yay-customer-reviews-woocommerce')], 200);
    }

    private function render_automation_preview(string $heading, string $body, array $placeholders, string $review_link = ''): string {
        $email_template   = new \YayRev\Services\EmailTemplate($this->settings);
        $template_content = ['subject' => '', 'heading' => $heading, 'body' => $body];
        $products         = $this->get_sample_products_for_preview();

        return $email_template->render(\YayRev\Models\EmailQueue::TYPE_REVIEW_REQUEST, [
            'customer_name'   => $placeholders['customer_name'] ?? 'Customer',
            'order'           => null,
            'products'        => $products,
            'review_url'      => $this->preview_review_url($review_link, $products[0] ?? null),
            'unsubscribe_url' => home_url('/?yayrev_unsubscribe=1'),
            'placeholders'    => $placeholders,
            'email_template'  => $template_content,
        ]);
    }

    /**
     * Review link for the preview / test email. The editor sends its current
     * (possibly unsaved) review link template; fill its placeholders from the
     * sample product and the most recent order so the admin sees the link their
     * customers will get. Empty or unusable → the generic product link.
     */
    private function preview_review_url(string $review_link, ?\WC_Product $product): string {
        if ($review_link !== '') {
            $orders = wc_get_orders(['limit' => 1, 'orderby' => 'ID', 'order' => 'DESC']);
            $url    = ReviewLinkBuilder::build($review_link, $product, $orders[0] ?? null);
            if ($url !== '') {
                return $url;
            }
        }

        return $product ? $product->get_permalink() . '#reviews' : home_url('/#reviews');
    }

    private function get_sample_products_for_preview(): array {
        $products = wc_get_products(['limit' => 1, 'status' => 'publish', 'orderby' => 'rand']);
        return !empty($products) ? $products : [];
    }

    private function get_preview_placeholders(string $type, string $reward_type = 'personal'): array {
        $common = ['customer_name' => 'Sarah', 'store_name' => get_bloginfo('name') ?: 'Your Store'];

        if ($type === 'reward') {
            $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop');
            return array_merge($common, [
                'product_name' => 'Wireless Headphones',
                'coupon_code' => 'REWARD-XXXX',
                'discount' => '10%',
                'expires_days' => '30',
                'referral_link' => $reward_type === 'referral' ? add_query_arg('yr_ref', 'SAMPLE1', $shop_url) : '',
            ]);
        }

        return array_merge($common, ['order_id' => '1042', 'product_name' => 'Wireless Headphones']);
    }

    private function replace_preview_placeholders(string $text, array $placeholders): string {
        foreach ($placeholders as $key => $value) {
            $text = str_replace('{' . $key . '}', $value, $text);
        }
        return $text;
    }

    private function render_reward_preview(string $heading, string $body, string $reward_type = 'personal'): string {
        $store_name     = get_bloginfo('name') ?: 'Your Store';
        $shop_url       = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop');
        $sample_coupon  = 'REWARD-XXXX';
        $sample_expiry  = date_i18n(get_option('date_format'), strtotime('+30 days'));
        $is_referral    = $reward_type === 'referral';
        $sample_link    = add_query_arg('yr_ref', 'SAMPLE1', $shop_url);

        ob_start();
        ?>
<!DOCTYPE html>
<html>

<head>
	<meta charset="UTF-8">
	<title><?php esc_html_e('Your Review Reward', 'yay-customer-reviews-woocommerce'); ?></title>
</head>

<body
	style="margin:0;padding:0;background:#f7f7f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
	<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background:#f7f7f7;">
		<tr>
			<td align="center" style="padding:40px 20px;">
				<table border="0" cellpadding="0" cellspacing="0"
					style="max-width:600px;background:#fff;border-radius:8px;overflow:hidden;">
					<tr>
						<td align="center" style="padding:30px 40px 20px;">
							<h1 style="margin:0;font-size:24px;color:#333;"><?php echo esc_html($store_name); ?></h1>
						</td>
					</tr>
					<?php if (!empty($heading)) : ?><tr>
						<td align="center" style="padding:0 40px 10px;">
							<h2 style="margin:0;font-size:20px;color:#333;"><?php echo esc_html($heading); ?></h2>
						</td>
					</tr><?php endif; ?>
					<tr>
						<td style="padding:20px 40px;">
							<p style="margin:0 0 20px;color:#333;line-height:1.6;text-align:center;">
								<?php echo nl2br(wp_kses_post($body)); ?></p>
						</td>
					</tr>
					<tr>
						<td style="padding:0 40px 30px;">
							<div style="background:#f8f9fa;border-radius:8px;padding:25px;text-align:center;">
								<?php if ($is_referral) : ?>
								<p style="margin:0 0 10px;font-size:14px;color:#666;">
									<?php esc_html_e('Your shareable link:', 'yay-customer-reviews-woocommerce'); ?></p>
								<p style="margin:0;font-size:20px;font-weight:bold;color:#333;letter-spacing:2px;">
									<?php echo esc_html($sample_link); ?></p>
								<?php else : ?>
								<p style="margin:0 0 10px;font-size:14px;color:#666;">
									<?php esc_html_e('Your coupon code:', 'yay-customer-reviews-woocommerce'); ?></p>
								<p style="margin:0;font-size:28px;font-weight:bold;color:#333;letter-spacing:2px;">
									<?php echo esc_html($sample_coupon); ?></p>
								<?php endif; ?>
								<p style="margin:15px 0 0;font-size:18px;color:#047857;">10%
									<?php esc_html_e('off your next order', 'yay-customer-reviews-woocommerce'); ?></p>
							</div>
						</td>
					</tr>
					<tr>
						<td style="padding:0 40px 20px;text-align:center;">
							<p style="margin:0;color:#666;font-size:14px;">
								<?php printf(esc_html__('Valid until: %s', 'yay-customer-reviews-woocommerce'), $sample_expiry); ?>
							</p>
						</td>
					</tr>
					<tr>
						<td align="center" style="padding:0 40px 40px;"><a href="<?php echo esc_url($shop_url); ?>"
								style="display:inline-block;padding:14px 32px;font-size:16px;font-weight:600;color:#fff;text-decoration:none;background:#3858e9;border-radius:6px;"><?php esc_html_e('Shop Now', 'yay-customer-reviews-woocommerce'); ?></a>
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