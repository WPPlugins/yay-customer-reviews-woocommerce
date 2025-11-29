<?php
/**
 * Template for displaying review media
 *
 * @var array $files Array of media files
 * @var object $comment Comment object
 */

defined( 'ABSPATH' ) || exit;

use YayRev\Constants\BaseConstants;
use YayRev\Modules\ReviewForm\ReviewTitle;

$uploads = wp_upload_dir();
?>

<div class="yayrev-review__media-list">
	<?php
	foreach ( $files as $key => $file ) :
		$extension  = pathinfo( $file, PATHINFO_EXTENSION );
		$media_type = in_array( strtolower( $extension ), BaseConstants::SUPPORTED_VIDEO_EXTENSIONS ) ? 'video' : 'image';
		?>
		<div class="yayrev-review__media-item yayrev-media-card" data-comment-id="<?php echo esc_attr( $comment->comment_ID ); ?>" data-index="<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $media_type ); ?>">
			<div class="yayrev-media-card-wrapper">
				<div class="yayrev-media-card-inner">
					<?php if ( 'video' === $media_type ) : ?>
						<?php
						/* @codingStandardsIgnoreStart */
						 ?>
						<img class="yayrev-media-card__video-thumbnail" src="<?php echo esc_url( YAYREV_PLUGIN_URL . 'assets/frontend/img/video-thumbnail.png' ); ?>" data-src="<?php echo esc_url( $uploads['baseurl'] . $file ); ?>" alt="video_thumbnail" />
						<?php /* @codingStandardsIgnoreEnd */ ?>
						<div class="yayrev-media-card__video-details"></div>
					<?php else : ?>
						<?php
						/* @codingStandardsIgnoreStart */
						 ?>
						<img src="<?php echo esc_url( $uploads['baseurl'] . $file ); ?>" alt="Media preview" data-src="<?php echo esc_url( $uploads['baseurl'] . $file ); ?>" />
						<?php /* @codingStandardsIgnoreEnd */ ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>
