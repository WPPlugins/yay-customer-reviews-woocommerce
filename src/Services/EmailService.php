<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\EmailQueue;
use YayRev\Repositories\EmailQueueRepository;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * EmailService - Business logic for review request emails
 */
class EmailService {
    private SettingsInterface $settings;
    private EmailQueueRepository $repository;
    private ?EmailTrackingService $tracking_service = null;

    // Action Scheduler hook names
    public const HOOK_SEND_EMAIL = 'yayrev_send_email';
    public const HOOK_PROCESS_QUEUE = 'yayrev_process_email_queue';
    public const HOOK_CLEANUP = 'yayrev_cleanup_email_queue';

    public function __construct(
        SettingsInterface $settings,
        EmailQueueRepository $repository,
        ?EmailTrackingService $tracking_service = null
    ) {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->tracking_service = $tracking_service;
    }

    /**
     * Check if email system is enabled
     */
    public function is_enabled(): bool {
        return (bool) $this->settings->get('email.enabled', true);
    }

    /**
     * Get delay in days for review request
     *
     * @deprecated Use automation rules delay_value/delay_unit instead
     */
    public function get_delay_days(): int {
        $delay_value = 7;
        return $delay_value;
    }

    /**
     * Get max retry attempts
     */
    public function get_max_attempts(): int {
        return (int) $this->settings->get('email.max_attempts', 3);
    }

    /**
     * Schedule review request email for order
     *
     * @return int|WP_Error Queue ID or error
     */
    public function schedule_review_request(int $order_id) {
        if (!$this->is_enabled()) {
            return new WP_Error('disabled', __('Email system is disabled.', 'yay-customer-reviews-woocommerce'));
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if already scheduled
        if ($this->repository->exists_for_order($order_id, EmailQueue::TYPE_REVIEW_REQUEST)) {
            return new WP_Error('already_scheduled', __('Email already scheduled for this order.', 'yay-customer-reviews-woocommerce'));
        }

        // Get customer info
        $customer_email = $order->get_billing_email();
        if (!$customer_email || !is_email($customer_email)) {
            return new WP_Error('invalid_email', __('Invalid customer email.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if customer opted out
        if ($this->is_unsubscribed($customer_email)) {
            return new WP_Error('unsubscribed', __('Customer has unsubscribed from review emails.', 'yay-customer-reviews-woocommerce'));
        }

        // Get product IDs from order
        $product_ids = $this->get_order_product_ids($order);
        if (empty($product_ids)) {
            return new WP_Error('no_products', __('Order has no reviewable products.', 'yay-customer-reviews-woocommerce'));
        }

        // Filter out already reviewed products
        $product_ids = $this->filter_unreviewed_products($product_ids, $customer_email);
        if (empty($product_ids)) {
            return new WP_Error('all_reviewed', __('Customer has already reviewed all products.', 'yay-customer-reviews-woocommerce'));
        }

        // Get delay from first enabled automation rule, fallback to 7 days
        $rules = $this->settings->get_automation_rules();
        $delay_value = 7;
        $unit_string = 'days';
        $scheduled_at = date('Y-m-d H:i:s', strtotime("+{$delay_value} {$unit_string}"));

        // Create queue entry
        $email = new EmailQueue();
        $email->order_id = $order_id;
        $email->customer_email = $customer_email;
        $email->customer_name = $order->get_billing_first_name();
        $email->product_ids = $product_ids;
        $email->email_type = EmailQueue::TYPE_REVIEW_REQUEST;
        $email->status = EmailQueue::STATUS_SCHEDULED;
        $email->scheduled_at = $scheduled_at;

        $queue_id = $this->repository->create($email);

        if ($queue_id) {
            // Schedule with Action Scheduler
            $this->schedule_action($queue_id, $scheduled_at);

            do_action('yayrev_email_scheduled', $queue_id, $order_id);
        }

        return $queue_id;
    }

    /**
     * Schedule review request email for order using a specific automation rule
     *
     * @return int|WP_Error Queue ID or error
     */
    public function schedule_for_rule(int $order_id, array $rule) {
        if (!$this->is_enabled() || empty($rule['enabled'])) {
            return new WP_Error('disabled', __('Email system or rule is disabled.', 'yay-customer-reviews-woocommerce'));
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if already scheduled for this specific rule
        if ($this->repository->exists_for_order($order_id, EmailQueue::TYPE_REVIEW_REQUEST, $rule['id'])) {
            return new WP_Error('already_scheduled', __('Email already scheduled for this rule.', 'yay-customer-reviews-woocommerce'));
        }

        // Get customer info
        $customer_email = $order->get_billing_email();
        if (!$customer_email || !is_email($customer_email)) {
            return new WP_Error('invalid_email', __('Invalid customer email.', 'yay-customer-reviews-woocommerce'));
        }

        // Check if customer opted out
        if ($this->is_unsubscribed($customer_email)) {
            return new WP_Error('unsubscribed', __('Customer has unsubscribed from review emails.', 'yay-customer-reviews-woocommerce'));
        }

        // Get product IDs from order
        $product_ids = $this->get_order_product_ids($order);
        if (empty($product_ids)) {
            return new WP_Error('no_products', __('Order has no reviewable products.', 'yay-customer-reviews-woocommerce'));
        }

        // Filter out already reviewed products
        $product_ids = $this->filter_unreviewed_products($product_ids, $customer_email);
        if (empty($product_ids)) {
            return new WP_Error('all_reviewed', __('Customer has already reviewed all products.', 'yay-customer-reviews-woocommerce'));
        }

        // Use rule-specific delay with configurable unit (hours/minutes for dev testing)
        $delay_value = 7;
        $unit_string = 'days';
        $scheduled_at = date('Y-m-d H:i:s', strtotime("+{$delay_value} {$unit_string}"));

        // Create queue entry
        $email = new EmailQueue();
        $email->order_id = $order_id;
        $email->customer_email = $customer_email;
        $email->customer_name = $order->get_billing_first_name();
        $email->product_ids = $product_ids;
        $email->email_type = EmailQueue::TYPE_REVIEW_REQUEST;
        $email->rule_id = $rule['id'];
        $email->status = EmailQueue::STATUS_SCHEDULED;
        $email->scheduled_at = $scheduled_at;

        $queue_id = $this->repository->create($email);

        if ($queue_id) {
            // Schedule with Action Scheduler
            $this->schedule_action($queue_id, $scheduled_at);

            do_action('yayrev_email_scheduled', $queue_id, $order_id, $rule['id']);
        }

        return $queue_id;
    }

    /**
     * Send queued email
     *
     * @return bool|WP_Error True on success or error
     */
    public function send(int $queue_id) {
        $email = $this->repository->find($queue_id);
        if (!$email) {
            return new WP_Error('not_found', __('Email not found in queue.', 'yay-customer-reviews-woocommerce'));
        }

        if (!$email->can_send()) {
            return new WP_Error('cannot_send', __('Email cannot be sent.', 'yay-customer-reviews-woocommerce'));
        }

        // Check unsubscribe again before sending
        if ($this->is_unsubscribed($email->customer_email)) {
            $this->repository->mark_cancelled($queue_id);
            return new WP_Error('unsubscribed', __('Customer has unsubscribed.', 'yay-customer-reviews-woocommerce'));
        }

        // Filter products that haven't been reviewed yet
        $product_ids = $this->filter_unreviewed_products($email->product_ids, $email->customer_email);
        if (empty($product_ids)) {
            $this->repository->mark_cancelled($queue_id);
            return new WP_Error('all_reviewed', __('All products already reviewed.', 'yay-customer-reviews-woocommerce'));
        }

        try {
            // Build and send email
            $result = $this->dispatch_email($email, $product_ids);

            if ($result) {
                $this->repository->mark_sent($queue_id);

                do_action('yayrev_email_sent', $queue_id, $email);

                return true;
            }

            throw new \Exception(__('Failed to send email.', 'yay-customer-reviews-woocommerce'));

        } catch (\Exception $e) {
            $this->repository->mark_failed($queue_id, $e->getMessage());

            do_action('yayrev_email_failed', $queue_id, $e->getMessage());

            return new WP_Error('send_failed', $e->getMessage());
        }
    }

    /**
     * Dispatch the actual email
     */
    private function dispatch_email(EmailQueue $email, array $product_ids): bool {

        // Trigger initialization of WC_Emails
        if (class_exists('WC_Emails')) {
            \WC_Emails::instance();
        }

        $order = $email->get_order();
        if (!$order) {
            return false;
        }

        // Get products
        $products = [];
        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $products[] = $product;
            }
        }

        if (empty($products)) {
            return false;
        }

        // Prepare common email data
        $email_data = [
            'customer_name'   => $email->customer_name,
            'order'           => $order,
            'products'        => $products,
            'review_url'      => $this->get_review_url($products[0], $order),
            'unsubscribe_url' => $this->get_unsubscribe_url($email->customer_email),
            'rule_id'         => $email->rule_id ?? '',
        ];

        // Attempt YayMail rendering first (if available and template exists)
        $content = null;
        $used_yaymail = false;

        if (class_exists('YayRev\\Integrations\\YayMail\\YayMailBridge')) {
            $bridge = \YayRev\Integrations\YayMail\YayMailBridge::get_instance();

            $rule_id = $email->rule_id ?? '';
            if (!empty($rule_id) && $bridge->is_available()) {
                $yaymail_email_id = $bridge->get_email_id_for_rule($rule_id);

                if ($bridge->has_template($yaymail_email_id)) {
                    $content = $bridge->render($yaymail_email_id, $email_data);
                    $used_yaymail = !empty($content);
                }
            }
        }

        // Fallback to YayReviews built-in template
        if ($content === null) {
            $content = $this->render_legacy_template($email, $order, $products, $email_data);
        }

        if (empty($content)) {
            return false;
        }

        // Get subject (always from YayReviews template for now)
        $subject = $this->get_email_subject($email, $order, $products);

        // Apply YayReviews tracking (works for both YayMail and legacy content)
        if ($this->tracking_service && $email->id) {
            $content = $this->apply_tracking($content, $email->id);
        }

        // Debug: Log email info
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $has_pixel = strpos($content, 'yayrev_track=pixel') !== false;
            $has_click = strpos($content, 'yayrev_track=click') !== false;
            yayrev_log('Email dispatch', [
                'queue_id'           => $email->id,
                'used_yaymail'       => $used_yaymail,
                'has_tracking_pixel' => $has_pixel,
                'has_click_tracking' => $has_click,
                'tracking_enabled'   => $this->settings->get('email.tracking_enabled', true),
            ]);
        }

        // Send via WooCommerce mailer
        $mailer = WC()->mailer();
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('woocommerce_email_from_address') . '>',
        ];

        return $mailer->send(
            $email->customer_email,
            $subject,
            $content,
            $headers
        );
    }

    /**
     * Render using YayReviews built-in template (fallback when no YayMail template)
     */
    private function render_legacy_template(EmailQueue $email, \WC_Order $order, array $products, array $email_data): string {
        $email_template_content = $this->get_template_for_email($email);

        $template = new EmailTemplate($this->settings, $this->tracking_service);

        if ($this->tracking_service && $email->id) {
            $template->set_queue_id($email->id);
        }

        $placeholders = [
            'customer_name' => $email->customer_name,
            'store_name'    => get_bloginfo('name') ?: 'Your Store',
            'order_id'      => $order->get_id(),
            'product_name'  => implode(', ', array_map(fn($p) => $p->get_name(), $products)),
        ];

        return $template->render($email->email_type, [
            'customer_name'   => $email->customer_name,
            'order'           => $order,
            'products'        => $products,
            'review_url'      => $email_data['review_url'],
            'unsubscribe_url' => $email_data['unsubscribe_url'],
            'placeholders'    => $placeholders,
            'email_template'  => $email_template_content,
        ]);
    }

    /**
     * Get email subject from YayReviews template
     */
    private function get_email_subject(EmailQueue $email, \WC_Order $order, array $products): string {
        $email_template_content = $this->get_template_for_email($email);

        $template = new EmailTemplate($this->settings, $this->tracking_service);

        $placeholders = [
            'customer_name' => $email->customer_name,
            'store_name'    => get_bloginfo('name') ?: 'Your Store',
            'order_id'      => $order->get_id(),
            'product_name'  => implode(', ', array_map(fn($p) => $p->get_name(), $products)),
        ];

        return $template->get_subject($email->email_type, $placeholders, $email_template_content);
    }

    /**
     * Apply tracking to email content (works for both YayMail and legacy)
     */
    private function apply_tracking(string $content, int $queue_id): string {
        if (!$this->settings->get('email.tracking_enabled', true)) {
            return $content;
        }

        // Add tracking pixel
        $pixel_url = $this->tracking_service->get_pixel_url($queue_id);
        $tracking_pixel = sprintf(
            '<img src="%s" alt="" width="1" height="1" style="display:block;width:1px;height:1px;border:0;" />',
            esc_url($pixel_url)
        );

        if (stripos($content, '</body>') !== false) {
            $content = str_ireplace('</body>', $tracking_pixel . '</body>', $content);
        } else {
            $content .= $tracking_pixel;
        }

        // Wrap links for click tracking
        $content = $this->wrap_links_for_tracking($content, $queue_id);

        return $content;
    }

    /**
     * Wrap links for click tracking
     */
    private function wrap_links_for_tracking(string $content, int $queue_id): string {
        $pattern = '/<a\s+([^>]*?)href=["\']([^"\']+)["\']([^>]*?)>/i';

        return preg_replace_callback($pattern, function ($matches) use ($queue_id) {
            $before_href = $matches[1];
            $url = $matches[2];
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

            $link_type = $this->detect_link_type($url);

            $tracked_url = $this->tracking_service->get_tracked_link(
                $queue_id,
                $url,
                $link_type
            );

            return sprintf('<a %shref="%s"%s>', $before_href, esc_url($tracked_url), $after_href);
        }, $content);
    }

    /**
     * Detect link type for analytics
     */
    private function detect_link_type(string $url): string {
        if (strpos($url, '#reviews') !== false || strpos($url, 'yayrev_order') !== false) {
            return 'review';
        }
        if (strpos($url, 'yayrev_unsubscribe') !== false) {
            return 'unsubscribe';
        }
        if (strpos($url, '/product/') !== false || strpos($url, '?product=') !== false) {
            return 'product';
        }
        return 'general';
    }

    /**
     * Process pending emails in queue
     */
    public function process_queue(): array {
        $results = [
            'processed' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        $pending = $this->repository->find_pending(50);

        foreach ($pending as $email) {
            $results['processed']++;

            $result = $this->send($email->id);

            if ($result === true) {
                $results['sent']++;
            } elseif (is_wp_error($result)) {
                if (in_array($result->get_error_code(), ['unsubscribed', 'all_reviewed'], true)) {
                    $results['skipped']++;
                } else {
                    $results['failed']++;
                }
            }
        }

        return $results;
    }

    /**
     * Retry failed emails
     */
    public function retry_failed(): array {
        $results = [
            'retried' => 0,
            'sent' => 0,
            'failed' => 0,
        ];

        $failed = $this->repository->find_failed_for_retry($this->get_max_attempts());

        foreach ($failed as $email) {
            $results['retried']++;

            // Reset status to pending for retry
            $email->status = EmailQueue::STATUS_PENDING;
            $this->repository->update($email);

            $result = $this->send($email->id);

            if ($result === true) {
                $results['sent']++;
            } else {
                $results['failed']++;
            }
        }

        return $results;
    }

    /**
     * Cancel email
     */
    public function cancel(int $queue_id): bool {
        return $this->repository->mark_cancelled($queue_id);
    }

    /**
     * Cancel all pending for order
     */
    public function cancel_for_order(int $order_id): int {
        // Also unschedule Action Scheduler tasks
        $emails = $this->repository->find_by_order($order_id);
        foreach ($emails as $email) {
            if ($email->is_pending()) {
                $this->unschedule_action($email->id);
            }
        }

        return $this->repository->cancel_for_order($order_id);
    }

    /**
     * Handle when a product is reviewed - cancel or update pending emails
     * If all products in an email are now reviewed, cancel the email
     * Otherwise, update the product list to exclude reviewed product
     */
    public function handle_product_reviewed(int $product_id, string $customer_email): void {
        global $wpdb;
        $table = $this->repository->get_table();

        // Find pending review request emails for this customer
        $pending = $wpdb->get_results($wpdb->prepare(
            "SELECT id, product_ids FROM {$table}
            WHERE customer_email = %s
            AND status IN (%s, %s)
            AND email_type = %s",
            $customer_email,
            EmailQueue::STATUS_PENDING,
            EmailQueue::STATUS_SCHEDULED,
            EmailQueue::TYPE_REVIEW_REQUEST
        ));

        foreach ($pending as $row) {
            $product_ids = maybe_unserialize($row->product_ids);
            if (!is_array($product_ids) || !in_array($product_id, $product_ids, true)) {
                continue;
            }

            // Remove reviewed product from list
            $remaining = array_values(array_diff($product_ids, [$product_id]));

            if (empty($remaining)) {
                // No products left, cancel email
                $this->cancel((int) $row->id);
                $this->unschedule_action((int) $row->id);
            } else {
                // Update with remaining products
                $wpdb->update(
                    $table,
                    [
                        'product_ids' => maybe_serialize($remaining),
                        'updated_at' => current_time('mysql'),
                    ],
                    ['id' => $row->id]
                );
            }
        }
    }

    /**
     * Get product IDs from order
     */
    private function get_order_product_ids(\WC_Order $order): array {
        $product_ids = [];

        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            if ($product_id && !in_array($product_id, $product_ids, true)) {
                $product_ids[] = $product_id;
            }
        }

        return $product_ids;
    }

    /**
     * Check if customer should receive review email for this order
     * Returns false if all products already reviewed
     */
    public function should_send_review_email(int $order_id, string $email): bool {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        $product_ids = $this->get_order_product_ids($order);
        $unreviewed = $this->filter_unreviewed_products($product_ids, $email);

        return !empty($unreviewed);
    }

    /**
     * Check if customer has reviewed all products in an order
     */
    public function has_reviewed_all_order_products(int $order_id, string $email): bool {
        return !$this->should_send_review_email($order_id, $email);
    }

    /**
     * Filter out products that have already been reviewed
     */
    private function filter_unreviewed_products(array $product_ids, string $email): array {
        $unreviewed = [];

        foreach ($product_ids as $product_id) {
            if (!$this->has_reviewed_product($product_id, $email)) {
                $unreviewed[] = $product_id;
            }
        }

        return $unreviewed;
    }

    /**
     * Check if customer has reviewed a product
     */
    private function has_reviewed_product(int $product_id, string $email): bool {
        $reviews = get_comments([
            'post_id' => $product_id,
            'author_email' => $email,
            'type' => 'review',
            'count' => true,
        ]);

        return $reviews > 0;
    }

    /**
     * Check if email is unsubscribed
     */
    public function is_unsubscribed(string $email): bool {
        $unsubscribed = get_option('yayrev_unsubscribed_emails', []);
        return in_array(strtolower($email), array_map('strtolower', $unsubscribed), true);
    }

    /**
     * Unsubscribe email
     */
    public function unsubscribe(string $email): bool {
        $unsubscribed = get_option('yayrev_unsubscribed_emails', []);
        $email_lower = strtolower($email);

        if (!in_array($email_lower, array_map('strtolower', $unsubscribed), true)) {
            $unsubscribed[] = $email;
            update_option('yayrev_unsubscribed_emails', $unsubscribed);
        }

        // Cancel any pending emails
        global $wpdb;
        $table = $this->repository->get_table();
        $wpdb->update(
            $table,
            ['status' => EmailQueue::STATUS_CANCELLED, 'updated_at' => current_time('mysql')],
            ['customer_email' => $email, 'status' => EmailQueue::STATUS_PENDING]
        );

        do_action('yayrev_customer_unsubscribed', $email);

        return true;
    }

    /**
     * Resubscribe email
     */
    public function resubscribe(string $email): bool {
        $unsubscribed = get_option('yayrev_unsubscribed_emails', []);
        $email_lower = strtolower($email);

        $unsubscribed = array_filter($unsubscribed, function ($e) use ($email_lower) {
            return strtolower($e) !== $email_lower;
        });

        update_option('yayrev_unsubscribed_emails', array_values($unsubscribed));

        return true;
    }

    /**
     * Get review URL for product
     */
    public function get_review_url(\WC_Product $product, ?\WC_Order $order = null): string {
        $url = $product->get_permalink() . '#reviews';

        if ($order) {
            $url = add_query_arg([
                'yayrev_order' => $order->get_id(),
                'yayrev_token' => $this->generate_review_token($order->get_id()),
            ], $url);
        }

        return apply_filters('yayrev_review_url', $url, $product, $order);
    }

    /**
     * Get unsubscribe URL
     */
    public function get_unsubscribe_url(string $email): string {
        $token = $this->generate_unsubscribe_token($email);

        return add_query_arg([
            'yayrev_unsubscribe' => 1,
            'email' => urlencode($email),
            'token' => $token,
        ], home_url());
    }

    /**
     * Generate review token
     */
    private function generate_review_token(int $order_id): string {
        return wp_hash($order_id . 'yayrev_review');
    }

    /**
     * Generate unsubscribe token
     */
    private function generate_unsubscribe_token(string $email): string {
        return wp_hash($email . 'yayrev_unsubscribe');
    }

    /**
     * Verify unsubscribe token
     */
    public function verify_unsubscribe_token(string $email, string $token): bool {
        return $token === $this->generate_unsubscribe_token($email);
    }

    /**
     * Schedule Action Scheduler task
     */
    private function schedule_action(int $queue_id, string $scheduled_at): void {
        if (!function_exists('as_schedule_single_action')) {
            return;
        }

        $timestamp = strtotime($scheduled_at);

        as_schedule_single_action(
            $timestamp,
            self::HOOK_SEND_EMAIL,
            ['queue_id' => $queue_id],
            'yayrev'
        );
    }

    /**
     * Unschedule Action Scheduler task
     */
    private function unschedule_action(int $queue_id): void {
        if (!function_exists('as_unschedule_action')) {
            return;
        }

        as_unschedule_action(
            self::HOOK_SEND_EMAIL,
            ['queue_id' => $queue_id],
            'yayrev'
        );
    }

    /**
     * Get email configuration for admin
     */
    public function get_config(): array {
        return [
            'enabled' => $this->is_enabled(),
            'max_attempts' => $this->get_max_attempts(),
        ];
    }

    /**
     * Get email template content for a queued email
     *
     * Looks up the template from the automation rule associated with the email.
     *
     * @param EmailQueue $email The queued email
     * @return array|null Template content with subject, heading, body keys
     */
    private function get_template_for_email(EmailQueue $email): ?array {
        // If no rule_id, return null (will use defaults)
        if (empty($email->rule_id)) {
            return null;
        }

        // Get the automation rule
        $rule = $this->settings->get_automation_rule($email->rule_id);
        if (!$rule || empty($rule['template_id'])) {
            return null;
        }

        // Get the template from email.templates
        $templates = $this->settings->get('email.templates', []);
        $template = $templates[$rule['template_id']] ?? null;

        if (!$template) {
            return null;
        }

        return [
            'subject' => $template['subject'] ?? null,
            'heading' => $template['heading'] ?? null,
            'body' => $template['body'] ?? null,
        ];
    }
}
