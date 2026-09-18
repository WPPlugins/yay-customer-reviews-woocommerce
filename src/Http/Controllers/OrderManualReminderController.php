<?php
namespace YayRev\Http\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Models\EmailQueue;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Services\EmailService;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * OrderManualReminderController - REST endpoint for manually sending review reminder emails.
 *
 * POST /yayrev/v1/orders/{order_id}/send-manual-reminder
 *
 * Normal flow   : checks queue state first; returns queue_state if blocked
 * force_send    : skip queue-state check, send a fresh email anyway (Case already sent confirm)
 * dispatch_existing_queue_id : immediately send an existing scheduled queue entry (Case in queue confirm)
 */
class OrderManualReminderController {
    private const NAMESPACE = 'yayrev/v1';

    private EmailService $email_service;
    private EmailQueueRepository $repository;

    /**
     * @param EmailService         $email_service Builds/sends reminders and logs order notes.
     * @param EmailQueueRepository $repository    Reads existing queue rows to decide queue state.
     */
    public function __construct(EmailService $email_service, EmailQueueRepository $repository) {
        $this->email_service = $email_service;
        $this->repository    = $repository;
    }

    /**
     * Register the POST /orders/{order_id}/send-manual-reminder route and its
     * accepted params (custom template override, force_send, and the premium
     * dispatch_existing_queue_id send-now flag).
     */
    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/orders/(?P<order_id>\d+)/send-manual-reminder', [
            'methods'             => 'POST',
            'callback'            => [$this, 'send_reminder'],
            'permission_callback' => [$this, 'check_permission'],
            'args'                => [
                'order_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'template_id' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'subject' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'heading' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'body' => [
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'wp_kses_post',
                ],
                'force_send' => [
                    'required' => false,
                    'type'     => 'boolean',
                    'default'  => false,
                ],
                'dispatch_existing_queue_id' => [
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);
    }

    /**
     * Gate the endpoint to reminder staff (yayrev_manage_reminders).
     */
    public function check_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_REMINDERS);
    }

    /**
     * Handle a manual "send review reminder" request from the order screen.
     *
     * Routes through three mutually exclusive paths:
     *  1. dispatch_existing_queue_id (premium) — send an already-scheduled
     *     queue entry immediately, suppressing its automated note.
     *  2. queue-state check (default) — bail with a queue_state payload when a
     *     scheduled/sent/blocked reminder already exists, so the UI can prompt.
     *  3. fresh send — build and send a new reminder (optionally with a custom
     *     subject/heading/body template).
     *
     * On success returns refreshed order-notes HTML so the JS can swap the
     * notes panel in place without a reload.
     *
     * @return WP_REST_Response On success, or a non-success payload for a
     *                          blocked queue state; WP_Error on hard failure.
     */
    public function send_reminder(WP_REST_Request $request) {
        $order_id               = (int) $request->get_param('order_id');
        $template_id            = (string) $request->get_param('template_id');
        $subject                = (string) $request->get_param('subject');
        $heading                = (string) $request->get_param('heading');
        $body                   = (string) $request->get_param('body');
        $force_send             = (bool) $request->get_param('force_send');
        $dispatch_queue_id      = (int) $request->get_param('dispatch_existing_queue_id');

        $order = wc_get_order($order_id);
        if (!$order) {
            return new WP_Error('invalid_order', __('Order not found.', 'yay-customer-reviews-woocommerce'), ['status' => 404]);
        }

        // Queue-state check (skipped when force_send = true)
        if (!$force_send) {
            $queues    = $this->repository->find_by_order($order_id, EmailQueue::TYPE_REVIEW_REQUEST);
            $sent      = null;
            $scheduled = null;
            $blocked   = null;
            foreach ($queues as $q) {
                if (!$sent      && $q->is_sent())   $sent      = $q;
                if (!$scheduled && $q->can_send())  $scheduled = $q;
                if (!$blocked   && ($q->is_cancelled() || $q->is_failed())) $blocked = $q;
                if ($sent && $scheduled && $blocked) break;
            }

            if ($scheduled) {
                return new WP_REST_Response([
                    'success'      => false,
                    'queue_state'  => 'in_queue',
                    'queue_id'     => $scheduled->id,
                    'scheduled_at' => $scheduled->scheduled_at,
                    'status'       => $scheduled->status,
                ]);
            }

            if ($sent) {
                return new WP_REST_Response([
                    'success'     => false,
                    'queue_state' => 'already_sent',
                    'sent_at'     => $sent->sent_at,
                ]);
            }

            // Free build: only a 'sent' reminder can be manually (re)sent. Any
            // other lingering queue (cancelled/failed) blocks with a Pro-only
            // notice. Premium clears the flag so it skips this block and falls
            // through to send a fresh reminder instead.
            $block_non_sent = true;
            if ($blocked && $block_non_sent) {
                return new WP_REST_Response([
                    'success'     => false,
                    'queue_state' => 'blocked',
                    'status'      => $blocked->status,
                ]);
            }
        }

        // send a reminder
        $custom_template = (!empty($subject) || !empty($body))
            ? compact('subject', 'heading', 'body')
            : [];

        $result = $this->email_service->send_reminder_now($order_id, $template_id, $custom_template);

        if (is_wp_error($result)) {
            return new WP_Error(
                $result->get_error_code(),
                $result->get_error_message(),
                ['status' => 400]
            );
        }

        $this->mark_reminder_sent($order);

        return new WP_REST_Response([
            'success'          => true,
            'message'          => __('Reminder sent successfully.', 'yay-customer-reviews-woocommerce'),
            'notes_html'       => $this->render_order_notes_html($order_id),
        ]);
    }


    /**
     * Persist "reminder sent" state on the order (order-level, not per-product)
     * so the button's "already sent" indicator survives page reloads.
     */
    private function mark_reminder_sent(\WC_Order $order): void {
        $this->email_service->mark_review_request_sent($order->get_id());
    }

    /**
     * Render the order-notes panel HTML using WooCommerce's own
     * html-order-notes.php view — the same view WC's order-item AJAX handlers
     * use to return `notes_html`. Returning it lets the JS swap ul.order_notes
     * in place (no page reload) with markup identical to a normal render.
     * Returns '' when WC isn't available so the JS just skips the refresh.
     */
    private function render_order_notes_html(int $order_id): string {
        if (!function_exists('wc_get_order_notes') || !defined('WC_ABSPATH')) {
            return '';
        }
        $view = WC_ABSPATH . 'includes/admin/meta-boxes/views/html-order-notes.php';
        if (!is_readable($view)) {
            return '';
        }
        $notes = wc_get_order_notes(['order_id' => $order_id]);
        ob_start();
        include $view;
        return (string) ob_get_clean();
    }
}
