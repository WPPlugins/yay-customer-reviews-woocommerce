<?php
namespace YayRev\Http\Controllers;

use YayRev\Services\ImportService;
use YayRev\Repositories\ImportRepository;
use YayRev\Models\ImportJob;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

/**
 * ImportController - REST API for review imports
 */
class ImportController {
    private ImportService $import_service;
    private ImportRepository $repository;

    private const NAMESPACE = 'yayrev/v1';

    public function __construct(ImportService $import_service, ImportRepository $repository) {
        $this->import_service = $import_service;
        $this->repository = $repository;
    }

    /**
     * Register REST routes
     */
    public function register_routes(): void {
        // Get available sources
        register_rest_route(self::NAMESPACE, '/import/sources', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_sources'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Upload and start import
        register_rest_route(self::NAMESPACE, '/import/upload', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'upload'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Preview CSV
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)/preview', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'preview'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Get all import jobs
        register_rest_route(self::NAMESPACE, '/import/jobs', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_jobs'],
            'permission_callback' => [$this, 'view_permission'],
            'args' => [
                'page' => [
                    'type' => 'integer',
                    'default' => 1,
                ],
                'per_page' => [
                    'type' => 'integer',
                    'default' => 20,
                ],
                'status' => [
                    'type' => 'string',
                ],
                'source' => [
                    'type' => 'string',
                ],
            ],
        ]);

        // Get single job status
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_job'],
            'permission_callback' => [$this, 'view_permission'],
        ]);

        // Cancel job
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)/cancel', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'cancel_job'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Update job mapping (for generic imports)
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)/mapping', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'update_mapping'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Delete job
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)', [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => [$this, 'delete_job'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Get import stats
        register_rest_route(self::NAMESPACE, '/import/stats', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_stats'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Get column mapping for source
        register_rest_route(self::NAMESPACE, '/import/mapping/(?P<source>[a-z_]+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_mapping'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Start processing (for generic imports after mapping is confirmed)
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)/start', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'start_job'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Manual process trigger (for debugging)
        register_rest_route(self::NAMESPACE, '/import/(?P<id>\d+)/process', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'process_job'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);

        // Download sample CSV
        register_rest_route(self::NAMESPACE, '/import/sample-csv', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'download_sample_csv'],
            'permission_callback' => [$this, 'check_admin_permission'],
        ]);
    }

    /**
     * Check admin permission
     */
    public function check_admin_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_SETTINGS);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    /**
     * Get available import sources
     */
    public function get_sources(): WP_REST_Response {
        return new WP_REST_Response(ImportJob::get_sources());
    }

    /**
     * Upload CSV and create import job
     */
    public function upload(WP_REST_Request $request) {
        $files = $request->get_file_params();

        if (empty($files['file'])) {
            return new WP_Error('no_file', __('No file uploaded.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        $source = $request->get_param('source') ?: ImportJob::SOURCE_GENERIC;
        $options = [];

        // Get custom mapping for generic imports. Validated to actually be
        // an array before it reaches GenericParser — invalid JSON or a
        // non-array value (e.g. a bare number) used to pass through as-is,
        // which GenericParser then silently treated as "no mapping" via its
        // empty()/foreach checks rather than surfacing a clear error.
        if ($source === ImportJob::SOURCE_GENERIC) {
            $mapping = $request->get_param('mapping');
            if ($mapping) {
                if (is_string($mapping)) {
                    $decoded = json_decode($mapping, true);
                    $options['mapping'] = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
                } else {
                    $options['mapping'] = is_array($mapping) ? $mapping : [];
                }
            }
        }

        $result = $this->import_service->upload($files['file'], $source, $options);

        if (is_wp_error($result)) {
            $error_data = $result->get_error_data();
            $status = is_array($error_data) ? ($error_data['status'] ?? 400) : 400;
            return new WP_REST_Response([
                'success' => false,
                'message' => $result->get_error_message(),
                'data' => $error_data,
            ], $status);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Import job created and processing started.', 'yay-customer-reviews-woocommerce'),
            'job' => $this->format_job($result),
        ], 201);
    }

    /**
     * Preview CSV data
     */
    public function preview(WP_REST_Request $request): WP_REST_Response {
        $job = $this->repository->find($request->get_param('id'));

        if (!$job) {
            return new WP_REST_Response(['error' => 'Job not found'], 404);
        }

        $preview = $this->import_service->preview($job->file_path, $job->source);

        return new WP_REST_Response($preview);
    }

    /**
     * Get all import jobs
     */
    public function get_jobs(WP_REST_Request $request): WP_REST_Response {
        $result = $this->repository->paginate([
            'page' => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'status' => $request->get_param('status'),
            'source' => $request->get_param('source'),
        ]);

        $items = array_map([$this, 'format_job'], $result['items']);

        return new WP_REST_Response([
            'items' => $items,
            'total' => $result['total'],
            'pages' => $result['pages'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
        ]);
    }

    /**
     * Get single job
     */
    public function get_job(WP_REST_Request $request) {
        $job = $this->repository->find($request->get_param('id'));

        if (!$job) {
            return new WP_Error('not_found', __('Import job not found.', 'yay-customer-reviews-woocommerce'), ['status' => 404]);
        }

        return new WP_REST_Response($this->format_job($job));
    }

    /**
     * Cancel import job
     */
    public function cancel_job(WP_REST_Request $request) {
        $result = $this->import_service->cancel($request->get_param('id'));

        if (!$result) {
            return new WP_Error('cancel_failed', __('Failed to cancel import job.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Import job cancelled.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Delete import job
     */
    public function delete_job(WP_REST_Request $request) {
        $result = $this->repository->delete($request->get_param('id'));

        if (!$result) {
            return new WP_Error('delete_failed', __('Failed to delete import job.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Import job deleted.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Update job mapping for generic imports
     */
    public function update_mapping(WP_REST_Request $request) {
        $job = $this->repository->find($request->get_param('id'));

        if (!$job) {
            return new WP_Error('not_found', __('Import job not found.', 'yay-customer-reviews-woocommerce'), ['status' => 404]);
        }

        // Only allow updating pending jobs
        if ($job->status !== ImportJob::STATUS_PENDING) {
            return new WP_Error('invalid_status', __('Cannot update mapping for a job that has already started.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        // Only for generic imports
        if ($job->source !== ImportJob::SOURCE_GENERIC) {
            return new WP_Error('invalid_source', __('Column mapping is only available for custom CSV imports.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        $mapping = $request->get_param('mapping');

        if (empty($mapping) || !is_array($mapping)) {
            return new WP_Error('invalid_mapping', __('Invalid column mapping provided.', 'yay-customer-reviews-woocommerce'), ['status' => 400]);
        }

        // Update job options with new mapping
        $options = $job->options;
        $options['mapping'] = $mapping;

        $result = $this->repository->update_options($job->id, $options);

        if (!$result) {
            return new WP_Error('update_failed', __('Failed to update column mapping.', 'yay-customer-reviews-woocommerce'), ['status' => 500]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Column mapping updated.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Start processing a pending import job (for generic imports after mapping is confirmed)
     */
    public function start_job(WP_REST_Request $request) {
        $job_id = (int) $request->get_param('id');

        $result = $this->import_service->start_processing($job_id);

        if ($result !== true) {
            return new WP_Error('start_failed', $result, ['status' => 400]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Import processing started.', 'yay-customer-reviews-woocommerce'),
        ]);
    }

    /**
     * Get import stats
     */
    public function get_stats(): WP_REST_Response {
        return new WP_REST_Response($this->import_service->get_stats());
    }

    /**
     * Get column mapping for source
     */
    public function get_mapping(WP_REST_Request $request): WP_REST_Response {
        $source = $request->get_param('source');
        $parser = $this->import_service->get_parser($source);

        return new WP_REST_Response([
            'source' => $source,
            'expected_headers' => $parser->get_expected_headers(),
            'mapping' => $parser->get_column_mapping(),
        ]);
    }

    /**
     * Manually trigger processing (for debugging)
     */
    public function process_job(WP_REST_Request $request): WP_REST_Response {
        $job_id = $request->get_param('id');
        $offset = $request->get_param('offset') ?: 0;

        $result = $this->import_service->process($job_id, $offset);

        return new WP_REST_Response($result);
    }

    /**
     * Download sample CSV file for custom import
     */
    public function download_sample_csv(): WP_REST_Response {
        $relative_path = 'assets/samples/sample-reviews-import.csv';
        $sample_file = realpath(YAYREV_PLUGIN_DIR . $relative_path);

        // Validate file exists and is within plugin directory (prevent path traversal)
        $plugin_dir = realpath(YAYREV_PLUGIN_DIR);
        if ($sample_file === false || $plugin_dir === false || strpos($sample_file, $plugin_dir) !== 0) {
            return new WP_REST_Response([
                'error' => __('Sample file not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'filename' => 'sample-reviews-import.csv',
            'download_url' => YAYREV_PLUGIN_URL . $relative_path,
        ]);
    }

    /**
     * Format job for response
     */
    private function format_job(ImportJob $job): array {
        return [
            'id' => $job->id,
            'source' => $job->source,
            'source_label' => $job->get_source_label(),
            'original_filename' => $job->original_filename,
            'status' => $job->status,
            'status_label' => $job->get_status_label(),
            'total_rows' => $job->total_rows,
            'processed_rows' => $job->processed_rows,
            'imported_count' => $job->imported_count,
            'skipped_count' => $job->skipped_count,
            'error_count' => $job->error_count,
            'errors' => array_slice($job->errors, -10), // Last 10 errors
            'progress' => $job->get_progress(),
            'can_process' => $job->can_process(),
            'is_complete' => $job->is_complete(),
            'started_at' => yayrev_iso8601((string) $job->started_at, false),
            'completed_at' => yayrev_iso8601((string) $job->completed_at, false),
            'created_at' => yayrev_iso8601((string) $job->created_at, false),
        ];
    }
}
