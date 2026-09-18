<?php

namespace YayRev\Http\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Controller;
use WP_REST_Response;
use YayRev\Support\Capabilities;

class AdminController extends WP_REST_Controller {

    protected $namespace = 'yayrev/v1';
    protected $rest_base = 'admin';

    public function register_routes(): void {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/mark-reviewed', [
            'methods' => 'POST',
            'callback' => [$this, 'mark_reviewed'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);
    }

    public function permissions_check(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    public function mark_reviewed() {
        update_option('yayrev_has_reviewed', true);
        return new WP_REST_Response([
            'success' => true,
            'data' => [],
        ], 200);
    }
}