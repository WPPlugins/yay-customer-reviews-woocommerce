<?php
namespace YayRev\Http\Controllers;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use YayRev\Services\RatingTypeService;
use YayRev\Support\Capabilities;
use YayRev\Support\RestGuards;

defined('ABSPATH') || exit;

/**
 * RatingTypeController - REST API for managing custom rating types
 */
class RatingTypeController extends WP_REST_Controller {
    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'rating-types';

    private RatingTypeService $rating_type_service;

    public function __construct(RatingTypeService $rating_type_service) {
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Register routes
     */
    public function register_routes(): void {
        // GET /yayrev/v1/rating-types - List all types
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_types'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            ]);

        // GET /yayrev/v1/rating-types/counts - Get assignment counts (must be before /{id})
        register_rest_route($this->namespace, '/' . $this->rest_base . '/counts', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_counts'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // GET/PUT/DELETE /yayrev/v1/rating-types/{id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_type'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            ]);

        // GET /yayrev/v1/rating-types/presets
        register_rest_route($this->namespace, '/' . $this->rest_base . '/presets', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_presets'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // GET/PUT /yayrev/v1/rating-types/global-default
        register_rest_route($this->namespace, '/' . $this->rest_base . '/global-default', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_global_default'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'set_global_default'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'id' => [
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_key',
                    ],
                ],
            ],
        ]);

        // GET /yayrev/v1/rating-types/for-product/{product_id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/for-product/(?P<product_id>\d+)', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_for_product'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // GET /yayrev/v1/rating-types/{id}/assignments - Get assignments for a type
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)/assignments', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_assignments'],
                'permission_callback' => [$this, 'permissions_check'],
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
                ],
            ],
        ]);

        // GET /yayrev/v1/rating-types/search-products
        register_rest_route($this->namespace, '/' . $this->rest_base . '/search-products', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'search_products'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'search' => [
                        'type' => 'string',
                        'required' => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);

        // GET /yayrev/v1/rating-types/search-categories
        register_rest_route($this->namespace, '/' . $this->rest_base . '/search-categories', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'search_categories'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'search' => [
                        'type' => 'string',
                        'required' => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);

        // POST /yayrev/v1/rating-types/{id}/assign-products
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)/assign-products', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'assign_products'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'product_ids' => [
                        'type' => 'array',
                        'required' => true,
                        'items' => ['type' => 'integer'],
                    ],
                ],
            ],
        ]);

        // POST /yayrev/v1/rating-types/{id}/assign-categories
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)/assign-categories', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'assign_categories'],
                'permission_callback' => [$this, 'permissions_check'],
                'args' => [
                    'category_ids' => [
                        'type' => 'array',
                        'required' => true,
                        'items' => ['type' => 'integer'],
                    ],
                ],
            ],
        ]);

        // DELETE /yayrev/v1/rating-types/{id}/unassign-product/{product_id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)/unassign-product/(?P<product_id>\d+)', [
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'unassign_product'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        // DELETE /yayrev/v1/rating-types/{id}/unassign-category/{category_id}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z0-9_]+)/unassign-category/(?P<category_id>\d+)', [
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'unassign_category'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);
    }

    /**
     * Permission check
     */
    public function permissions_check(): bool {
        return Capabilities::can(Capabilities::MANAGE_SETTINGS);
    }

    /**
     * Get all rating types
     */
    public function get_types(WP_REST_Request $request): WP_REST_Response {
        $types = $this->rating_type_service->get_all();
        $global_default = $this->rating_type_service->get_global_default();

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'types' => array_values($types),
                'global_default' => $global_default,
            ],
        ], 200);
    }

    /**
     * Get single rating type
     */
    public function get_type(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $type = $this->rating_type_service->get($id);

        if (!$type) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rating type not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $type,
        ], 200);
    }

    /**
     * Get presets only
     */
    public function get_presets(WP_REST_Request $request): WP_REST_Response {
        $presets = $this->rating_type_service->get_presets();

        return new WP_REST_Response([
            'success' => true,
            'data' => array_values($presets),
        ], 200);
    }

    /**
     * Get global default
     */
    public function get_global_default(WP_REST_Request $request): WP_REST_Response {
        $default_id = $this->rating_type_service->get_global_default();
        $default_type = $default_id ? $this->rating_type_service->get($default_id) : null;

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'id' => $default_id,
                'type' => $default_type,
            ],
        ], 200);
    }

    /**
     * Set global default
     */
    public function set_global_default(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');

        // Validate if ID provided
        if ($id) {
            $type = $this->rating_type_service->get($id);
            if (!$type) {
                return new WP_REST_Response([
                    'success' => false,
                    'message' => __('Rating type not found.', 'yay-customer-reviews-woocommerce'),
                ], 404);
            }
        }

        $this->rating_type_service->set_global_default($id ?: null);

        return new WP_REST_Response([
            'success' => true,
            'data' => [
                'id' => $id ?: null,
            ],
            'message' => __('Global default updated successfully.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Get rating type for a product
     */
    public function get_for_product(WP_REST_Request $request): WP_REST_Response {
        $product_id = (int) $request->get_param('product_id');

        if (!$product_id || !get_post($product_id)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Product not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $type = $this->rating_type_service->get_for_product($product_id);

        return new WP_REST_Response([
            'success' => true,
            'data' => $type,
        ], 200);
    }

    /**
     * Get assignment counts for all rating types
     */
    public function get_counts(WP_REST_Request $request): WP_REST_Response {
        $counts = $this->rating_type_service->get_assignment_counts();

        return new WP_REST_Response([
            'success' => true,
            'data' => $counts,
        ], 200);
    }

    /**
     * Get assignments for a specific rating type
     */
    public function get_assignments(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $page = (int) $request->get_param('page');
        $per_page = (int) $request->get_param('per_page');

        // Check if type exists
        $type = $this->rating_type_service->get($id);
        if (!$type) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rating type not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $assignments = $this->rating_type_service->get_assignments($id, $page, $per_page);

        return new WP_REST_Response([
            'success' => true,
            'data' => $assignments,
        ], 200);
    }

    /**
     * Search products for assignment
     */
    public function search_products(WP_REST_Request $request): WP_REST_Response {
        $search = $request->get_param('search');
        $products = $this->rating_type_service->search_products($search);

        return new WP_REST_Response([
            'success' => true,
            'data' => $products,
        ], 200);
    }

    /**
     * Search categories for assignment
     */
    public function search_categories(WP_REST_Request $request): WP_REST_Response {
        $search = $request->get_param('search');
        $categories = $this->rating_type_service->search_categories($search);

        return new WP_REST_Response([
            'success' => true,
            'data' => $categories,
        ], 200);
    }

    /**
     * Assign products to a rating type
     */
    public function assign_products(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $product_ids = $request->get_param('product_ids');

        // Check if type exists
        $type = $this->rating_type_service->get($id);
        if (!$type) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rating type not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $count = $this->rating_type_service->assign_products($id, $product_ids);

        return new WP_REST_Response([
            'success' => true,
            'data' => ['count' => $count],
            'message' => sprintf(
                // translators: %d is the number of products assigned
                _n('%d product assigned.', '%d products assigned.', $count, 'yay-customer-reviews-woocommerce'),
                $count
            ),
        ], 200);
    }

    /**
     * Assign categories to a rating type
     */
    public function assign_categories(WP_REST_Request $request): WP_REST_Response {
        $id = $request->get_param('id');
        $category_ids = $request->get_param('category_ids');

        // Check if type exists
        $type = $this->rating_type_service->get($id);
        if (!$type) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Rating type not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        $count = $this->rating_type_service->assign_categories($id, $category_ids);

        return new WP_REST_Response([
            'success' => true,
            'data' => ['count' => $count],
            'message' => sprintf(
                // translators: %d is the number of categories assigned
                _n('%d category assigned.', '%d categories assigned.', $count, 'yay-customer-reviews-woocommerce'),
                $count
            ),
        ], 200);
    }

    /**
     * Unassign a product from a rating type
     */
    public function unassign_product(WP_REST_Request $request): WP_REST_Response {
        $product_id = (int) $request->get_param('product_id');

        $success = $this->rating_type_service->unassign_product($product_id);

        if (!$success) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Product not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Product unassigned.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Unassign a category from a rating type
     */
    public function unassign_category(WP_REST_Request $request): WP_REST_Response {
        $category_id = (int) $request->get_param('category_id');

        $success = $this->rating_type_service->unassign_category($category_id);

        if (!$success) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Category not found.', 'yay-customer-reviews-woocommerce'),
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Category unassigned.', 'yay-customer-reviews-woocommerce'),
        ], 200);
    }

    /**
     * Prepare type data from request params
     */
    private function prepare_type_data(array $params): array {
        $levels = $this->rating_type_service->correct_levels((int) ($params['levels'] ?? 5));

        $data = [
            'name' => $params['name'] ?? '',
            'type' => $params['type'] ?? 'emoji',
            'levels' => $levels,
            'show_label' => $params['showLabel'] ?? $params['show_label'] ?? false,
            'base_preset' => $params['basePreset'] ?? $params['base_preset'] ?? '',
            'display_mode' => $params['displayMode'] ?? $params['display_mode'] ?? 'progressive',
            'icon_mode' => $params['iconMode'] ?? $params['icon_mode'] ?? 'emoji',
            'mode' => ($params['mode'] ?? 'single') === 'multiple' ? 'multiple' : 'single',
            // Rows are sanitized by RatingTypeService when the type is saved.
            'criteria' => is_array($params['criteria'] ?? null) ? $params['criteria'] : [],
        ];

        // Handle icons
        if (isset($params['icons'])) {
            $icons = $params['icons'];
            // Convert from array to keyed array if needed
            if (isset($icons[0])) {
                $data['icons'] = [
                    1 => $icons[0] ?? '⭐',
                    2 => $icons[1] ?? '⭐',
                    3 => $icons[2] ?? '⭐',
                    4 => $icons[3] ?? '⭐',
                    5 => $icons[4] ?? '⭐',
                ];
            } else {
                $data['icons'] = [
                    1 => $icons[1] ?? $icons['1'] ?? '⭐',
                    2 => $icons[2] ?? $icons['2'] ?? '⭐',
                    3 => $icons[3] ?? $icons['3'] ?? '⭐',
                    4 => $icons[4] ?? $icons['4'] ?? '⭐',
                    5 => $icons[5] ?? $icons['5'] ?? '⭐',
                ];
            }
        }

        // Handle labels
        if (isset($params['labels'])) {
            $labels = $params['labels'];
            if (isset($labels[0])) {
                $data['labels'] = [
                    1 => $labels[0] ?? 'Terrible',
                    2 => $labels[1] ?? 'Poor',
                    3 => $labels[2] ?? 'Average',
                    4 => $labels[3] ?? 'Good',
                    5 => $labels[4] ?? 'Excellent',
                ];
            } else {
                $data['labels'] = [
                    1 => $labels[1] ?? $labels['1'] ?? 'Terrible',
                    2 => $labels[2] ?? $labels['2'] ?? 'Poor',
                    3 => $labels[3] ?? $labels['3'] ?? 'Average',
                    4 => $labels[4] ?? $labels['4'] ?? 'Good',
                    5 => $labels[5] ?? $labels['5'] ?? 'Excellent',
                ];
            }
        }

        // Handle image icons
        if (isset($params['imageIcons']) || isset($params['image_icons'])) {
            $image_icons = $params['imageIcons'] ?? $params['image_icons'];
            if (isset($image_icons[0])) {
                $data['image_icons'] = [
                    1 => $image_icons[0] ?? '',
                    2 => $image_icons[1] ?? '',
                    3 => $image_icons[2] ?? '',
                    4 => $image_icons[3] ?? '',
                    5 => $image_icons[4] ?? '',
                ];
            } else {
                $data['image_icons'] = [
                    1 => $image_icons[1] ?? $image_icons['1'] ?? '',
                    2 => $image_icons[2] ?? $image_icons['2'] ?? '',
                    3 => $image_icons[3] ?? $image_icons['3'] ?? '',
                    4 => $image_icons[4] ?? $image_icons['4'] ?? '',
                    5 => $image_icons[5] ?? $image_icons['5'] ?? '',
                ];
            }
        }

        return $data;
    }

    /**
     * Get schema for rating type arguments
     */
    private function get_type_schema(): array {
        return [
            'name' => [
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'type' => [
                'type' => 'string',
                'enum' => ['emoji', 'lucide'],
                'default' => 'emoji',
            ],
            'levels' => [
                'type' => 'integer',
                'enum' => [2, 3, 4, 5],
                'default' => 5,
            ],
            'iconMode' => [
                'type' => 'string',
                'enum' => ['emoji', 'image'],
                'default' => 'emoji',
            ],
            'icons' => [
                'type' => 'object',
            ],
            'imageIcons' => [
                'type' => 'object',
            ],
            'labels' => [
                'type' => 'object',
            ],
            'displayMode' => [
                'type' => 'string',
                'enum' => ['progressive', 'single', 'dropdown'],
                'default' => 'progressive',
            ],
            'showLabel' => [
                'type' => 'boolean',
                'default' => false,
            ],
            'basePreset' => [
                'type' => 'string',
                'sanitize_callback' => 'sanitize_key',
            ],
            'mode' => [
                'type' => 'string',
                'enum' => ['single', 'multiple'],
                'default' => 'single',
            ],
            'criteria' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string'],
                        'label' => ['type' => 'string'],
                        // Mirrors the kinds RatingTypeService::sanitize_criteria accepts (no call parens: Free build validation reads them as a call).
                        'kind' => [
                            'type' => 'string',
                            'enum' => ['rating', 'scale'],
                        ],
                        'levels' => ['type' => 'integer'],
                        'options' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'string'],
                                    'label' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
