<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\EmailQueue;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Services\EmailService;
use YayRev\Services\QnaEmailService;

defined('ABSPATH') || exit;

/**
 * EmailSchedulerHooks - WooCommerce order events and Action Scheduler integration
 */
class EmailSchedulerHooks {
    private SettingsInterface $settings;
    private EmailService $email_service;
    private QnaEmailService $qna_email_service;
    private EmailQueueRepository $queue_repo;

    public function __construct(SettingsInterface $settings, EmailService $email_service, QnaEmailService $qna_email_service, EmailQueueRepository $queue_repo
    ) {
        $this->settings          = $settings;
        $this->email_service     = $email_service;
        $this->qna_email_service = $qna_email_service;
        $this->queue_repo        = $queue_repo;
    }

    public function register(): void {
        add_action('woocommerce_order_status_completed', [$this, 'on_order_completed'], 10, 1);
        add_action('woocommerce_order_status_cancelled', [$this, 'on_order_cancelled'], 10, 1);
        add_action('woocommerce_order_status_refunded',  [$this, 'on_order_refunded'],  10, 1);

        add_action(EmailService::HOOK_SEND_EMAIL,    [$this, 'handle_send_email'],    10, 1);
        add_action(EmailService::HOOK_PROCESS_QUEUE, [$this, 'handle_process_queue'], 10, 0);
        add_action(EmailService::HOOK_CLEANUP,       [$this, 'handle_cleanup'],       10, 0);
        add_action('yayrev_email_sent',              [$this, 'on_email_sent'],        10, 2);
        add_action('yayrev_follow_up_rule_triggered', [$this, 'on_follow_up_triggered'], 10, 3);

        add_action('init', [$this, 'schedule_recurring_tasks']);
        add_action('init', [$this, 'handle_unsubscribe']);

        add_action('comment_post', [$this, 'on_review_submitted'], 20, 2);
    }

    public function on_review_submitted(int $comment_id, $approved): void {
        if ($approved === 'spam' || $approved === 'trash') {
            return;
        }

        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $product_id     = (int) $comment->comment_post_ID;
        $customer_email = $comment->comment_author_email;

        if (!$product_id || !$customer_email) {
            return;
        }

        $this->email_service->handle_product_reviewed($product_id, $customer_email, (int) $comment->user_id);
    }

    /**
     * @param mixed $_source The queued email or WhatsApp message that fired the rule; unused here.
     */
    public function on_follow_up_triggered(int $order_id, array $rule, $_source): void {
        if (($rule['channel'] ?? 'email') !== 'email') {
            return;
        }

        $result = $this->email_service->schedule_for_rule($order_id, $rule);

        if (is_wp_error($result) && defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'YayReviews: Failed to schedule email follow-up for order %d, rule %s: %s',
                $order_id,
                $rule['id'],
                $result->get_error_message()
            ));
        }
    }

    public function on_email_sent(int $queue_id, \YayRev\Models\EmailQueue $email): void {
        if (empty($email->rule_id) || empty($email->order_id)) {
            return;
        }

        $all_rules = $this->settings->get_automation_rules();

        foreach ($all_rules as $rule) {
            if (
                empty($rule['enabled']) ||
                ($rule['trigger'] ?? '') !== 'follow_up_rule' ||
                ($rule['follow_up_rule_id'] ?? '') !== $email->rule_id
            ) {
                continue;
            }

            if (($rule['channel'] ?? 'email') === 'whatsapp') {
                do_action('yayrev_follow_up_rule_triggered', $email->order_id, $rule, $email);
                continue;
            }

            $result = $this->email_service->schedule_for_rule($email->order_id, $rule);

            if (is_wp_error($result) && defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf(
                    'YayReviews: Failed to schedule follow-up email for order %d, rule %s: %s',
                    $email->order_id,
                    $rule['id'],
                    $result->get_error_message()
                ));
            }
        }
    }

    public function on_order_completed(int $order_id): void {
        if (!$this->settings->get('automation.enabled', true)) {
            return;
        }

        if (!$this->email_service->is_enabled()) {
            return;
        }

        // Check if auto-schedule is enabled
        if (!$this->settings->get('email.auto_schedule', true)) {
            return;
        }

        // Get all enabled automation rules for order_completed trigger
        $rules = $this->settings->get_automation_rules();

        foreach ($rules as $rule) {
            if (empty($rule['enabled']) || ($rule['trigger'] ?? '') !== 'order_completed') {
                continue;
            }

            if (($rule['channel'] ?? 'email') === 'whatsapp') {
                continue; // handled by WhatsAppOrderHooks
            }

            $result = $this->email_service->schedule_for_rule($order_id, $rule);

            if (is_wp_error($result) && defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf(
                    'YayReviews: Failed to schedule email for order %d, rule %s: %s',
                    $order_id,
                    $rule['id'],
                    $result->get_error_message()
                ));
            }
        }
    }

    public function on_order_cancelled(int $order_id): void {
        $this->email_service->cancel_for_order($order_id);
    }

    public function on_order_refunded(int $order_id): void {
        $this->email_service->cancel_for_order($order_id);
    }

    public function handle_send_email(int $queue_id): void {
        // Delegate Q&A email types to QnaEmailService
        $email = $this->queue_repo->find($queue_id);
        if ($email && in_array($email->email_type, [
            EmailQueue::TYPE_QNA_NEW_QUESTION,
            EmailQueue::TYPE_QNA_ANSWER_PUBLISHED,
            EmailQueue::TYPE_QNA_ANSWER_PRIVATE,
        ], true)) {
            $sent = $this->qna_email_service->dispatch($queue_id);
            if ($sent) {
                $this->queue_repo->mark_sent($queue_id);
            } else {
                $this->queue_repo->mark_failed($queue_id, 'QNA email dispatch failed');
            }
            return;
        }

        $result = $this->email_service->send($queue_id);

        if (is_wp_error($result) && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Email send failed for queue ' . $queue_id . ': ' . $result->get_error_message());
        }
    }

    public function handle_process_queue(): void {
        $results = $this->email_service->process_queue();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Queue processed - ' . json_encode($results));
        }

        $retry_results = $this->email_service->retry_failed();

        if (defined('WP_DEBUG') && WP_DEBUG && $retry_results['retried'] > 0) {
            error_log('YayReviews: Retried failed emails - ' . json_encode($retry_results));
        }
    }

    public function handle_cleanup(): void {
        global $wpdb;

        $days    = (int) $this->settings->get('email.cleanup_days', 90);
        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}yayrev_email_queue
                WHERE status IN ('sent', 'cancelled', 'failed')
                AND created_at < %s",
                date('Y-m-d H:i:s', strtotime("-{$days} days"))
            )
        );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}yayrev_email_tracking
                WHERE created_at < %s",
                date('Y-m-d H:i:s', strtotime("-{$days} days"))
            )
        );

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Cleanup completed - deleted ' . $deleted . ' old queue entries');
        }
    }

    public function schedule_recurring_tasks(): void {
        if (!function_exists('as_next_scheduled_action')) {
            return;
        }

        if (!as_next_scheduled_action(EmailService::HOOK_PROCESS_QUEUE, [], 'yayrev')) {
            as_schedule_recurring_action(
                time(),
                15 * MINUTE_IN_SECONDS,
                EmailService::HOOK_PROCESS_QUEUE,
                [],
                'yayrev'
            );
        }

        if (!as_next_scheduled_action(EmailService::HOOK_CLEANUP, [], 'yayrev')) {
            as_schedule_recurring_action(
                strtotime('tomorrow midnight'),
                DAY_IN_SECONDS,
                EmailService::HOOK_CLEANUP,
                [],
                'yayrev'
            );
        }
    }

    public function handle_unsubscribe(): void {
        if (!isset($_GET['yayrev_unsubscribe']) || $_GET['yayrev_unsubscribe'] !== '1') {
            return;
        }

        $email = isset($_GET['email']) ? sanitize_email(urldecode($_GET['email'])) : '';
        $token = isset($_GET['token']) ? sanitize_text_field($_GET['token']) : '';

        if (!$email || !$token) {
            return;
        }

        if (!$this->email_service->verify_unsubscribe_token($email, $token)) {
            wp_die(
                esc_html__('Invalid unsubscribe link.', 'yay-customer-reviews-woocommerce'),
                esc_html__('Error', 'yay-customer-reviews-woocommerce'),
                ['response' => 403]
            );
        }

        $this->email_service->unsubscribe($email);
        $this->render_unsubscribe_confirmation($email);
        exit;
    }

    private function render_unsubscribe_confirmation(string $email): void {
        $site_name = get_bloginfo('name');
        $home_url  = home_url();
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php esc_html_e('Unsubscribed', 'yay-customer-reviews-woocommerce'); ?> - <?php echo esc_html($site_name); ?></title>
            <style>
                body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f7f7f7; margin: 0; padding: 40px 20px; display: flex; justify-content: center; align-items: center; min-height: calc(100vh - 80px); }
                .container { background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); text-align: center; max-width: 500px; }
                .icon { font-size: 48px; margin-bottom: 20px; }
                h1 { margin: 0 0 15px; color: #333; font-size: 24px; }
                p { color: #666; line-height: 1.6; margin: 0 0 20px; }
                .email { background: #f5f5f5; padding: 8px 16px; border-radius: 6px; font-family: monospace; display: inline-block; margin: 10px 0; }
                .btn { display: inline-block; padding: 12px 24px; background: #3858e9; color: #fff; text-decoration: none; border-radius: 6px; margin-top: 20px; }
                .btn:hover { background: #2f4ac4; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="icon">✅</div>
                <h1><?php esc_html_e('Successfully Unsubscribed', 'yay-customer-reviews-woocommerce'); ?></h1>
                <p><?php esc_html_e('You have been unsubscribed from review request emails.', 'yay-customer-reviews-woocommerce'); ?></p>
                <div class="email"><?php echo esc_html($email); ?></div>
                <p><?php esc_html_e('You will no longer receive review request emails from us.', 'yay-customer-reviews-woocommerce'); ?></p>
                <a href="<?php echo esc_url($home_url); ?>" class="btn">
                    <?php esc_html_e('Return to Store', 'yay-customer-reviews-woocommerce'); ?>
                </a>
            </div>
        </body>
        </html>
        <?php
    }
}
