<?php

namespace YayRev\Modules\AccountReview;

use YayRev\SingletonTrait;

/**
 * Main class for account review module
 *
 * @method static AccountReviewConstructor get_instance()
 */
class AccountReviewConstructor {

	use SingletonTrait;

	/**
	 * Nonce field
	 */
	const NONCE_FIELD  = 'yayrev_account_review_nonce';
	const NONCE_ACTION = 'yayrev_account_review_nonce_action';

	/**
	 * Review route
	 */
	const REVIEW_SETTINGS_ROUTE = 'review-settings';

	protected function __construct() {

		/**
		 * Manage frontend page endpoint
		 */
		add_action( 'init', array( $this, 'add_endpoints' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'init', array( $this, 'maybe_flush_rules' ), 20 );

		/**
		 * Manage review page in WooCommerce account page
		 */
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_account_menu_item' ) );
		add_action( 'woocommerce_account_' . self::REVIEW_SETTINGS_ROUTE . '_endpoint', array( $this, 'render_account_review_settings_page' ) );

		/**
		 * Enqueue scripts
		 */
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Add route to query vars
	 *
	 * @param array $query_vars The query vars.
	 * @return array The query vars.
	 */
	public function add_query_vars( $query_vars ) {
		$query_vars[ self::REVIEW_SETTINGS_ROUTE ] = self::REVIEW_SETTINGS_ROUTE;
		return $query_vars;
	}

	/**
	 * Register query var
	 *
	 * @param array $query_vars The query vars.
	 * @return array The query vars.
	 */
	public function register_query_var( $query_vars ) {
		$query_vars[] = self::REVIEW_SETTINGS_ROUTE;
		return $query_vars;
	}

	/**
	 * Add rewrite endpoint
	 */
	public function add_endpoints() {
		add_rewrite_endpoint( self::REVIEW_SETTINGS_ROUTE, EP_ROOT | EP_PAGES );
	}

	/**
	 * Flush rewrite rules
	 */
	public function maybe_flush_rules() {
		if ( get_option( 'yayrev_flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
			delete_option( 'yayrev_flush_rewrite_rules' );
		}
	}

	/**
	 * Check if the current page is the account review page
	 *
	 * @return bool True if the current page is the account review page, false otherwise.
	 */
	public static function is_account_review_settings_page() {
		return \is_account_page() && \is_wc_endpoint_url( self::REVIEW_SETTINGS_ROUTE );
	}

	/**
	 * Check if the account review page has content
	 *
	 * @return bool True if the account review page has content, false otherwise.
	 */
	public static function has_review_settings_content() {
		return has_action( 'yayrev_account_review_settings_form' );
	}

	/**
	 * Render the account review settings page
	 */
	public function render_account_review_settings_page() { ?>
		<h1><?php esc_html_e( 'Review settings', 'yay-customer-reviews-woocommerce' ); ?></h1>
		<?php if ( self::has_review_settings_content() ) : ?>
			<form action="" method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
					<?php do_action( 'yayrev_account_review_settings_form' ); ?>
				<button class="woocommerce-Button button wp-element-button" type="submit"><?php esc_html_e( 'Save changes', 'yay-customer-reviews-woocommerce' ); ?></button>
			</form>
		<?php else : ?>
			<?php esc_html_e( 'Coming soon', 'yay-customer-reviews-woocommerce' ); ?>
		<?php endif; ?>
			<?php
	}

	/**
	 * Add account menu item to WooCommerce account page
	 *
	 * @param array $items The account menu items.
	 * @return array The account menu items.
	 */
	public function add_account_menu_item( $items ) {

		$items = array_slice( $items, 0, 1, true ) + array( self::REVIEW_SETTINGS_ROUTE => __( 'Review settings', 'yay-customer-reviews-woocommerce' ) ) + array_slice( $items, 1, null, true );
		return $items;
	}

	/**
	 * Enqueue scripts
	 */
	public function enqueue_scripts() {

		if ( ! self::is_account_review_settings_page() ) {
			return;
		}

		wp_enqueue_style( 'yayrev-account-review-settings', YAYREV_PLUGIN_URL . 'assets/frontend/css/account-review-settings.css', array(), YAYREV_VERSION );
		wp_enqueue_script( 'yayrev-account-review-settings', YAYREV_PLUGIN_URL . 'assets/frontend/js/account-review-settings.js', array( 'jquery' ), YAYREV_VERSION, true );
	}
}
