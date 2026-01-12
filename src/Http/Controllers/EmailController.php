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

        // Schedule email for order
        register_rest_route(self::NAMESPACE, '/emails/schedule', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'schedule_email'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'order_id' => [
                    'type' => 'integer',
                    'required' => true,
                ],
                'email_type' => [
                    'type' => 'string',
                    'default' => EmailQueue::TYPE_REVIEW_REQUEST,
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
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return current_user_can('manage_woocommerce');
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

        $items = array_map([$this, 'format_email'], $result['items']);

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

        return new WP_REST_Response($this->format_email($email));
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
     * Schedule email for order
     */
    public function schedule_email(WP_REST_Request $request) {
        $order_id = $request->get_param('order_id');

        $result = $this->email_service->schedule_review_request($order_id);

        if (is_wp_error($result)) {
            return new WP_Error(
                $result->get_error_code(),
                $result->get_error_message(),
                ['status' => 400]
            );
        }

        return new WP_REST_Response([
            'success' => true,
            'queue_id' => $result,
            'message' => __('Email scheduled successfully.', 'yay-customer-reviews-woocommerce'),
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
    private function format_email($email): array {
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
            'scheduled_at' => $email->scheduled_at,
            'sent_at' => $email->sent_at,
            'attempts' => $email->attempts,
            'last_error' => $email->last_error,
            'created_at' => $email->created_at,
            'can_send' => $email->can_send(),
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
}
