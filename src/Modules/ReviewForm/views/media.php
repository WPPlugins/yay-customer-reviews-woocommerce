<?php

/**
 * Pass data:
 * - enable
 * - required
 * - allowed_types
 * - max_file_size
 * - max_files
 * - field_label
 * - field_description
 * - allowed_types
 */

defined( 'ABSPATH' ) || exit;

use YayRev\Constants\BaseConstants;
use YayRev\Modules\ReviewForm\ReviewMedia;

$video_mime_types = array_map(
	function ( $extension ) {
		return 'video/' . $extension;
	},
	BaseConstants::SUPPORTED_VIDEO_EXTENSIONS
);
$photo_mime_types = array_map(
	function ( $extension ) {
		return 'image/' . $extension;
	},
	BaseConstants::SUPPORTED_PHOTO_EXTENSIONS
);

$accept_mime_types = $photo_mime_types;

if ( 'video_photo' === $allowed_types ) {
	$accept_mime_types = array_merge( $video_mime_types, $photo_mime_types );
}
if ( 'only_video' === $allowed_types ) {
	$accept_mime_types = $video_mime_types;
}

$accept = implode( ',', $accept_mime_types );
?>
<div class="yayrev-upload-media">
	<?php if ( ! empty( $field_label ) ) : ?>
		<label class="yayrev-upload-media__label" for="yayrev-file-input"><?php echo esc_html( $field_label ); ?><?php echo $required ? '&nbsp;<span class="required">*</span>' : ''; ?></label>
	<?php endif; ?>
	<!-- Upload area -->
	<div class="yayrev-upload-button"
		data-accept="<?php echo esc_attr( $accept ); ?>"	
		onclick="document.getElementById('yayrev-file-input').click();" ondragover="event.preventDefault(); this.classList.add('border-blue-500');"
		ondragleave="this.classList.remove('border-blue-500');"
		ondrop="event.preventDefault(); this.classList.remove('border-blue-500'); handleFileDrop(event);"
	>
	    <div class="yayrev-upload-button__content">
			<svg width="20" height="19" viewBox="0 0 20 19" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M1.5 6.66015C1.5 1.99902 2.49616 1 7.14396 1H12.8559C17.5037 1 18.4999 1.99902 18.4999 6.66015V12.3885C18.4999 17.0496 17.5037 18.0486 12.8559 18.0486H7.14396C2.49616 18.0486 1.5 17.0496 1.5 12.3885V6.66015Z" stroke="#5A6D80" stroke-width="1.5"/>
				<path d="M14.7264 13.7887L10.6874 9.73816C7.40092 6.44224 5.99214 6.44224 2.70565 9.73816L1.5 10.9473" stroke="#5A6D80" stroke-width="1.5" stroke-linecap="round"/>
				<path d="M18.5001 11.1061C16.5232 9.58732 15.1736 9.80065 13.0205 11.7461" stroke="#5A6D80" stroke-width="1.5" stroke-linecap="round"/>
				<path d="M15.4628 5.31237C15.7754 5.50831 15.7754 5.96375 15.4628 6.15969L13.1265 7.62406C12.7935 7.83278 12.3609 7.59341 12.3609 7.2004L12.3609 4.27166C12.3609 3.87865 12.7935 3.63928 13.1265 3.848L15.4628 5.31237Z" fill="#5A6D80"/>
			</svg>
			<span><?php printf(esc_html__( 'Drop photos/videos here, or %sclick%s to upload', 'yay-customer-reviews-woocommerce' ), '<strong>', '</strong>'); ?></span>
		</div>
		<?php if ( ! empty( $field_description ) ) : ?>
			<span class="yayrev-upload-media__description yayrev-description-text"><?php echo esc_html( $field_description ); ?></span>
		<?php endif; ?>
		<div class="loading-state">
			<span class="loading-icon"></span>
			<span><?php echo esc_html__( 'Uploading...', 'yay-customer-reviews-woocommerce' ); ?></span>
		</div>
	</div>
	<div class="yayrev-upload-media__upload-list">
		<!-- Thumbnails will be inserted here by JS -->
	</div>
	<input type="file" name="<?php echo esc_attr( ReviewMedia::FORM_FIELD_NAME ); ?>[]" accept="<?php echo esc_attr( $accept ); ?>" multiple class="sr-only" id="yayrev-file-input" <?php echo $required ? 'required' : ''; ?>>
</div>
