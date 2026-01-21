<?php

namespace YayRev\Admin;

use YayRev\Register\ScriptName;

class AdminMenu {

	public static $capability = 'manage_woocommerce';

	public static $position = 0;

	public static $menu_slug = 'yayrev';

	public function register() {

		add_action( 'admin_menu', array( $this, 'add_yayrev_menu' ), 10 );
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

		wp_localize_script(
			ScriptName::PAGE_SETTINGS,
			'yayrevData',
			array(
				'urls'                 => array(
					'images'    => YAYREV_PLUGIN_URL . 'assets/images',
					'pluginUrl' => YAYREV_PLUGIN_URL,
					'adminUrl'  => admin_url(),
					'restUrl'   => esc_url_raw( rest_url( 'yayrev/v1' ) ),
				),
				'restNonce'            => wp_create_nonce( 'wp_rest' ),
				'isOnboardingComplete' => (bool) get_option( 'yayrev_onboarding_complete', false ),
				'isDevMode' => defined('YAYREV_DEBUG') && YAYREV_DEBUG,
				'adminEmail' => wp_get_current_user()->user_email,
				'hasReviewed' => (bool) get_option( 'yayrev_has_reviewed', false ),
			)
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
