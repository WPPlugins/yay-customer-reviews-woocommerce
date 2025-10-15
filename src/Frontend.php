<?php
namespace YayRev;

use YayRev\Classes\Helpers;
use YayRev\Models\SettingsModel;

class Frontend {

	use SingletonTrait;

	protected function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_enqueue_scripts' ) );
		add_filter( 'comments_template', array( $this, 'before_reviews_section' ), PHP_INT_MAX, 2 );
	}

	public function frontend_enqueue_scripts() {
		if ( ! is_product() ) {
			return;
		}

		$reviews_settings     = SettingsModel::get_settings( 'review' );
		$allowed_types        = $reviews_settings['media']['allowed_types'];
		$max_upload_files     = $reviews_settings['media']['max_files'];
		$max_upload_file_size = intval( $reviews_settings['media']['max_file_size'] );

		switch ( $allowed_types ) {
			case 'video_photo':
				$media_type_text = __( 'video or photo', 'yay-customer-reviews-woocommerce' );
				break;
			case 'only_video':
				$media_type_text = __( 'video', 'yay-customer-reviews-woocommerce' );
				break;
			case 'only_photo':
				$media_type_text = __( 'photo', 'yay-customer-reviews-woocommerce' );
				break;
		}

		$file_required_notice = sprintf(
			// translators: %s: media type (image or video, video, image)
			__( 'Please upload at least 1 %s.', 'yay-customer-reviews-woocommerce' ),
			$media_type_text
		);
		wp_enqueue_script( 'yayrev-script', YAYREV_PLUGIN_URL . 'assets/frontend/js/yayrev.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_script( 'yayrev-media-modal', YAYREV_PLUGIN_URL . 'assets/common/js/media-modal.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_script( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/common/js/tooltip.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_localize_script(
			'yayrev-script',
			'yayrev',
			array(
				'ajax_url'             => admin_url( 'admin-ajax.php' ),
				'nonce'                => wp_create_nonce( 'yayrev-nonce' ),
				'max_upload_files'     => $max_upload_files,
				'max_upload_file_size' => intval( $max_upload_file_size ),
				'texts'                => array(
					'verified_owner'                 => __( 'Verified owner', 'yay-customer-reviews-woocommerce' ),
					'gdpr_notice'                    => __( 'Please check GDPR checkbox.', 'yay-customer-reviews-woocommerce' ),
					'file_required_notice'           => $file_required_notice,
					// translators: %1$s: file name, %2$s: max allowed size
					'file_size_notice'               => __( 'The size of the file %1$s is too large; the maximum allowed size is %2$sKB.', 'yay-customer-reviews-woocommerce' ),
					// translators: %1$s: max allowed files
					'file_quantity_notice'           => __( 'You can only upload a maximum of %1$s files.', 'yay-customer-reviews-woocommerce' ),
					'review_title_max_length_notice' => __( 'The review title must be less than 60 characters.', 'yay-customer-reviews-woocommerce' ),
				),
			)
		);
		wp_enqueue_style( 'yayrev-style', YAYREV_PLUGIN_URL . 'assets/frontend/css/yayrev.css', array(), YAYREV_VERSION );
		wp_enqueue_style( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/common/css/tooltip.css', array(), YAYREV_VERSION );
		wp_enqueue_style( 'yayrev-common-styles', YAYREV_PLUGIN_URL . 'assets/common/css/common-styles.css', array(), YAYREV_VERSION );
	}

	public function before_reviews_section( $template ) {

		if ( get_post_type() !== 'product' ) {
			return $template;
		}

		global $render_before_reviews_check_point;

		if ( empty( $render_before_reviews_check_point ) ) {
			$render_before_reviews_check_point = true;
			return YAYREV_PLUGIN_PATH . 'views/frontend/before-reviews.php';
		}

		return $template;
	}
}
