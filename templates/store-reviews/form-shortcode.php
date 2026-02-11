<?php
/**
 * Store Review Form Shortcode Template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/store-reviews/form-shortcode.php
 *
 * @var int $vendor_id Vendor ID (0 for main store)
 * @var string $store_name Store/vendor name
 * @var string $form_title Form title
 * @var bool $show_form_title Whether to show form title
 * @var string $redirect_url URL to redirect after submission
 * @var array $criteria Criteria options for ratings
 * @var bool $is_logged_in Whether user is logged in
 * @var string $user_name User display name
 * @var string $user_email User email
 * @var int $order_id Order ID (if available)
 * @var bool $media_enabled Whether media uploads are enabled
 * @var int $max_files Maximum images allowed
 * @var int $max_image_size Maximum image size in MB
 * @var int $max_video_size Maximum video size in MB
 * @var bool $allow_video Whether video uploads are allowed
 * @var bool $show_title_field Whether to show title field
 * @var bool $show_recommend Whether to show recommend field
 * @var bool $allow_guest Whether guest reviews are allowed
 */

defined('ABSPATH') || exit;

$criteria_options = $criteria ?? [];
$form_id = 'yayrev-store-review-form-' . uniqid();
?>

<div class="yayrev-store-review-form yayrev-shortcode-form" data-vendor="<?php echo esc_attr($vendor_id); ?>">
    <?php if ($show_form_title) : ?>
        <div class="yayrev-form-header">
            <h3 class="yayrev-form-title"><?php echo esc_html($form_title); ?></h3>
            <?php if ($store_name) : ?>
                <p class="yayrev-form-subtitle">
                    <?php printf(esc_html__('Share your experience with %s', 'yay-customer-reviews-woocommerce'), esc_html($store_name)); ?>
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="<?php echo esc_attr($form_id); ?>" class="yayrev-form yayrev-shortcode-review-form">
        <?php wp_nonce_field('yayrev_store_review_form', 'yayrev_nonce'); ?>
        <input type="hidden" name="action" value="yayrev_submit_store_review_form">
        <input type="hidden" name="vendor_id" value="<?php echo esc_attr($vendor_id); ?>">
        <input type="hidden" name="order_id" value="<?php echo esc_attr($order_id); ?>">
        <?php if ($redirect_url) : ?>
            <input type="hidden" name="redirect_url" value="<?php echo esc_url($redirect_url); ?>">
        <?php endif; ?>

        <!-- Guest User Fields -->
        <?php if (!$is_logged_in && $allow_guest) : ?>
            <div class="yayrev-guest-fields">
                <div class="yayrev-field">
                    <label for="<?php echo esc_attr($form_id); ?>_name" class="yayrev-field-label">
                        <?php esc_html_e('Your Name', 'yay-customer-reviews-woocommerce'); ?>
                        <span class="required">*</span>
                    </label>
                    <input type="text" name="author_name" id="<?php echo esc_attr($form_id); ?>_name"
                        class="yayrev-input" required maxlength="100"
                        placeholder="<?php esc_attr_e('Enter your name', 'yay-customer-reviews-woocommerce'); ?>">
                </div>

                <div class="yayrev-field">
                    <label for="<?php echo esc_attr($form_id); ?>_email" class="yayrev-field-label">
                        <?php esc_html_e('Email Address', 'yay-customer-reviews-woocommerce'); ?>
                        <span class="required">*</span>
                    </label>
                    <input type="email" name="author_email" id="<?php echo esc_attr($form_id); ?>_email"
                        class="yayrev-input" required maxlength="255"
                        placeholder="<?php esc_attr_e('Enter your email', 'yay-customer-reviews-woocommerce'); ?>">
                    <p class="yayrev-field-hint"><?php esc_html_e('Your email will not be published.', 'yay-customer-reviews-woocommerce'); ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Overall Rating -->
        <div class="yayrev-field yayrev-overall-rating">
            <label class="yayrev-field-label">
                <?php esc_html_e('Overall Rating', 'yay-customer-reviews-woocommerce'); ?>
                <span class="required">*</span>
            </label>
            <div class="yayrev-star-rating" data-name="overall_rating">
                <div class="yayrev-stars">
                    <?php for ($i = 1; $i <= 5; $i++) : ?>
                        <input type="radio" name="overall_rating" value="<?php echo $i; ?>"
                            id="<?php echo esc_attr($form_id); ?>_overall_<?php echo $i; ?>">
                        <label for="<?php echo esc_attr($form_id); ?>_overall_<?php echo $i; ?>"
                            class="yayrev-star" data-value="<?php echo $i; ?>"
                            title="<?php echo $i; ?> <?php echo _n('star', 'stars', $i, 'yay-customer-reviews-woocommerce'); ?>">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                            </svg>
                        </label>
                    <?php endfor; ?>
                </div>
                <span class="yayrev-rating-text"></span>
            </div>
        </div>

        <!-- Criteria Ratings -->
        <?php if (!empty($criteria_options)) : ?>
            <div class="yayrev-criteria-section">
                <p class="yayrev-criteria-title"><?php esc_html_e('Rate specific aspects (optional)', 'yay-customer-reviews-woocommerce'); ?></p>

                <?php foreach ($criteria_options as $key => $option_data) : 
                    $label = $option_data['label'];
                    $enabled = $option_data['enabled'];
                    if (!$enabled) {
                        continue;
                    }
                    ?>
                    <div class="yayrev-field yayrev-criteria-rating">
                        <label class="yayrev-field-label"><?php echo esc_html($label); ?></label>
                        <div class="yayrev-star-rating yayrev-star-rating-small" data-name="criteria[<?php echo esc_attr($key); ?>]">
                            <div class="yayrev-stars">
                                <?php for ($i = 1; $i <= 5; $i++) : ?>
                                    <input type="radio" name="criteria[<?php echo esc_attr($key); ?>]" value="<?php echo $i; ?>"
                                        id="<?php echo esc_attr($form_id); ?>_<?php echo esc_attr($key); ?>_<?php echo $i; ?>">
                                    <label for="<?php echo esc_attr($form_id); ?>_<?php echo esc_attr($key); ?>_<?php echo $i; ?>"
                                        class="yayrev-star" data-value="<?php echo $i; ?>">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                        </svg>
                                    </label>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Title -->
        <?php if ($show_title_field) : ?>
            <div class="yayrev-field">
                <label for="<?php echo esc_attr($form_id); ?>_title" class="yayrev-field-label">
                    <?php esc_html_e('Review Title', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <input type="text" name="title" id="<?php echo esc_attr($form_id); ?>_title"
                    class="yayrev-input" maxlength="255"
                    placeholder="<?php esc_attr_e('Summarize your experience', 'yay-customer-reviews-woocommerce'); ?>">
            </div>
        <?php endif; ?>

        <!-- Content -->
        <div class="yayrev-field">
            <label for="<?php echo esc_attr($form_id); ?>_content" class="yayrev-field-label">
                <?php esc_html_e('Your Review', 'yay-customer-reviews-woocommerce'); ?>
                <span class="required">*</span>
            </label>
            <textarea name="content" id="<?php echo esc_attr($form_id); ?>_content"
                class="yayrev-textarea" rows="4" required
                placeholder="<?php esc_attr_e('Share your experience...', 'yay-customer-reviews-woocommerce'); ?>"></textarea>
            <span class="yayrev-char-count"><span class="current">0</span> <?php esc_html_e('characters', 'yay-customer-reviews-woocommerce'); ?></span>
        </div>

        <!-- Recommend -->
        <?php if ($show_recommend) : ?>
            <div class="yayrev-field yayrev-recommend-field">
                <label class="yayrev-field-label">
                    <?php esc_html_e('Would you recommend this store?', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <div class="yayrev-recommend-options">
                    <label class="yayrev-recommend-option">
                        <input type="radio" name="recommend" value="1">
                        <span class="yayrev-recommend-btn yayrev-recommend-yes">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/>
                            </svg>
                            <?php esc_html_e('Yes', 'yay-customer-reviews-woocommerce'); ?>
                        </span>
                    </label>
                    <label class="yayrev-recommend-option">
                        <input type="radio" name="recommend" value="0">
                        <span class="yayrev-recommend-btn yayrev-recommend-no">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"/>
                            </svg>
                            <?php esc_html_e('No', 'yay-customer-reviews-woocommerce'); ?>
                        </span>
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <!-- Media Upload -->
        <?php if ($media_enabled) : ?>
            <div class="yayrev-field yayrev-media-upload">
                <label class="yayrev-field-label"><?php esc_html_e('Add Photos/Videos (optional)', 'yay-customer-reviews-woocommerce'); ?></label>
                <div class="yayrev-dropzone" id="<?php echo esc_attr($form_id); ?>_dropzone">
                    <input type="file" name="media[]" multiple
                        accept="image/jpeg,image/png,image/gif,image/webp<?php echo $allow_video ? ',video/mp4,video/webm,video/quicktime' : ''; ?>"
                        id="<?php echo esc_attr($form_id); ?>_media" class="yayrev-file-input">
                    <div class="yayrev-dropzone-content">
                        <svg class="yayrev-upload-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="17 8 12 3 7 8"/>
                            <line x1="12" y1="3" x2="12" y2="15"/>
                        </svg>
                        <p><?php esc_html_e('Drag & drop or click to upload', 'yay-customer-reviews-woocommerce'); ?></p>
                        <small>
                            <?php
                            if ($allow_video) {
                                printf(
                                    esc_html__('Max %1$d files. Images up to %2$dMB, videos up to %3$dMB.', 'yay-customer-reviews-woocommerce'),
                                    $max_files,
                                    $max_image_size,
                                    $max_video_size
                                );
                            } else {
                                printf(
                                    esc_html__('Max %1$d files. Images up to %2$dMB.', 'yay-customer-reviews-woocommerce'),
                                    $max_files,
                                    $max_image_size
                                );
                            }
                            ?>
                        </small>
                    </div>
                </div>
                <div class="yayrev-preview" id="<?php echo esc_attr($form_id); ?>_preview"></div>
            </div>
        <?php endif; ?>

        <!-- Submit -->
        <div class="yayrev-field yayrev-submit">
            <button type="submit" class="yayrev-submit-btn">
                <span class="yayrev-btn-text"><?php esc_html_e('Submit Review', 'yay-customer-reviews-woocommerce'); ?></span>
                <span class="yayrev-btn-loading" style="display:none;">
                    <svg class="yayrev-spinner" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" stroke-dasharray="60" stroke-dashoffset="20"/>
                    </svg>
                    <?php esc_html_e('Submitting...', 'yay-customer-reviews-woocommerce'); ?>
                </span>
            </button>
        </div>

        <!-- Success Message -->
        <div class="yayrev-success-message" style="display:none;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            <h3><?php esc_html_e('Thank You!', 'yay-customer-reviews-woocommerce'); ?></h3>
            <p><?php esc_html_e('Your review has been submitted successfully.', 'yay-customer-reviews-woocommerce'); ?></p>
        </div>

        <!-- Error Message -->
        <div class="yayrev-error-message" style="display:none;">
            <p class="yayrev-error-text"></p>
        </div>
    </form>
</div>
