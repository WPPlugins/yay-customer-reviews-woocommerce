<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\Models\SettingsModel;
use YayRev\Interfaces\ReviewExtraFieldInterface;
use YayRev\SingletonTrait;

class ReviewMedia implements ReviewExtraFieldInterface {

	use SingletonTrait;

	const META_KEY = 'yayrev_files';

	const FORM_FIELD_NAME = 'yayrev_media';

	protected function __construct() {

		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );

		add_filter( 'yayrev_review_form_fields', array( $this, 'register_field' ) );
		add_action( 'comment_post', array( $this, 'save_field_data' ) );

		/**
		 * Render media list in frontend single review
		 */
		add_action( 'woocommerce_review_after_comment_text', array( $this, 'render_media_list' ) );

		/**
		 * Add media meta box in admin single review page
		 */
		add_action( 'add_meta_boxes', array( $this, 'add_review_meta_boxes' ), 30 );
	}

	public function register_field( $form_fields ) {
		$media_settings = SettingsModel::get_settings( 'review.media' );
		$is_enable      = $media_settings['enable'];
		if ( ! $is_enable ) {
			return $form_fields;
		}
		$form_fields['review_media'] = yayrev_get_template_html(
			'media.php',
			$media_settings,
			__DIR__ . '/views/'
		);
		return $form_fields;
	}

	/**
	 * Save the review media
	 *
	 * @param int $comment_id The comment id.
	 */
	public function save_field_data( $comment_id ) {

		if ( ! yayrev_is_wc_review( $comment_id ) ) {
			return;
		}

		if ( ! ReviewFormConstructor::verify_nonce() ) {
			return;
		}

		/**
		 * Check if media upload is enabled
		 */
		$enable_media_upload = SettingsModel::get_settings( 'review.media.enable' );
		if ( ! $enable_media_upload ) {
			return;
		}

		if ( ! isset( $_FILES[ self::FORM_FIELD_NAME ] ) || empty( $_FILES[ self::FORM_FIELD_NAME ] ) ) {
			return;
		}

		$files = array();
		foreach ( $_FILES[ self::FORM_FIELD_NAME ] as $key => $file ) {
			$files[ $key ] = array_map(
				in_array( $key, array( 'error', 'size' ), true ) ? 'intval' : 'sanitize_text_field',
				$file
			);
		}

		/**
		 * Check if the number of files is greater than the maximum allowed
		 */
		$total_files         = count( $files['name'] );
		$max_upload_file_qty = SettingsModel::get_settings( 'reviews.max_upload_file_qty' );
		if ( ! empty( $max_upload_file_qty ) && $total_files > $max_upload_file_qty ) {
			return;
		}

		$max_upload_file_size = SettingsModel::get_settings( 'review.media.max_file_size' ) * 1000;//converts to byte

		include_once ABSPATH . 'wp-admin/includes/image.php';
		include_once ABSPATH . 'wp-admin/includes/file.php';
		include_once ABSPATH . 'wp-admin/includes/media.php';

		$paths = array();
		for ( $i = 0; $i < $total_files; $i++ ) {
			// Get file information
			$file = array(
				'name'     => $files['name'][ $i ],
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
			if ( $file['size'] > $max_upload_file_size ) {
				//file's to large
				continue;
			}
			if ( UPLOAD_ERR_OK === $file['error'] ) {
				// Upload the file to WordPress
				$movefile = wp_handle_upload( $file, array( 'test_form' => false ) );

				// Check for upload errors
				if ( isset( $upload['error'] ) ) {
					if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
						error_log( "Failed to upload image: {$file['name']}. Error: " . $upload['error'] . "\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					}
					continue;
				}
				$uploads  = wp_upload_dir();
				$filename = basename( $movefile['url'] );
				$paths[]  = $uploads['subdir'] . "/$filename";
			}
		}
		add_comment_meta( $comment_id, self::META_KEY, $paths );
	}

	/**
	 * Render media list
	 *
	 * @param object $comment The comment object.
	 */
	public function render_media_list( $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return;
		}

		$files = get_comment_meta( $comment->comment_ID, self::META_KEY, true );
		if ( ! is_array( $files ) ) {
			return;
		}

		if ( count( $files ) === 0 ) {
			return;
		}

		yayrev_get_template_html(
			'media-list.php',
			array(
				'files'   => $files,
				'comment' => $comment,
			),
			__DIR__ . '/views/',
			true
		);
	}

	/**
	 * Add media meta box in admin single review page
	 */
	public function add_review_meta_boxes() {

		if ( ! yayrev_is_single_review_page() ) {
			return;
		}

		add_meta_box( 'woocommerce-rating-yayrev-media', __( 'Media', 'yay-customer-reviews-woocommerce' ), array( $this, 'render_media_list' ), 'comment', 'normal', 'high' );
	}

	/**
	 * Add media settings to default
	 */
	public function add_default_settings( $settings ) {
		$settings['review']['media'] = array(
			'enable'            => true,
			'required'          => false,
			'allowed_types'     => 'video_photo',
			'max_file_size'     => 2000,
			'max_files'         => '',
			'field_label'       => 'Upload media',
			'field_description' => 'You can upload jpg/png & video (maximum 2000Kbs)',
		);
		return $settings;
	}

}
