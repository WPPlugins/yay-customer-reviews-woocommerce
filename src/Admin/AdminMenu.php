<?php

namespace YayRev\Admin;

defined( 'ABSPATH' ) || exit;

use YayRev\Register\ScriptName;

class AdminMenu {

	public static $position = 0;

	public static $menu_slug = 'yayreviews';

	public function register() {

		// Submenu is registered once via YayCommerce AdminShell (YayrevPluginAdapter).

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
	 * Callback for AdminShell menu registration (see YayrevPluginAdapter).
	 */
	public static function render_settings_page(): void {
		( new self() )->render_yayrev_page();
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
				// Known at render so the SPA can hide what the user can't do; REST is the gate.
				'caps'        => \YayRev\Support\Capabilities::payload(),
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
