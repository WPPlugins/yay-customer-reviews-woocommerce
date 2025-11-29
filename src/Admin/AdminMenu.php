<?php

namespace YayRev\Admin;

use YayRev\Classes\Helpers;
use YayRev\Models\CouponModel;
use YayRev\Models\SettingsModel;
use YayRev\Register\ScriptName;
use YayRev\SingletonTrait;

class AdminMenu {

	use SingletonTrait;

	public static $capability = 'manage_woocommerce';

	public static $position = 0;

	public static $menu_slug = 'yayrev';

	protected function __construct() {
		add_action( 'admin_menu', array( $this, 'add_yayrev_menu' ), YAYREV_MENU_PRIORITY );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );

		// Remove Filebird UI style
		add_action(
			'admin_enqueue_scripts',
			function () {
				$screen = get_current_screen();
				if ( $screen && 'yaycommerce_page_' . self::$menu_slug === $screen->id ) {
					wp_dequeue_style( 'filebird-ui' );
				}
			},
			PHP_INT_MAX
		);
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
	}

	/**
	 * Register the YayMAil sub menu to WordPress YayCommerce menu.
	 */
	public function add_yayrev_menu() {
		$menu_args = array(
			'parent_slug' => 'yaycommerce',
			'page_title'  => __( 'YayReviews Settings', 'yay-customer-reviews-woocommerce' ),
			'menu_title'  => __( 'YayReviews', 'yay-customer-reviews-woocommerce' ),
			'capability'  => self::$capability,
			'menu_slug'   => self::$menu_slug,
			'function'    => array( $this, 'render_yayrev_page' ),
			'position'    => self::$position,
		);
		add_submenu_page( $menu_args['parent_slug'], $menu_args['page_title'], $menu_args['menu_title'], $menu_args['capability'], $menu_args['menu_slug'], $menu_args['function'], $menu_args['position'] );
	}

	/**
	 * Render the settings page
	 */
	public function render_yayrev_page() {
		?>
		<div class="wrap">
			<div style="display: none;">
				<?php
				wp_editor(
					'',
					'yayrev-wp-editor-placeholder',
					array(
						'quicktags'     => false,
						'media_buttons' => true,
						'tinymce'       => true,
					)
				);
				?>
			</div>
			<div id="yayrev-settings"></div>
		</div>
		<?php
	}

	public function admin_enqueue_scripts() {
		$screen    = get_current_screen();
		$screen_id = $screen ? $screen->id : '';

		if ( 'yaycommerce_page_' . self::$menu_slug !== $screen_id ) {
			return;
		}

		wp_enqueue_script( ScriptName::PAGE_SETTINGS );
		wp_enqueue_editor();

		yayrev_maybe_init_wc_mailer();

		$uneditabled_localized_data = array(
			'nonce'                 => wp_create_nonce( 'yayrev_nonce' ),
			'rest_nonce'            => wp_create_nonce( 'wp_rest' ),
			'rest_url'              => esc_url_raw( rest_url() ),
			'ajax_url'              => admin_url( 'admin-ajax.php' ),
			'plugin_url'            => YAYREV_PLUGIN_URL,
			'rest_base'             => YAYREV_REST_URL,
			'image_url'             => YAYREV_PLUGIN_URL . 'assets/admin/images',
			'currency_symbol'       => \get_woocommerce_currency_symbol(),
			'wc_settings_url'       => admin_url( 'admin.php?page=wc-settings&tab=products' ),
			'wc_reviews_url'        => admin_url( 'edit.php?post_type=product&page=product-reviews' ),
			'site_title'            => get_bloginfo( 'name' ),
			'upload_max_filesize'   => \wc_let_to_num( \ini_get( 'upload_max_filesize' ) ) / 1024,
			'admin_email'           => get_option( 'admin_email' ),
			'coupons'               => CouponModel::get_coupons(),
			'wizard_completed'      => get_option( 'yayrev_wizard_completed', false ),
			'is_wc_reviews_enabled' => \wc_reviews_enabled(),
			'reviewed'              => get_option( 'yayrev_reviewed', false ),
		);

		$filtered_localize_data = apply_filters(
			'yayrev_admin_localize_data',
			array(
				'data_settings'             => SettingsModel::get_all_settings(),
				'wc_email_settings'         => array(),
				'sample_email_placeholders' => array(),
			)
		);

		$localize_data = $uneditabled_localized_data;

		foreach ( $filtered_localize_data as $key => $value ) {
			if ( ! isset( $uneditabled_localized_data[ $key ] ) ) {
				$localize_data[ $key ] = $value;
			}
		}

		wp_localize_script(
			ScriptName::PAGE_SETTINGS,
			'yayReviews',
			$localize_data
		);

		wp_enqueue_style( ScriptName::STYLE_SETTINGS );
	}

	public function admin_body_class( $classes ) {
		if ( strpos( $classes, 'yay-ui' ) === false ) {
			$classes .= ' yay-ui';
		}
		return $classes;
	}
}
