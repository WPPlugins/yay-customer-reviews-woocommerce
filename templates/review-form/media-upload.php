<?php
/**
 * Review form media upload template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-form/media-upload.php
 *
 * @var string $accept        Accept attribute for file input
 * @var int    $max_files     Maximum files allowed
 * @var bool   $image_allowed Whether images are allowed
 * @var bool   $video_allowed Whether videos are allowed
 * @var array  $image_settings Image upload settings
 * @var array  $video_settings Video upload settings
 */

defined('ABSPATH') || exit;

$help_text_parts = [];

if ($image_allowed) {
    $help_text_parts[] = sprintf(
        __('Images: up to %d files, max %dMB each', 'yay-customer-reviews-woocommerce'),
        $image_settings['max_count'],
        $image_settings['max_size_mb']
    );
}

if ($video_allowed) {
    $help_text_parts[] = sprintf(
        __('Videos: up to %d files, max %dMB each, %d sec max', 'yay-customer-reviews-woocommerce'),
        $video_settings['max_count'],
        $video_settings['max_size_mb'],
        $video_settings['max_duration_seconds']
    );
}

$help_text = implode(' | ', $help_text_parts);

// Name only what the store accepts (Settings → Media → Allowed Media Types).
if ($image_allowed && !$video_allowed) {
    $upload_label = __('Add Photos', 'yay-customer-reviews-woocommerce');
} elseif ($video_allowed && !$image_allowed) {
    $upload_label = __('Add Videos', 'yay-customer-reviews-woocommerce');
} else {
    $upload_label = __('Add Photos/Videos', 'yay-customer-reviews-woocommerce');
}

// A page can render this field more than once (inline review form + popup/slider
// widget), so the file input needs a unique id for its label to stay correct.
// Everything else is targeted by class - see assets/js/frontend/media-upload.js.
$field_id = wp_unique_id('yayrev_media_');
?>

<div class="yayrev-media-upload-field" data-yayrev-step="media">
    <label for="<?php echo esc_attr($field_id); ?>">
        <?php echo esc_html($upload_label); ?>
        <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
    </label>

    <div class="yayrev-upload-area">
        <div class="yayrev-upload-dropzone">
            <div class="yayrev-upload-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                    <polyline points="17,8 12,3 7,8"/>
                    <line x1="12" y1="3" x2="12" y2="15"/>
                </svg>
            </div>
            <p class="yayrev-upload-text">
                <?php esc_html_e('Drag & drop files here or', 'yay-customer-reviews-woocommerce'); ?>
                <span class="yayrev-upload-browse"><?php esc_html_e('browse', 'yay-customer-reviews-woocommerce'); ?></span>
            </p>
            <p class="yayrev-upload-help"><?php echo esc_html($help_text); ?></p>
        </div>

        <input
            type="file"
            id="<?php echo esc_attr($field_id); ?>"
            name="yayrev_media[]"
            class="yayrev-file-input"
            accept="<?php echo esc_attr($accept); ?>"
            multiple
            data-max-files="<?php echo esc_attr($max_files); ?>"
        />
    </div>

    <div class="yayrev-preview-container" style="display: none;">
        <div class="yayrev-preview-grid"></div>
    </div>

    <span class="yayrev-error-message" style="display: none;"></span>
</div>
