<?php
namespace YayRev\Http\Controllers;

use YayRev\Services\AnalyticsService;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * AnalyticsController - REST API for dashboard analytics
 */
class AnalyticsController {
    private AnalyticsService $analytics_service;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(AnalyticsService $analytics_service) {
        $this->analytics_service = $analytics_service;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Main dashboard endpoint (combined data for frontend)
        register_rest_route(self::NAMESPACE, '/dashboard', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_dashboard'],
            'permission_callback' => [$this, 'view_permission'],
            'args' => [
                'start_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'required' => false,
                ],
                'end_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'required' => false,
                ],
            ],
        ]);

        // Dashboard products with filter
        register_rest_route(self::NAMESPACE, '/dashboard/products', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_dashboard_products'],
            'permission_callback' => [$this, 'view_permission'],
            'args' => [
                'filter' => [
                    'type' => 'string',
                    'default' => 'recent',
                    'enum' => ['recent', 'top_rated', 'low_rated'],
                ],
                'limit' => [
                    'type' => 'integer',
                    'default' => 5,
                    'minimum' => 1,
                    'maximum' => 20,
                ],
                'start_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'required' => false,
                ],
                'end_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'required' => false,
                ],
            ],
        ]);

        // Dashboard overview
        register_rest_route(self::NAMESPACE, '/analytics/overview', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_overview'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Rating distribution
        register_rest_route(self::NAMESPACE, '/analytics/ratings', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_rating_distribution'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Reviews trend
        register_rest_route(self::NAMESPACE, '/analytics/trend', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_reviews_trend'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'days' => [
                    'type' => 'integer',
                    'default' => 30,
                    'minimum' => 7,
                    'maximum' => 365,
                ],
            ],
        ]);

        // Top products
        register_rest_route(self::NAMESPACE, '/analytics/top-products', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_top_products'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'limit' => [
                    'type' => 'integer',
                    'default' => 10,
                    'minimum' => 1,
                    'maximum' => 50,
                ],
            ],
        ]);

        // Top reviewers
        register_rest_route(self::NAMESPACE, '/analytics/top-reviewers', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_top_reviewers'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'limit' => [
                    'type' => 'integer',
                    'default' => 10,
                    'minimum' => 1,
                    'maximum' => 50,
                ],
            ],
        ]);

        // Verified breakdown
        register_rest_route(self::NAMESPACE, '/analytics/verified', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_verified_breakdown'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Monthly comparison
        register_rest_route(self::NAMESPACE, '/analytics/monthly', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_monthly_comparison'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Products needing reviews
        register_rest_route(self::NAMESPACE, '/analytics/needs-reviews', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_products_needing_reviews'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'limit' => [
                    'type' => 'integer',
                    'default' => 10,
                ],
                'min_sales' => [
                    'type' => 'integer',
                    'default' => 5,
                ],
            ],
        ]);

        // Email funnel
        register_rest_route(self::NAMESPACE, '/analytics/email-funnel', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_email_funnel'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Reward performance
        register_rest_route(self::NAMESPACE, '/analytics/rewards', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_reward_performance'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Export data
        register_rest_route(self::NAMESPACE, '/analytics/export', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'export_data'],
            'permission_callback' => [$this, 'export_permission'],
            'args' => [
                'type' => [
                    'type' => 'string',
                    'required' => true,
                    'enum' => ['reviews', 'products'],
                ],
                'start_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
                'end_date' => [
                    'type' => 'string',
                    'format' => 'date',
                ],
                'format' => [
                    'type' => 'string',
                    'default' => 'json',
                    'enum' => ['json', 'csv'],
                ],
            ],
        ]);

        // Countries distribution
        register_rest_route(self::NAMESPACE, '/analytics/countries', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_country_distribution'],
            'permission_callback' => [$this, 'check_admin_permission'],
            'args' => [
                'limit' => [
                    'type' => 'integer',
                    'default' => 0,
                    'minimum' => 0,
                ],
            ],
        ]);

        // Helpful vote stats (premium)
        register_rest_route(self::NAMESPACE, '/analytics/helpful-votes', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_vote_stats'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_REVIEWS);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    /**
     * Data exports (contain PII).
     */
    public function export_permission(): bool {
        return Capabilities::can(Capabilities::EXPORT_DATA);
    }

    /**
     * Get helpful vote stats
     */
    public function get_vote_stats(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_vote_stats());
    }

    /**
     * Get main dashboard data (combined stats + recent reviews)
     */
    public function get_dashboard(WP_REST_Request $request): WP_REST_Response {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        return new WP_REST_Response($this->analytics_service->get_dashboard_data($start_date, $end_date));
    }

    /**
     * Get dashboard products with filter
     */
    public function get_dashboard_products(WP_REST_Request $request): WP_REST_Response {
        $filter = $request->get_param('filter');
        $limit = $request->get_param('limit');
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        return new WP_REST_Response($this->analytics_service->get_dashboard_products($filter, $limit, $start_date, $end_date));
    }

    /**
     * Get dashboard overview
     */
    public function get_overview(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_overview());
    }

    /**
     * Get rating distribution
     */
    public function get_rating_distribution(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_rating_distribution());
    }

    /**
     * Get reviews trend
     */
    public function get_reviews_trend(WP_REST_Request $request): WP_REST_Response {
        $days = $request->get_param('days');
        return new WP_REST_Response($this->analytics_service->get_reviews_trend($days));
    }

    /**
     * Get top products
     */
    public function get_top_products(WP_REST_Request $request): WP_REST_Response {
        $limit = $request->get_param('limit');
        return new WP_REST_Response($this->analytics_service->get_top_products($limit));
    }

    /**
     * Get top reviewers
     */
    public function get_top_reviewers(WP_REST_Request $request): WP_REST_Response {
        $limit = $request->get_param('limit');
        return new WP_REST_Response($this->analytics_service->get_top_reviewers($limit));
    }

    /**
     * Get verified breakdown
     */
    public function get_verified_breakdown(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_verified_breakdown());
    }

    /**
     * Get monthly comparison
     */
    public function get_monthly_comparison(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_monthly_comparison());
    }

    /**
     * Get products needing reviews
     */
    public function get_products_needing_reviews(WP_REST_Request $request): WP_REST_Response {
        $limit = $request->get_param('limit');
        $min_sales = $request->get_param('min_sales');
        return new WP_REST_Response($this->analytics_service->get_products_needing_reviews($limit, $min_sales));
    }

    /**
     * Get email funnel
     */
    public function get_email_funnel(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_email_funnel());
    }

    /**
     * Get reward performance
     */
    public function get_reward_performance(): WP_REST_Response {
        return new WP_REST_Response($this->analytics_service->get_reward_performance());
    }

    /**
     * Export analytics data
     */
    public function export_data(WP_REST_Request $request): WP_REST_Response {
        $type = $request->get_param('type');
        $format = $request->get_param('format');
        $params = [
            'start_date' => $request->get_param('start_date'),
            'end_date' => $request->get_param('end_date'),
        ];

        $data = $this->analytics_service->export_data($type, $params);

        if ($format === 'csv') {
            return $this->respond_csv($data, $type);
        }

        return new WP_REST_Response([
            'data' => $data,
            'count' => count($data),
        ]);
    }

    /**
     * Get country distribution
     */
    public function get_country_distribution(WP_REST_Request $request): WP_REST_Response {
        $limit = $request->get_param('limit');

        if ($limit > 0) {
            $data = $this->analytics_service->get_reviews_by_country($limit);
        } else {
            $data = $this->analytics_service->get_country_distribution();
        }

        return new WP_REST_Response($data);
    }

    /**
     * Respond with CSV download
     */
    private function respond_csv(array $data, string $type): WP_REST_Response {
        if (empty($data)) {
            return new WP_REST_Response([
                'csv' => '',
                'filename' => "yayrev-{$type}-export.csv",
            ]);
        }

        // Build CSV
        $output = fopen('php://temp', 'r+');

        // Headers
        fputcsv($output, array_keys($data[0]));

        // Data rows
        foreach ($data as $row) {
            fputcsv($output, array_values($row));
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return new WP_REST_Response([
            'csv' => $csv,
            'filename' => "yayrev-{$type}-export-" . date('Y-m-d') . ".csv",
        ]);
    }
}
