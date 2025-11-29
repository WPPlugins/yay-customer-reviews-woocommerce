<?php
namespace YayRev;

use YayRev\SingletonTrait;
use YayRev\Models\CouponModel;
use YayRev\Models\QueueModel;
use YayRev\Models\SettingsModel;
use YayRev\Models\QueueMetaModel;
use YayRev\Models\ReviewsModel;
use YayRev\Models\AnalysticsModel;
use YayRev\Models\ProductsModel;
use YayRev\Classes\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Rest API
 *
 * @method static RestAPI get_instance()
 */
class RestAPI {

	use SingletonTrait;

	/**
	 * Constructor
	 */
	protected function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_api' ) );
	}

	/**
	 * Add YayReviews Endpoints
	 */
	public function register_rest_api() {
		register_rest_route(
			YAYREV_REST_URL,
			'/settings',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'permission_callback' ),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/coupons',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_coupon' ),
					'permission_callback' => array( $this, 'permission_callback' ),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/send-test-mail',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send_test_mail' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/emails-queue',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_emails_queue' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_categories' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_products' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/track-email-open',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'track_email_open' ),
				'permission_callback' => array( $this, 'public_permission_callback' ),
				'args'                => array(
					'order_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'email_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/mark-reviewed',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'mark_reviewed' ),
					'permission_callback' => array( $this, 'public_permission_callback' ),
				)
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/track-email-clicked-link',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'track_email_clicked_link' ),
				'permission_callback' => array( $this, 'public_permission_callback' ),
				'args'                => array(
					'order_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'email_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'u'        => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/reviews',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_reviews' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'time_period' => array(
						'required' => false,
						'type'     => 'string',
						'enum'     => array( 'week', 'month', 'year' ),
					),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/most-reviewed-products',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_most_reviewed_products' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/analytics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_analytics' ),
				'permission_callback' => array( $this, 'public_permission_callback' ),
				'args'                => array(
					'time_period' => array(
						'required' => false,
						'type'     => 'string',
						'enum'     => array( 'week', 'month', 'year' ),
					),
				),
			)
		);

		register_rest_route(
			YAYREV_REST_URL,
			'/mark-reviewed',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'mark_reviewed' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * Save settings
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function save_settings( $request ) {
		$data       = $request->get_params();
		$saved_data = $data;
		unset( $saved_data['email'] );
		SettingsModel::update_settings( $saved_data );
		do_action( 'yayrev_after_update_settings', $data );
		return rest_ensure_response( true );
	}

	/**
	 * Create coupon
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function create_coupon( \WP_REST_Request $request ) {
		$data = $request->get_params();
		// check coupon code exists
		$coupon_id = wc_get_coupon_id_by_code( $data['code'] );
		if ( $coupon_id ) {
			return rest_ensure_response(
				array(
					'coupon'    => null,
					'is_exists' => true,
					'message'   => 'Coupon code already exists',
				),
				400
			);
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $data['code'] );
		$coupon->set_amount( $data['amount'] );
		if ( 'currency' === $data['amount_suffix'] ) {
			$coupon->set_discount_type( 'fixed_cart' );
		} else {
			$coupon->set_discount_type( 'percent' );
		}

		if ( isset( $data['expiry_date'] ) ) {
			$coupon->set_date_expires( $data['expiry_date'] );
		}

		$coupon->save();
		if ( $coupon->get_id() ) {
			return rest_ensure_response(
				array(
					'coupon'    => CouponModel::get_coupon_data( $coupon ),
					'is_exists' => false,
					'message'   => 'Coupon created successfully',
				)
			);
		} else {
			return rest_ensure_response(
				array(
					'coupon'    => null,
					'is_exists' => false,
					'message'   => 'Failed to create coupon',
				),
				500
			);
		}
	}

	/**
	 * Send test mail
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function send_test_mail( \WP_REST_Request $request ) {
		$data          = $request->get_params();
		$email_address = $data['email'];
		$subject       = $data['subject'];
		$email_content = $data['content'];

		$email_subject = str_replace( '{site_title}', get_bloginfo( 'name' ), $subject );
		yayrev_maybe_init_wc_mailer();
		$email = new \WC_Emails();
		$sent  = $email->send( $email_address, $email_subject, $email_content );

		if ( $sent ) {
			return rest_ensure_response( array( 'message' => 'Email sent successfully' ) );
		} else {
			return rest_ensure_response( array( 'message' => 'Email sending failed' ), 500 );
		}
	}

	/**
	 * Get emails queue
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function get_emails_queue( \WP_REST_Request $request ) {

		// Get pagination parameters
		$page     = absint( $request->get_param( 'page' ) ?? 1 );
		$per_page = absint( $request->get_param( 'per_page' ) ?? 10 );

		// Get total count
		$total_count = QueueModel::count();

		// Get paginated results
		$queues = QueueModel::find_all( $page, $per_page );

		$emails = array_map(
			function ( $queue ) {
				return $queue->get_object_data();
			},
			$queues
		);

		// Calculate pagination info
		$total_pages = ceil( $total_count / $per_page );

		return rest_ensure_response(
			array(
				'emails'     => $emails,
				'pagination' => array(
					'current_page'  => $page,
					'per_page'      => $per_page,
					'total_items'   => (int) $total_count,
					'total_pages'   => $total_pages,
					'has_next_page' => $page < $total_pages,
					'has_prev_page' => $page > 1,
				),
			)
		);
	}

	/**
	 * Get categories with pagination and search
	 * Track email open
	 *
	 * @param \WP_REST_Request $request Request
	 * @return int
	 */
	public function get_categories( \WP_REST_Request $request ) {
		$page     = absint( $request->get_param( 'page' ) ?? 1 );
		$per_page = absint( $request->get_param( 'per_page' ) ?? 10 );
		$search   = sanitize_text_field( $request->get_param( 'search' ) ?? '' );

		$args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( ! empty( $search ) ) {
			$args['name__like'] = $search;
		}

		$categories = get_terms( $args );

		// Get total count for pagination
		$count_args           = $args;
		$count_args['number'] = 0;
		$count_args['offset'] = 0;
		unset( $count_args['number'], $count_args['offset'] );
		$total_count = wp_count_terms( 'product_cat', $count_args );

		if ( is_wp_error( $categories ) ) {
			return rest_ensure_response(
				array(
					'items'      => array(),
					'pagination' => array(
						'current_page' => $page,
						'per_page'     => $per_page,
						'total_items'  => 0,
						'total_pages'  => 0,
						'has_more'     => false,
					),
				)
			);
		}

		$items = array_map(
			function ( $category ) {
				return array(
					'value' => (string) $category->term_id,
					'label' => $category->name,
				);
			},
			$categories
		);

		$total_pages = ceil( $total_count / $per_page );

		return rest_ensure_response(
			array(
				'items'      => $items,
				'pagination' => array(
					'current_page' => $page,
					'per_page'     => $per_page,
					'total_items'  => (int) $total_count,
					'total_pages'  => $total_pages,
					'has_more'     => $page < $total_pages,
				),
			)
		);
	}

	/**
	 * Get products with pagination and search
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function get_products( \WP_REST_Request $request ) {
		$page     = absint( $request->get_param( 'page' ) ?? 1 );
		$per_page = absint( $request->get_param( 'per_page' ) ?? 10 );
		$search   = sanitize_text_field( $request->get_param( 'search' ) ?? '' );

		$args = array(
			'limit'   => $per_page,
			'page'    => $page,
			'orderby' => 'name',
			'order'   => 'ASC',
			'return'  => 'ids',
		);

		if ( ! empty( $search ) ) {
			$args['s'] = $search;
		}

		$products = wc_get_products( $args );

		// Get total count
		$count_args          = $args;
		$count_args['limit'] = -1;
		$count_args['page']  = 1;
		unset( $count_args['limit'], $count_args['page'] );
		$total_count = count( wc_get_products( $count_args ) );

		$items = array_map(
			function ( $product_id ) {
				$product = wc_get_product( $product_id );
				return array(
					'value' => (string) $product_id,
					'label' => $product ? $product->get_name() : '',
				);
			},
			$products
		);

		$total_pages = ceil( $total_count / $per_page );

		return rest_ensure_response(
			array(
				'items'      => $items,
				'pagination' => array(
					'current_page' => $page,
					'per_page'     => $per_page,
					'total_items'  => (int) $total_count,
					'total_pages'  => $total_pages,
					'has_more'     => $page < $total_pages,
				),
			)
		);
	}
	public function track_email_open( \WP_REST_Request $request ) {
		$order_id = $request->get_param( 'order_id' );
		$email_id = $request->get_param( 'email_id' );

		if ( empty( $order_id ) || empty( $email_id ) ) {
			return 0;
		}

		$order_id = absint( $order_id );

		$order = \wc_get_order( $order_id );
		if ( ! $order ) {
			return 0;
		}

		$opened_at        = current_time( 'mysql' );
		$result_open      = QueueMetaModel::update_meta( $email_id, 'email_open', 'yes' );
		$result_opened_at = QueueMetaModel::update_meta( $email_id, 'email_opened_at', $opened_at );

		if ( ! $result_open || ! $result_opened_at ) {
			return 0;
		}

		return 1;
	}

	/**
	 * Track email clicked link
	 *
	 * @param \WP_REST_Request $request Request
	 * @return int
	 */
	public function track_email_clicked_link( \WP_REST_Request $request ) {
		$order_id = $request->get_param( 'order_id' );
		$email_id = $request->get_param( 'email_id' );
		$u        = $request->get_param( 'u' );

		$decrypted_u  = ! empty( $u ) ? Helpers::decrypt( $u ) : null;
		$redirect_url = $decrypted_u ? urldecode( esc_url_raw( $decrypted_u ) ) : ( ! empty( $u ) ? urldecode( esc_url_raw( $u ) ) : home_url() );

		if ( ! empty( $email_id ) && ! empty( $order_id ) ) {
			$order_id = absint( $order_id );
			$order    = \wc_get_order( $order_id );

			if ( $order ) {
				$clicked_at = current_time( 'mysql' );
				QueueMetaModel::update_meta( $email_id, 'email_clicked_link', 'yes' );
				QueueMetaModel::update_meta( $email_id, 'email_clicked_link_at', $clicked_at );
			}
		}

		header( 'Cache-Control', 'must-revalidate, no-cache, no-store, max-age=0, no-transform' );
		header( 'Pragma', 'no-cache' );
		header( 'Location: ' . $redirect_url );
		exit;
	}

	/**
	 * Get reviews
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function get_reviews( \WP_REST_Request $request ) {
		$time_period = $request->get_param( 'time_period' );

		$reviews = ReviewsModel::get_reviews( $time_period );
		return rest_ensure_response( $reviews );
	}

	/**
	 * Get the 5 most reviewed products
	 *
	 * @return \WP_REST_Response
	 */
	public function get_most_reviewed_products() {
		$products = ProductsModel::get_most_reviewed_products();
		return rest_ensure_response( $products );
	}

	/**
	 * Get analytics
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_REST_Response
	 */
	public function get_analytics( \WP_REST_Request $request ) {
		$time_period = $request->get_param( 'time_period' );

		$analytics = AnalysticsModel::get_analytics( $time_period );
		return rest_ensure_response( $analytics );
	}

	/**
	 * Mark reviewed
	 *
	 * @return \WP_REST_Response
	 */
	public function mark_reviewed() {
		$result = update_option( 'yayrev_reviewed', true );
		return rest_ensure_response( $result );
	}

	/**
	 * Permission callback
	 *
	 * @return bool
	 */
	public function permission_callback() {
		// return true;
		return current_user_can( 'manage_options' );
	}

	/**
	 * Public permission callback
	 *
	 * @return bool
	 */
	public function public_permission_callback() {
		return true;
	}
}
