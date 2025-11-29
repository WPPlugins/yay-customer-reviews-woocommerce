<?php

namespace YayRev\Constants;

/**
 * Base constants
 */
class BaseConstants {

	/**
	 * Video thumbnail URL
	 */
	const VIDEO_THUMBNAIL_URL = YAYREV_PLUGIN_URL . 'assets/frontend/img/video-thumbnail.png';

	/**
	 * Supported video extensions
	 */
	const SUPPORTED_VIDEO_EXTENSIONS = array(
		'mp4',
		'avi',
		'mov',
		'wmv',
		'flv',
		'mkv',
		'webm',
		'quicktime',
	);

	/**
	 * Supported photo extensions
	 */
	const SUPPORTED_PHOTO_EXTENSIONS = array(
		'gif',
		'jpeg',
		'jpg',
		'png',
		'webp',
		'bmp',
	);

	/**
	 * Review status pending
	 */
	const REVIEW_STATUS_PENDING  = '0';
	const REVIEW_STATUS_APPROVED = '1';
	const REVIEW_STATUS_REJECTED = '2';

	/**
	 * Review comment type
	 */
	const REVIEW_COMMENT_TYPE = 'review';

	/**
	 * Basic 5-star rating type ID
	 */
	const BASIC_5_STAR = 'basic-5-star';
}
