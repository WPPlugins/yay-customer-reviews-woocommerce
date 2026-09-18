<?php
namespace YayRev\Http\Controllers;

use YayRev\Services\EmailService;
use YayRev\Services\EmailTrackingService;
use YayRev\Repositories\EmailQueueRepository;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Models\EmailQueue;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * EmailController - REST API for email queue management
 */
class EmailController {
    private EmailService $email_service;
    private EmailQueueRepository $repository;
    private ?EmailTrackingService $tracking_service = null;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(
        EmailService $email_service,
        EmailQueueRepository $repository,
        ?EmailTrackingService $tracking_service = null
    ) {
        $this->email_service = $email_service;
        $this->repository = $repository;
        $this->tracking_service = $tracking_service;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Get email queue list
        register_rest_route(self::NAMESPACE, '/emails', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_emails'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'page' => [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ],
                'per_page' => [
                    'type' => 'integer',
                    'default' => 20,
                    'minimum' => 1,
                    'maximum' => 100,
                ],
                'status' => [
                    'type' => 'string',
                ],
                'email_type' => [
                    'type' => 'string',
                ],
                'search' => [
                    'type' => 'string',
                ],
            ],
        ]);

        // Get email queue counts
        register_rest_route(self::NAMESPACE, '/emails/counts', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_counts'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Get single email
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Send email now
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)/send', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'send_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Resend email (for already-sent or failed items)
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)/resend', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'resend_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Cancel email
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)/cancel', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'cancel_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Delete email
        register_rest_route(self::NAMESPACE, '/emails/(?P<id>\d+)', [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => [$this, 'delete_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
            ],
        ]);

        // Process queue manually
        register_rest_route(self::NAMESPACE, '/emails/process', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'process_queue'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Get email config
        register_rest_route(self::NAMESPACE, '/emails/config', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_config'],
            'permission_callback' => [$this, 'view_permission'],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_REMINDERS);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    /**
     * Get paginated email list
     */
    public function get_emails(WP_REST_Request $request): WP_REST_Response {
        $result = $this->repository->paginate([
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'status' => $request->get_param('status'),
            'email_type' => $request->get_param('email_type'),
            'search' => $request->get_param('search'),
        ]);

        $fully_reviewed_map = $this->build_fully_reviewed_map($result['items']);
        $fully_excluded_map = $this->build_fully_excluded_map($result['items']);

        $items = array_map(
            fn($email) => $this->format_email($email, $fully_reviewed_map[$email->id] ?? null, $fully_excluded_map[$email->id] ?? null),
            $result['items']
        );

        return new WP_REST_Response([
            'items' => $items,
            'total' => $result['total'],
            'pages' => $result['pages'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
        ]);
    }

    /**
     * Get email counts by status
     */
    public function get_counts(): WP_REST_Response {
        return new WP_REST_Response($this->repository->get_counts());
    }

    /**
     * Get single email
     */
    public function get_email(WP_REST_Request $request) {
        $email = $this->repository->find($request->get_param('id'));

        if (!$email) {
            return new WP_Error('not_found', __('Email not found.', 'yay-customer-reviews-woocommerce'), ['status' => 404]);
        }

        $fully_reviewed_map = $this->build_fully_reviewed_map([$email]);
        $fully_excluded_map = $this->build_fully_excluded_map([$email]);

        return new WP_REST_Response($this->format_email($email, $fully_reviewed_map[$email->id] ?? null, $fully_excluded_map[$email->id] ?? null));
    }

    /**
     * Batch-compute is_fully_reviewed only for rows where it's actionable
     *
     * @param EmailQueue[] $emails
     * @return array<int,bool>
     */
    private function build_fully_reviewed_map(array $emails): array {
        $resendable = array_values(array_filter(
            $emails,
            fn($email) => in_array($email->status, [EmailQueue::STATUS_SENT, EmailQueue::STATUS_FAILED], true)
        ));

        if (empty($resendable)) {
            return [];
        }

        return $this->email_service->batch_is_fully_reviewed($resendable);
    }

    /**
     * Batch-compute is_fully_excluded only for rows where it's actionable (mirrors
     * build_fully_reviewed_map() above) — lets a "Resend" that would exclude every
     * remaining product be hidden/disabled instead of failing after the click.
     *
     * @param EmailQueue[] $emails
     * @return array<int,bool>
     */
    private function build_fully_excluded_map(array $emails): array {
        $resendable = array_values(array_filter(
            $emails,
            fn($email) => in_array($email->status, [EmailQueue::STATUS_SENT, EmailQueue::STATUS_FAILED], true)
        ));

        if (empty($resendable)) {
            return [];
        }

        return $this->email_service->batch_is_fully_excluded($resendable);
    }

    /**
     * Send email immediately
     */
    public function send_email(WP_REST_Request $request) {
        $id = $request->get_param('id');
        $result = $this->email_service->send($id);

        if (is_wp_error($result)) {
            return new WP_Error(
                $result->get_error_code(),
                $result->get_error_message(),
                ['status' => 400]
            );
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Email sent successfully.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Resend an already-sent or failed email
     */
    public function resend_email(WP_REST_Request $request) {
        $id = $request->get_param('id');
        // $add_sent_note = false: this is an admin-triggered resend, not an
        // automated send, so skip the generic "Automated ... sent" note and
        // log a "manually resent" note instead.
        $result = $this->email_service->send($id, true, false);

        if (is_wp_error($result)) {
            return new WP_Error(
                $result->get_error_code(),
                $result->get_error_message(),
                ['status' => 400]
            );
        }

        // Return the row's post-resend state so the frontend can patch its
        // cache directly (setQueryData) instead of refetching the list.
        $email = $this->repository->find($id);
        if ($email) {
            $this->email_service->log_order_note_by_code($email->order_id, 'manual_resent', $email->customer_email);
        }
        $fully_reviewed_map = $email ? $this->build_fully_reviewed_map([$email]) : [];
        $fully_excluded_map = $email ? $this->build_fully_excluded_map([$email]) : [];

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Email resent successfully.', 'yay-customer-reviews-woocommerce'),
            'email' => $email ? $this->format_email($email, $fully_reviewed_map[$email->id] ?? null, $fully_excluded_map[$email->id] ?? null) : null,
        ]);
    }

    /**
     * Cancel email
     */
    public function cancel_email(WP_REST_Request $request) {
        $id = $request->get_param('id');
        $email = $this->repository->find($id);

        if (!$email) {
            return new WP_Error('not_found', __('Email not found.', 'yay-customer-reviews-woocommerce'), ['status' => 404]);
        }

        if (!$email->can_send()) {
            return new WP_Error('cannot_cancel', __('Email cannot be cancelled.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        $this->email_service->cancel($id);

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Email cancelled.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Delete email
     */
    public function delete_email(WP_REST_Request $request) {
        $id = $request->get_param('id');
        $result = $this->repository->delete($id);

        if (!$result) {
            return new WP_Error('delete_failed', __('Failed to delete email.', 'yay-customer-reviews-woocommerce'), ['status' => 500]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Email deleted.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Process queue manually
     */
    public function process_queue(): WP_REST_Response {
        $results = $this->email_service->process_queue();

        return new WP_REST_Response([
            'success' => true,
            'results' => $results,
        ]);
    }

    /**
     * Get email configuration
     */
    public function get_config(): WP_REST_Response {
        return new WP_REST_Response($this->email_service->get_config());
    }

    /**
     * Format email for response
     */
    private function format_email($email, ?bool $is_fully_reviewed = null, ?bool $is_fully_excluded = null): array {
        $order = $email->get_order();

        $data = [
            'id' => $email->id,
            'order_id' => $email->order_id,
            'order_number' => $order ? $order->get_order_number() : null,
            'customer_email' => $email->customer_email,
            'customer_name' => $email->customer_name,
            'product_ids' => $email->product_ids,
            'product_names' => array_map(function ($id) {
                $product = wc_get_product($id);
                return $product ? $product->get_name() : null;
            }, $email->product_ids),
            'email_type' => $email->email_type,
            'email_type_label' => $email->get_type_label(),
            'status' => $email->status,
            'status_label' => $email->get_status_label(),
            'scheduled_at' => $this->to_iso8601($email->scheduled_at, true),
            'sent_at' => $this->to_iso8601($email->sent_at),
            'attempts' => $email->attempts,
            'last_error' => $email->last_error,
            'created_at' => $this->to_iso8601($email->created_at),
            'updated_at' => $this->to_iso8601($email->updated_at),
            'can_send' => $email->can_send(),
            'is_fully_reviewed' => $is_fully_reviewed,
            'is_fully_excluded' => $is_fully_excluded,
        ];

        // Add tracking stats if available
        if ($this->tracking_service) {
            $tracking = $this->tracking_service->get_stats($email->id);
            $data['tracking'] = [
                'opens' => $tracking['opens'],
                'clicks' => $tracking['clicks'],
                'first_open' => $tracking['first_open'],
                'last_click' => $tracking['last_click'],
            ];
        }

        return $data;
    }

    /**
     * Serialize a stored queue timestamp as an unambiguous ISO 8601 string.
     *
     * The queue table mixes bases: scheduled_at is written with date('Y-m-d H:i:s')
     * (WP runs PHP in UTC) so it is UTC wall-clock, while sent_at/created_at/updated_at
     * use current_time('mysql') so they are SITE-LOCAL wall-clock. Neither carries a
     * timezone marker, so returning them raw makes the browser parse the digits as its
     * own local time. Attaching the correct source timezone and emitting an
     * offset-carrying ISO 8601 string lets the client convert to real browser-local time.
     *
     * @param string|null $mysql_datetime Stored 'Y-m-d H:i:s' value or null.
     * @param bool        $is_gmt         True when the stored value is UTC (scheduled_at);
     *                                    false for site-local values (default).
     * @return string|null ISO 8601 with offset (e.g. 2026-07-10T09:52:50+07:00), or null.
     */
    private function to_iso8601($mysql_datetime, bool $is_gmt = false): ?string {
        if (empty($mysql_datetime) || $mysql_datetime === '0000-00-00 00:00:00') {
            return null;
        }

        return yayrev_iso8601((string) $mysql_datetime, $is_gmt) ?: null;
    }
}
