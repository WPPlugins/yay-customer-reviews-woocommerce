<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\EmailQueue;
use YayRev\Models\ReviewMeta;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Support\EmailText;
use YayRev\Support\ProductExclusionFilter;
use YayRev\Support\ReviewLinkBuilder;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * EmailService - Business logic for review request emails
 */
class EmailService {
    private SettingsInterface $settings;
    private EmailQueueRepository $repository;
    private ProductExclusionFilter $exclusion_filter;
    private ?EmailTrackingService $tracking_service = null;
    private ?ReviewLimitService $limit_service = null;
    private ?array $pending_custom_template = null;

    // Action Scheduler hook names
    public const HOOK_SEND_EMAIL = 'yayrev_send_email';
    public const HOOK_PROCESS_QUEUE = 'yayrev_process_email_queue';
    public const HOOK_CLEANUP = 'yayrev_cleanup_email_queue';

    public function __construct(
        SettingsInterface $settings,
        EmailQueueRepository $repository,
        ProductExclusionFilter $exclusion_filter,
        ?EmailTrackingService $tracking_service = null,
        ?ReviewLimitService $limit_service = null
    ) {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->exclusion_filter = $exclusion_filter;
        $this->tracking_service = $tracking_service;
        $this->limit_service = $limit_service;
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

        // Filter out already reviewed products, then rule-excluded products/categories
        $filtered = $this->filter_reminder_eligible_products($product_ids, $customer_email, $rule, (int) $order->get_customer_id(), $order);
        if (empty($filtered['product_ids'])) {
            return new WP_Error(
                $filtered['reason'],
                $filtered['reason'] === 'all_excluded'
                    ? __('All remaining products are excluded from reminder emails.', 'yay-customer-reviews-woocommerce')
                    : __('Customer has already reviewed all products.', 'yay-customer-reviews-woocommerce')
            );
        }
        $product_ids = $filtered['product_ids'];

        // Use rule-specific delay with configurable unit (hours/minutes for dev testing)
        $delay_value  = 7;
        $unit_string  = 'days';
        $scheduled_at = null;
        if ($scheduled_at === null) {
            $scheduled_at = date('Y-m-d H:i:s', strtotime("+{$delay_value} {$unit_string}"));
        }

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

            // scheduled_at is a UTC wall-clock string; wp_date() converts the true
            // UTC timestamp to the site timezone so the note shows the admin's local
            // send time. (date_i18n() would render the UTC clock as-is — 7h off on
            // non-UTC sites — because it expects an already-offset local timestamp.)
            $this->log_order_note_by_code($order_id, 'scheduled', wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($scheduled_at)));

            do_action('yayrev_email_scheduled', $queue_id, $order_id, $rule['id']);
        }

        return $queue_id;
    }

    /**
     * Send queued email
     *
     * @param int  $queue_id      Queue entry to dispatch.
     * @param bool $allow_resend  When true, also allows re-sending an item
     *                            already in 'sent' or 'failed' status.
     * @param bool $add_sent_note Whether to log the "Automated review request
     *                            email sent" order note on success. Pass false
     *                            when the admin dispatched this queued entry
     *                            manually from the order screen — that path logs
     *                            its own "manually sent" note, so keeping this
     *                            one too would double-note the same send.
     * @return bool|WP_Error True on success or error
     */
    public function send(int $queue_id, bool $allow_resend = false, bool $add_sent_note = true) {
        $email = $this->repository->find($queue_id);
        if (!$email) {
            return new WP_Error('not_found', __('Email not found in queue.', 'yay-customer-reviews-woocommerce'));
        }

        // Other types (Q&A, store review requests) are rendered by their own
        // services; running them through the product pipeline would cancel them.
        // Give those services first refusal so Send now / Resend on the queue
        // page reach them (StoreReviewEmailHooks claims store review requests
        // this way — it lives in the Premium module, so a direct call is out);
        // anything unclaimed (or claimed with a malformed result) is refused,
        // so callers only ever see true or a WP_Error.
        if ($email->email_type !== EmailQueue::TYPE_REVIEW_REQUEST) {
            $result = apply_filters('yayrev_send_queued_email', null, $email, $allow_resend, $add_sent_note);
            if ($result === true || is_wp_error($result)) {
                return $result;
            }
            return new WP_Error('unsupported_type', __('This email type is sent by its own scheduler.', 'yay-customer-reviews-woocommerce'));
        }

        $is_resendable = in_array($email->status, [EmailQueue::STATUS_SENT, EmailQueue::STATUS_FAILED], true);
        if (!$email->can_send() && !($allow_resend && $is_resendable)) {
            return new WP_Error('cannot_send', __('Email cannot be sent.', 'yay-customer-reviews-woocommerce'));
        }

        // Check unsubscribe again before sending
        if ($this->is_unsubscribed($email->customer_email)) {
            $this->cancel_unless_previously_sent($queue_id, $email, 'cancelled_unsubscribed');
            return new WP_Error('unsubscribed', __('Customer has unsubscribed.', 'yay-customer-reviews-woocommerce'));
        }

        $rule = !empty($email->rule_id) ? $this->settings->get_automation_rule($email->rule_id) : null;

        // Cancel follow-up if customer already opened the source email
        if ($this->tracking_service && $rule) {
            if (
                !empty($rule['skip_if_opened']) &&
                ($rule['trigger'] ?? '') === 'follow_up_rule' &&
                !empty($rule['follow_up_rule_id'])
            ) {
                $source = $this->repository->find_sent_for_rule($email->order_id, $rule['follow_up_rule_id']);
                if ($source && $this->tracking_service->has_opened($source->id)) {
                    $this->cancel_unless_previously_sent($queue_id, $email, 'cancelled_source_opened');
                    return new WP_Error('source_opened', __('Customer already opened the source email.', 'yay-customer-reviews-woocommerce'));
                }
            }
        }

        // Filter products that haven't been reviewed yet, then re-check rule exclusions
        // (the rule may have been edited to exclude more products since scheduling)
        $order = $email->get_order();
        $filtered = $this->filter_reminder_eligible_products($email->product_ids, $email->customer_email, $rule ?? [], $order ? (int) $order->get_customer_id() : 0, $order ?: null);
        if (empty($filtered['product_ids'])) {
            $note_code = $filtered['reason'] === 'all_excluded' ? 'cancelled_all_excluded' : 'cancelled_all_reviewed';
            $this->cancel_unless_previously_sent($queue_id, $email, $note_code);
            return new WP_Error(
                $filtered['reason'],
                $filtered['reason'] === 'all_excluded'
                    ? __('All remaining products are excluded from reminder emails.', 'yay-customer-reviews-woocommerce')
                    : __('All products already reviewed.', 'yay-customer-reviews-woocommerce')
            );
        }
        $product_ids = $filtered['product_ids'];

        try {
            // Build and send email
            $result = $this->dispatch_email($email, $product_ids, $rule);

            if ($result) {
                $this->repository->mark_sent($queue_id);

                if ($add_sent_note) {
                    $this->log_order_note_by_code($email->order_id, 'sent', $email->customer_email);
                }

                do_action('yayrev_email_sent', $queue_id, $email);

                return true;
            }

            throw new \Exception(__('Failed to send email.', 'yay-customer-reviews-woocommerce'));

        } catch (\Exception $e) {
            $this->repository->mark_failed($queue_id, $e->getMessage());

            $this->log_order_note_by_code($email->order_id, 'failed', $e->getMessage());

            do_action('yayrev_email_failed', $queue_id, $e->getMessage());

            return new WP_Error('send_failed', $e->getMessage());
        }
    }

    /**
     * Cancels a queue row unless it was already 'sent' — protects a resent
     * item's history from being downgraded to 'cancelled' when a guard
     * (unsubscribed / all reviewed / source opened) trips during a resend
     * attempt on an item that already delivered successfully once. When the
     * row is actually cancelled, logs the matching order note so the reason
     * stays visible on the order timeline.
     */
    private function cancel_unless_previously_sent(int $queue_id, EmailQueue $email, string $note_code): void {
        if ($email->status === EmailQueue::STATUS_SENT) {
            return;
        }
        $this->repository->mark_cancelled($queue_id);
        $this->log_order_note_by_code($email->order_id, $note_code);
    }

    /**
     * Dispatch the actual email
     */
    private function dispatch_email(EmailQueue $email, array $product_ids, ?array $rule = null): bool {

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
            'review_lines'    => $this->get_review_lines($products, $order, $email->customer_email),
            'review_url'      => $this->get_review_url($products[0], $order, $rule),
            'unsubscribe_url' => $this->get_unsubscribe_url($email->customer_email),
            'rule_id'         => $email->rule_id ?? '',
            'rating_links'    => true,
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
            'From: ' . EmailText::site_name() . ' <' . get_option('woocommerce_email_from_address') . '>',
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

        $template = new EmailTemplate($this->settings);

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
            'review_lines'    => $email_data['review_lines'],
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
     * Apply tracking pixel and click tracking to email content. Runs once for
     * both render paths (YayMail and built-in template); EmailTemplate owns
     * the implementation and its filters.
     */
    private function apply_tracking(string $content, int $queue_id): string {
        $template = new EmailTemplate($this->settings, $this->tracking_service);

        return $template->apply_tracking($content, $queue_id);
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
     * Cancel email. Logs an order note by event code — callers that know the
     * reason pass a specific code (e.g. handle_product_reviewed() passes
     * 'cancelled_all_reviewed'); the Email Queue screen's "Cancel" action omits
     * it and falls back to the generic admin-cancelled note.
     */
    public function cancel(int $queue_id, ?string $note_code = null): bool {
        $email = $this->repository->find($queue_id);

        $result = $this->repository->mark_cancelled($queue_id);

        if ($result && $email) {
            $this->log_order_note_by_code($email->order_id, $note_code ?? 'cancelled_admin');
        }

        return $result;
    }

    /**
     * Cancel all pending for order
     */
    public function cancel_for_order(int $order_id): int {
        // Also unschedule Action Scheduler tasks
        $emails = $this->repository->find_by_order($order_id);
        $had_pending = false;
        foreach ($emails as $email) {
            if ($email->is_pending()) {
                $this->unschedule_action($email->id);
                $had_pending = true;
            }
        }

        $cancelled = $this->repository->cancel_for_order($order_id);

        if ($had_pending) {
            $this->log_order_note_by_code($order_id, 'cancelled_pending_order');
        }

        return $cancelled;
    }

    /**
     * Handle when a product is reviewed - cancel or update pending emails
     * If all products in an email are now reviewed, cancel the email
     * Otherwise, update the product list to exclude reviewed product
     */
    public function handle_product_reviewed(int $product_id, string $customer_email, int $user_id = 0): void {
        global $wpdb;
        $table = $this->repository->get_table();

        // Find pending review request emails for this customer
        $pending = $wpdb->get_results($wpdb->prepare(
            "SELECT id, order_id, product_ids FROM {$table}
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

            $order = wc_get_order((int) $row->order_id);
            if (!$this->has_reviewed_product($product_id, $customer_email, $user_id, $order ?: null)) {
                continue;
            }

            // Remove reviewed product from list
            $remaining = array_values(array_diff($product_ids, [$product_id]));

            if (empty($remaining)) {
                // No products left, cancel email
                $this->cancel((int) $row->id, 'cancelled_all_reviewed');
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
        $unreviewed = $this->filter_unreviewed_products($product_ids, $email, (int) $order->get_customer_id(), $order);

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
    private function filter_unreviewed_products(array $product_ids, string $email, int $user_id = 0, ?\WC_Order $order = null): array {
        $unreviewed = [];

        foreach ($product_ids as $product_id) {
            if (!$this->has_reviewed_product((int) $product_id, $email, $user_id, $order)) {
                $unreviewed[] = $product_id;
            }
        }

        return $unreviewed;
    }

    /**
     * Runs both reminder-eligibility filters in sequence (review status, then rule exclusions —
     * the latter delegated to ProductExclusionFilter, shared with the WhatsApp channel) and
     * reports which one (if any) emptied the list, so callers can log/return the right reason.
     *
     * @return array{product_ids: int[], reason: ?string} reason is 'all_reviewed'|'all_excluded'|null
     */
    private function filter_reminder_eligible_products(array $product_ids, string $email, array $rule, int $user_id = 0, ?\WC_Order $order = null): array {
        $product_ids = $this->filter_unreviewed_products($product_ids, $email, $user_id, $order);
        if (empty($product_ids)) {
            return ['product_ids' => [], 'reason' => 'all_reviewed'];
        }

        $product_ids = $this->exclusion_filter->filter_excluded_products($product_ids, $rule);
        if (empty($product_ids)) {
            return ['product_ids' => [], 'reason' => 'all_excluded'];
        }

        return ['product_ids' => $product_ids, 'reason' => null];
    }

    /**
     * Whether a reminder for this order should leave the product out: its purchase in
     * the order is reviewed, or the customer reviewed it from another purchase and the
     * repeat-purchase setting doesn't ask again.
     */
    private function has_reviewed_product(int $product_id, string $email, int $user_id = 0, ?\WC_Order $order = null): bool {
        if (!$this->limit_service) {
            return (int) get_comments([
                'post_id' => $product_id,
                'author_email' => $email,
                'type' => 'review',
                'count' => true,
            ]) > 0;
        }

        $reviews = $this->limit_service->get_reviewer_reviews($product_id, $user_id, $email);
        if (empty($reviews)) {
            return false;
        }

        $repeat = $this->limit_service->repeat_purchase_mode();
        if ($order && $repeat === ReviewLimitService::REPEAT_NEVER && $this->limit_service->variation_lines() === 'item') {
            $order_id = (int) $order->get_id();
            $options  = $this->limit_service->units_in_order($this->limit_service->get_purchase_units($product_id, $user_id, $email, ReviewLimitService::UNIT_VARIATION), $order_id);
            if ($options) {
                return !$this->limit_service->units_in_order($this->limit_service->unreviewed_units($product_id, $user_id, $email, ReviewLimitService::UNIT_VARIATION), $order_id);
            }
        }

        if ($order) {
            $order_id = (int) $order->get_id();
            $in_order = $this->limit_service->units_in_order($this->limit_service->get_purchase_units($product_id, $user_id, $email), $order_id);
            if ($in_order) {
                if (!$this->limit_service->units_in_order($this->limit_service->unreviewed_units($product_id, $user_id, $email, null, 0, $this->limit_service->untied_reviews_cover_purchases()), $order_id)) {
                    return true;
                }
                $reviews = array_values(array_filter($reviews, static function ($review) use ($order_id) {
                    return (int) ReviewMeta::for_review((int) $review->comment_ID)->get(ReviewMeta::PURCHASE_ORDER_ID, 0) !== $order_id;
                }));
                if (empty($reviews)) {
                    return false;
                }
            }
        }

        if ($repeat === ReviewLimitService::REPEAT_NEVER) {
            return true;
        }

        if ($repeat === ReviewLimitService::REPEAT_AFTER) {
            return strtotime($reviews[0]->comment_date_gmt . ' UTC') > strtotime('-' . $this->limit_service->repeat_purchase_months() . ' months');
        }

        return false;
    }

    /**
     * Public wrapper — check if a customer has reviewed a specific product
     */
    public function is_product_reviewed(int $product_id, string $email): bool {
        return $this->has_reviewed_product($product_id, $email);
    }

    /**
     * Return unreviewed product IDs for an order + customer email
     */
    public function get_unreviewed_product_ids(int $order_id, string $email): array {
        $order = wc_get_order($order_id);
        if (!$order) {
            return [];
        }
        return $this->filter_unreviewed_products($this->get_order_product_ids($order), $email, (int) $order->get_customer_id(), $order);
    }

    /**
     * Batch equivalent of filter_unreviewed_products() / has_reviewed_product()
     * for list-rendering contexts (e.g. the admin queue table) — answers
     * "are all of this row's product_ids already reviewed by this customer?"
     *
     * @param EmailQueue[] $emails Keyed by queue id in the returned map
     * @return array<int,bool> queue id => true if every product_id on that
     *                         row already has a matching review comment
     */
    public function batch_is_fully_reviewed(array $emails): array {
        global $wpdb;

        // Asking again depends on each row's order, which one comment query can't answer.
        if ($this->limit_service && ($this->limit_service->repeat_purchase_mode() !== ReviewLimitService::REPEAT_NEVER || $this->limit_service->effective_unit() !== ReviewLimitService::UNIT_ORDER)) {
            $result = [];
            foreach ($emails as $email) {
                $order = $email->get_order();
                $result[$email->id] = !empty($email->product_ids) && empty($this->filter_unreviewed_products(
                    $email->product_ids,
                    $email->customer_email,
                    $order ? (int) $order->get_customer_id() : 0,
                    $order ?: null
                ));
            }
            return $result;
        }

        $product_ids = [];
        $customer_emails = [];
        foreach ($emails as $email) {
            foreach ($email->product_ids as $product_id) {
                $product_ids[] = (int) $product_id;
            }
            $customer_emails[] = strtolower($email->customer_email);
        }
        $product_ids = array_values(array_unique($product_ids));
        $customer_emails = array_values(array_unique($customer_emails));

        $result = [];

        if (empty($product_ids) || empty($customer_emails)) {
            foreach ($emails as $email) {
                $result[$email->id] = false;
            }
            return $result;
        }

        $product_placeholders = implode(',', array_fill(0, count($product_ids), '%d'));
        $email_placeholders   = implode(',', array_fill(0, count($customer_emails), '%s'));

        // Fetches the superset of review comments matching any of the
        // product_ids and any of the emails on this page; exact per-row
        // matching happens below via the product_id:email lookup.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT comment_post_ID, LOWER(comment_author_email) AS reviewer_email
             FROM {$wpdb->comments}
             WHERE comment_type = 'review'
             AND comment_post_ID IN ({$product_placeholders})
             AND LOWER(comment_author_email) IN ({$email_placeholders})",
            array_merge($product_ids, $customer_emails)
        ));

        $reviewed_pairs = [];
        foreach ($rows as $row) {
            $reviewed_pairs[(int) $row->comment_post_ID . ':' . $row->reviewer_email] = true;
        }

        foreach ($emails as $email) {
            if (empty($email->product_ids)) {
                $result[$email->id] = false;
                continue;
            }

            $customer_email = strtolower($email->customer_email);
            $fully_reviewed = true;
            foreach ($email->product_ids as $product_id) {
                if (empty($reviewed_pairs[(int) $product_id . ':' . $customer_email])) {
                    $fully_reviewed = false;
                    break;
                }
            }
            $result[$email->id] = $fully_reviewed;
        }

        return $result;
    }

    /**
     * Batch equivalent of ProductExclusionFilter::filter_excluded_products() for
     * list-rendering contexts (e.g. the admin queue table) —
     * answers "would resending this row exclude every one of its product_ids,
     * per the row's rule CURRENT config?"
     *
     * @param EmailQueue[] $emails Keyed by queue id in the returned map
     * @return array<int,bool> queue id => true if every product_id on that
     *                         row would be stripped by the rule's exclusion config
     */
    public function batch_is_fully_excluded(array $emails): array {
        $result = [];

        foreach ($emails as $email) {
            if (empty($email->product_ids)) {
                $result[$email->id] = false;
                continue;
            }

            $rule = !empty($email->rule_id) ? $this->settings->get_automation_rule($email->rule_id) : null;
            $remaining = $this->exclusion_filter->filter_excluded_products($email->product_ids, $rule ?? []);
            $result[$email->id] = empty($remaining);
        }

        return $result;
    }

    /**
     * Most recent review-request send for an order, combining both send paths:
     * the automated queue (this->repository, keyed by email_type/status) and
     * the manual reminder button's order meta (_yayrev_manual_reminder_sent_at,
     * written by OrderManualReminderController — never queued, so the
     * repository alone can't see it). Returns a MySQL datetime string, or null
     * if neither path has ever sent for this order.
     */
    public function get_review_request_last_sent_at(int $order_id): ?string {
        $order = wc_get_order($order_id);
        $manual_sent_at = $order instanceof \WC_Order ? $order->get_meta('_yayrev_manual_reminder_sent_at') : '';

        $latest_automated = $this->repository->find_latest_sent_for_order($order_id);
        $automated_sent_at = $latest_automated->sent_at ?? '';

        $candidates = array_filter([(string) $manual_sent_at, (string) $automated_sent_at]);
        if (empty($candidates)) {
            return null;
        }

        usort($candidates, fn($a, $b) => strtotime($b) <=> strtotime($a));

        return $candidates[0];
    }

    /**
     * Send a reminder email immediately without queuing.
     * Builds a transient EmailQueue (not persisted) and dispatches via WC mailer.
     *
     * @return bool|\WP_Error
     */
    public function send_reminder_now(int $order_id, string $template_id = '', array $custom_template = []) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return new \WP_Error('invalid_order', __('Order not found.', 'yay-customer-reviews-woocommerce'));
        }

        $customer_email = $order->get_billing_email();
        if (!$customer_email || !is_email($customer_email)) {
            return new \WP_Error('invalid_email', __('Invalid customer email.', 'yay-customer-reviews-woocommerce'));
        }

        if ($this->is_unsubscribed($customer_email)) {
            return new \WP_Error('unsubscribed', __('Customer has unsubscribed.', 'yay-customer-reviews-woocommerce'));
        }

        if (empty($product_ids)) {
            $product_ids = $this->get_unreviewed_product_ids($order_id, $customer_email);
        }

        if (empty($product_ids)) {
            return new \WP_Error('no_products', __('No unreviewed products found.', 'yay-customer-reviews-woocommerce'));
        }

        $queue = new EmailQueue();
        $queue->order_id       = $order_id;
        $queue->customer_email = $customer_email;
        $queue->customer_name  = $order->get_billing_first_name();
        $queue->product_ids    = $product_ids;
        $queue->email_type     = EmailQueue::TYPE_REVIEW_REQUEST;

        // Map template_id → rule_id so get_template_for_email() can resolve it
        if (!empty($template_id)) {
            foreach ($this->settings->get_automation_rules() as $rule) {
                if (($rule['template_id'] ?? '') === $template_id) {
                    $queue->rule_id = $rule['id'];
                    break;
                }
            }
        }

        // Custom template: inject directly into the dispatch pipeline. Reset in
        // finally so a throw can't leak the override into a later send on this
        // shared EmailService instance (e.g. a following digest job in the same
        // Action Scheduler worker process).
        if (!empty($custom_template)) {
            $this->pending_custom_template = array_intersect_key(
                $custom_template,
                ['subject' => true, 'heading' => true, 'body' => true]
            );
        }

        try {
            $result = $this->dispatch_email($queue, $product_ids);
        } finally {
            $this->pending_custom_template = null;
        }

        return $result;
    }

    /**
     * Stamp an order as having had a review-request sent (manual per-order
     * button or digest send) — shared so both callers write the same meta the
     * same HPOS-safe way instead of duplicating the logic. Stays outside the
     * premium block: the free-tier manual-reminder button (which ships in the
     * free build) depends on this method.
     */
    public function mark_review_request_sent(int $order_id): void {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        $order->update_meta_data('_yayrev_manual_reminder_sent_at', current_time('mysql'));
        $this->log_order_note_by_code($order_id, 'manual_sent', $order->get_billing_email());
        $order->save_meta_data();
    }
    
    /**
     * Add a private admin order note for automation queue status changes.
     * Silently no-ops if the order can't be loaded (e.g. deleted order).
     */
    private function log_order_note(int $order_id, string $note): void {
        $order = wc_get_order($order_id);
        if ($order instanceof \WC_Order) {
            $comment_id = $order->add_order_note($note);
            // Tag as a YayReviews-authored note so the order-notes panel can
            // style it distinctly (see OrderEditHooks::highlight_yayrev_note()).
            if ($comment_id) {
                add_comment_meta($comment_id, '_yayrev_order_note', '1');
            }
        }
    }

    /**
     * Central catalog of review-request order-note wording, keyed by a stable
     * event code so every lifecycle note reads from one place instead of inline
     * strings scattered across the schedule/send/cancel paths. Callers pass the
     * code (plus any sprintf args) to log_order_note_by_code(). Unknown code
     * returns '' so nothing is logged.
     */
    private function order_note_message(string $code, ...$args): string {
        switch ($code) {
            case 'scheduled':
                return sprintf(__('Automated review request email scheduled to send on %s.', 'yay-customer-reviews-woocommerce'), ...$args);
            case 'sent':
                return sprintf(__('Automated review request email sent to %s.', 'yay-customer-reviews-woocommerce'), ...$args);
            case 'failed':
                return sprintf(__('Automated review request email failed to send: %s', 'yay-customer-reviews-woocommerce'), ...$args);
            case 'cancelled_unsubscribed':
                return __('Automated review request cancelled: customer unsubscribed.', 'yay-customer-reviews-woocommerce');
            case 'cancelled_source_opened':
                return __('Automated review request cancelled: customer already opened the source email.', 'yay-customer-reviews-woocommerce');
            case 'cancelled_all_reviewed':
                return __('Automated review request cancelled: all products already reviewed.', 'yay-customer-reviews-woocommerce');
            case 'cancelled_all_excluded':
                return __('Automated review request cancelled: all remaining products are excluded from reminder emails.', 'yay-customer-reviews-woocommerce');
            case 'cancelled_admin':
                return __('Automated review request cancelled by admin.', 'yay-customer-reviews-woocommerce');
            case 'cancelled_pending_order':
                return __('Pending automated review request emails cancelled for this order.', 'yay-customer-reviews-woocommerce');
            case 'manual_sent':
                return sprintf(__('Review reminder manually sent to %s.', 'yay-customer-reviews-woocommerce'), ...$args);
            case 'manual_resent':
                return sprintf(__('Review reminder manually resent to %s.', 'yay-customer-reviews-woocommerce'), ...$args);
            default:
                return '';
        }
    }

    /**
     * Log an order note by event code (see order_note_message()). Public so the
     * manual-reminder controller and other callers can record their own note
     * while the persistence methods (e.g. mark_review_request_sent()) stay
     * limited to writing meta.
     */
    public function log_order_note_by_code(int $order_id, string $code, ...$args): void {
        $message = $this->order_note_message($code, ...$args);
        if ($message !== '') {
            $this->log_order_note($order_id, $message);
        }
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
    public function get_review_url(\WC_Product $product, ?\WC_Order $order = null, ?array $rule = null): string {
        // Per-rule override stored on the rule's email template; falls back to the
        // product's reviews tab when unset or unusable
        $template = $rule ? $this->settings->get_email_template((string) ($rule['template_id'] ?? '')) : null;
        $url      = ReviewLinkBuilder::build((string) ($template['review_link'] ?? ''), $product, $order);
        if ($url === '' && $order) {
            $url = yayrev_container()->get(RatingLinkService::class)->write_url($product, $order);
        } else {
            if ($url === '') {
                $url = $product->get_permalink() . '#reviews';
            }
            if ($order) {
                $url = add_query_arg('yayrev_order', $order->get_id(), $url);
            }
        }

        return apply_filters('yayrev_review_url', $url, $product, $order, $rule);
    }

    /**
     * One line per product, or, with variation lines on, one per option of the order still to review.
     * Each line links to the product's review form, signed for the order (with that option picked).
     *
     * @param \WC_Product[] $products
     * @return array<int, array{product: \WC_Product, shown: \WC_Product, item_id: int, url: string}>
     */
    private function get_review_lines(array $products, \WC_Order $order, string $email): array {
        $user_id  = (int) $order->get_customer_id();
        $order_id = (int) $order->get_id();
        $by_item  = $this->limit_service ? $this->limit_service->variation_lines() === 'item' : $this->settings->get('email.variation_lines', 'product') === 'item';
        $unit     = $this->limit_service && $this->limit_service->repeat_purchase_mode() === ReviewLimitService::REPEAT_NEVER ? ReviewLimitService::UNIT_VARIATION : null;
        $in_order = array_keys($order->get_items('line_item'));
        $links    = yayrev_container()->get(RatingLinkService::class);
        $lines    = [];

        foreach ($products as $product) {
            $item_ids = [];
            if ($by_item && $this->limit_service && $product->is_type('variable')) {
                foreach ($this->limit_service->units_in_order($this->limit_service->unreviewed_units($product->get_id(), $user_id, $email, $unit, 0, $this->limit_service->untied_reviews_cover_purchases()), $order_id) as $purchase) {
                    $lines_of = array_values(array_intersect($purchase['item_ids'], $in_order));
                    $item_ids = array_merge($item_ids, $unit === ReviewLimitService::UNIT_VARIATION ? array_slice($lines_of, 0, 1) : $lines_of);
                }
            }

            if (!$item_ids) {
                $lines[] = ['product' => $product, 'shown' => $product, 'item_id' => 0, 'url' => $links->write_url($product, $order)];
                continue;
            }

            foreach ($item_ids as $item_id) {
                $item  = $order->get_item($item_id);
                $shown = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
                $lines[] = [
                    'product' => $product,
                    'shown'   => $shown instanceof \WC_Product ? $shown : $product,
                    'item_id' => (int) $item_id,
                    'url'     => $links->write_url($product, $order, (int) $item_id),
                ];
            }
        }

        return $lines;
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
        if ($this->pending_custom_template !== null) {
            return $this->pending_custom_template;
        }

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
