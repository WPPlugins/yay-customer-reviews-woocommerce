<?php

namespace YayRev;

use YayRev\Admin\AdminMenu;

class Admin {

	use SingletonTrait;

	protected function __construct() {
		AdminMenu::get_instance();

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_filter( 'plugin_action_links_' . YAYREV_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_author_links' ), 10, 2 );
	}

	public function admin_enqueue_scripts() {
		if ( ! yayrev_is_single_review_page() ) {
			return;
		}

		wp_enqueue_script( 'yayrev-media-modal', YAYREV_PLUGIN_URL . 'assets/common/js/media-modal.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_style( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/common/css/tooltip.css', array(), YAYREV_VERSION );
		wp_enqueue_script( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/common/js/tooltip.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_style( 'yayrev-common-styles', YAYREV_PLUGIN_URL . 'assets/common/css/common-styles.css', array(), YAYREV_VERSION );
	}

	public function add_plugin_action_links( $links ) {
		array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=yayrev-settings' ) . '">' . __( 'Settings', 'yay-customer-reviews-woocommerce' ) . '</a>' );
		return $links;
	}

	public function add_plugin_author_links( $links, $file ) {
		if ( YAYREV_PLUGIN_BASENAME === $file ) {
			$links[] = '<a href="https://docs.yaycommerce.com/yayreviews/getting-started/introduction" target="_blank">' . __( 'Docs', 'yay-customer-reviews-woocommerce' ) . '</a>';
			$links[] = '<a href="https://yaycommerce.com/support/" target="_blank">' . __( 'Support', 'yay-customer-reviews-woocommerce' ) . '</a>';
		}
		return $links;
	}

}
