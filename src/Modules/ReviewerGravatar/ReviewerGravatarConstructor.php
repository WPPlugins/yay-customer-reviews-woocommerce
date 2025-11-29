<?php

namespace YayRev\Modules\ReviewerGravatar;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\Models\SettingsModel;
use YayRev\Modules\AccountReview\AccountReviewConstructor;
use YayRev\SingletonTrait;

/**
 * Reviewer gravatar.
 *
 * @method static self instance()
 * @since 1.0.2
 */
class ReviewerGravatarConstructor implements ModuleSettingsInterface {

	use SingletonTrait;

	/**
	 * Form field names.
	 */
	const AVATAR_FIELD_NAME            = 'yayrev-avatar';
	const USE_CUSTOM_AVATAR_FIELD_NAME = 'yayrev-avatar-use-custom-avatar';

	/**
	 * Meta keys.
	 */
	const AVATAR_META_KEY            = 'yayrev_avatar';
	const USE_CUSTOM_AVATAR_META_KEY = 'yayrev_use_custom_avatar';

	protected function __construct() {

		/**
		 * Backend
		 */
		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );

		if ( ! SettingsModel::get_settings( 'reviewer_profile.enable_custom_avatar' ) ) {
			return;
		}

		add_filter( 'get_avatar_data', array( $this, 'alter_reviewer_avatar' ), 99, 2 );

		/**
		 * Frontend
		 */
		add_action( 'yayrev_account_review_settings_form', array( $this, 'add_gravatar_settings_to_account_review_settings_page' ) );
		add_action( 'template_redirect', array( $this, 'save_gravatar_settings' ) );
	}

	/**
	 * Add default settings.
	 *
	 * @param array $settings The settings.
	 * @return array The settings.
	 */
	public function add_default_settings( array $settings ): array {
		$settings['reviewer_profile']['enable_custom_avatar'] = false;
		return $settings;
	}

	/**
	 * Add gravatar settings to account review settings page.
	 */
	public function add_gravatar_settings_to_account_review_settings_page() {

		$user_id           = get_current_user_id();
		$use_custom_avatar = $this->use_custom_avatar( $user_id );
		$avatar_url        = $this->get_custom_avatar_url( $user_id );
		$gravatar_url      = $this->get_gravatar_url( $user_id );

		?>
		<div class="yayrev-avatar-settings">
			<h4><?php esc_html_e( 'Your gravatar', 'yay-customer-reviews-woocommerce' ); ?></h4>
			<div class="yayrev-avatar-gravatar-wrapper">
				<img src="<?php echo esc_url( $gravatar_url ); ?>" alt="<?php esc_attr_e( 'Avatar', 'yay-customer-reviews-woocommerce' ); ?>" />
			</div>
			<label class="yayrev-use-custom-avatar-wrapper">
				<input type="checkbox" name="<?php echo esc_attr( self::USE_CUSTOM_AVATAR_FIELD_NAME ); ?>" id="use-custom-avatar" value="1" <?php checked( $use_custom_avatar ); ?> />
				<?php esc_html_e( 'Use custom avatar', 'yay-customer-reviews-woocommerce' ); ?>
			</label>
			<label for="avatar" class="yayrev-select-avatar-wrapper <?php echo $use_custom_avatar ? '' : 'hidden'; ?>">
				<img class="yayrev-avatar-custom" width="100" height="100" src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php esc_attr_e( 'Avatar', 'yay-customer-reviews-woocommerce' ); ?>" />
				<input class="hidden" type="file" name="<?php echo esc_attr( self::AVATAR_FIELD_NAME ); ?>" id="avatar" accept="image/*" <?php disabled( ! $use_custom_avatar ); ?> />
			</label>
		</div>
		<?php
	}

	public function upload_file() {

		$overrides = array(
			'test_form' => false,
			'mimes'     => array(
				'jpg|jpeg|jpe' => 'image/jpeg',
				'gif'          => 'image/gif',
				'png'          => 'image/png',
				'bmp'          => 'image/bmp',
				'webp'         => 'image/webp',
			),
		);

		if ( ! function_exists( 'media_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$attachment_id = media_handle_upload( self::AVATAR_FIELD_NAME, 0, array(), $overrides );

		return $attachment_id;
	}

	/**
	 * Get the gravatar URL.
	 *
	 * @param int $user_id The user ID.
	 * @return string The gravatar URL.
	 */
	public function get_gravatar_url( $user_id ) {
		return get_avatar_url( $user_id );
	}

	/**
	 * Get the custom avatar URL.
	 *
	 * @param int $user_id The user ID.
	 * @return string The custom avatar URL.
	 */
	public function get_custom_avatar_url( $user_id ) {
		$media_id = get_user_meta( $user_id, self::AVATAR_META_KEY, true );
		if ( ! $media_id ) {
			return '';
		}
		return wp_get_attachment_image_url( $media_id, 'full' );
	}

	/**
	 * Get the reviewer avatar URL.
	 *
	 * @param int $user_id The user ID.
	 * @return string The reviewer avatar URL.
	 */
	public function get_reviewer_avatar_url( $user_id ) {
		$use_custom_avatar = $this->use_custom_avatar( $user_id );
		$avatar_url        = $this->get_custom_avatar_url( $user_id );
		if ( $use_custom_avatar && ! empty( $avatar_url ) ) {
			return $avatar_url;
		}
		return $this->get_gravatar_url( $user_id );
	}

	/**
	 * Check if the user has a custom avatar.
	 *
	 * @param int $user_id The user ID.
	 * @return bool True if the user has a custom avatar, false otherwise.
	 */
	public function use_custom_avatar( $user_id ) {
		return get_user_meta( $user_id, self::USE_CUSTOM_AVATAR_META_KEY, true );
	}

	/**
	 * Change reviewer avatar.
	 *
	 * @param array $avatar_data The avatar data.
	 * @param int $comment_id The comment ID.
	 * @return array The avatar data.
	 */
	public function alter_reviewer_avatar( $avatar_data, $comment_id ) {

		if ( ! yayrev_is_wc_review( $comment_id ) ) {
			return $avatar_data;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return $avatar_data;
		}

		$user_id = $comment->user_id;

		if ( ! $user_id ) {
			return $avatar_data;
		}

		$reviewer_avatar_url = $this->get_reviewer_avatar_url( $user_id );
		$avatar_data['url']  = $reviewer_avatar_url;

		return $avatar_data;
	}

	public function save_gravatar_settings() {
		if ( ! isset( $_POST[ AccountReviewConstructor::NONCE_FIELD ] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( $_POST[ AccountReviewConstructor::NONCE_FIELD ], AccountReviewConstructor::NONCE_ACTION ) ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		if ( isset( $_FILES[ self::AVATAR_FIELD_NAME ] ) ) {
			$avatar        = $_FILES[ self::AVATAR_FIELD_NAME ];
			$attachment_id = $this->upload_file( $avatar );
			if ( ! empty( $attachment_id ) ) {
				update_user_meta( $user_id, self::AVATAR_META_KEY, $attachment_id );
			}
		}

		update_user_meta( $user_id, self::USE_CUSTOM_AVATAR_META_KEY, boolval( intval( $_POST[ self::USE_CUSTOM_AVATAR_FIELD_NAME ] ?? 0 ) ) );

		wp_safe_redirect( \wc_get_account_endpoint_url( AccountReviewConstructor::REVIEW_SETTINGS_ROUTE ) );
		exit;
	}

}
