<?php
/**
 * Store Review Form Template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/store-reviews/form.php
 *
 * @var int $vendor_id Vendor ID (0 for main store)
 * @var int $order_id Order ID
 * @var WC_Order $order Order object
 * @var string $token Review token
 * @var array $criteria Criteria options for ratings
 * @var string $store_name Store/vendor name
 * @var int $max_files Maximum images allowed
 * @var int $max_image_size Maximum image size in MB
 * @var int $max_video_size Maximum video size in MB
 * @var bool $allow_video Whether video uploads are allowed
 */

defined('ABSPATH') || exit;

$criteria_options = $criteria ?? [];
?>

<div class="yayrev-store-review-form" data-vendor="<?php echo esc_attr($vendor_id); ?>">
    <div class="yayrev-form-header">
        <h1><?php printf(esc_html__('Review %s', 'yay-customer-reviews-woocommerce'), esc_html($store_name)); ?></h1>
        <p class="yayrev-form-subtitle">
            <?php esc_html_e('Share your shopping experience to help other customers.', 'yay-customer-reviews-woocommerce'); ?>
        </p>
    </div>

    <form method="post" enctype="multipart/form-data" id="yayrev-store-review-form" class="yayrev-form">
        <?php wp_nonce_field('yayrev_store_review', 'yayrev_nonce'); ?>
        <input type="hidden" name="action" value="yayrev_submit_store_review">
        <input type="hidden" name="vendor_id" value="<?php echo esc_attr($vendor_id); ?>">
        <input type="hidden" name="order_id" value="<?php echo esc_attr($order_id); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">

        <!-- Overall Rating -->
        <div class="yayrev-field yayrev-overall-rating">
            <label class="yayrev-field-label">
                <?php esc_html_e('Overall Rating', 'yay-customer-reviews-woocommerce'); ?>
                <span class="required">*</span>
            </label>
            <div class="yayrev-star-rating" data-name="overall_rating">
                <div class="yayrev-stars">
                    <?php for ($i = 1; $i <= 5; $i++) : ?>
                        <input type="radio" name="overall_rating" value="<?php echo $i; ?>" id="overall_<?php echo $i; ?>">
                        <label for="overall_<?php echo $i; ?>" class="yayrev-star" data-value="<?php echo $i; ?>" title="<?php echo $i; ?> <?php echo _n('star', 'stars', $i, 'yay-customer-reviews-woocommerce'); ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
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
                                    <input type="radio" name="criteria[<?php echo esc_attr($key); ?>]" value="<?php echo $i; ?>" id="<?php echo esc_attr($key); ?>_<?php echo $i; ?>">
                                    <label for="<?php echo esc_attr($key); ?>_<?php echo $i; ?>" class="yayrev-star" data-value="<?php echo $i; ?>">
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
        <div class="yayrev-field">
            <label for="review_title" class="yayrev-field-label">
                <?php esc_html_e('Review Title', 'yay-customer-reviews-woocommerce'); ?>
            </label>
            <input type="text" name="title" id="review_title" class="yayrev-input" maxlength="255"
                placeholder="<?php esc_attr_e('Summarize your experience in a few words', 'yay-customer-reviews-woocommerce'); ?>">
        </div>

        <!-- Content -->
        <div class="yayrev-field">
            <label for="review_content" class="yayrev-field-label">
                <?php esc_html_e('Your Review', 'yay-customer-reviews-woocommerce'); ?>
                <span class="required">*</span>
            </label>
            <textarea name="content" id="review_content" class="yayrev-textarea" rows="5" required
                placeholder="<?php esc_attr_e('What did you like or dislike? How was the shipping and customer service?', 'yay-customer-reviews-woocommerce'); ?>"></textarea>
            <span class="yayrev-char-count"><span class="current">0</span> <?php esc_html_e('characters', 'yay-customer-reviews-woocommerce'); ?></span>
        </div>

        <!-- Media Upload -->
        <div class="yayrev-field yayrev-media-upload">
            <label class="yayrev-field-label"><?php esc_html_e('Add Photos/Videos (optional)', 'yay-customer-reviews-woocommerce'); ?></label>
            <div class="yayrev-dropzone" id="yayrev-store-review-dropzone">
                <input type="file" name="media[]" multiple
                    accept="image/jpeg,image/png,image/gif,image/webp<?php echo $allow_video ? ',video/mp4,video/webm,video/quicktime' : ''; ?>"
                    id="review_media" class="yayrev-file-input">
                <div class="yayrev-dropzone-content">
                    <svg class="yayrev-upload-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                        <polyline points="17 8 12 3 7 8"/>
                        <line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                    <p><?php esc_html_e('Drag & drop files or click to upload', 'yay-customer-reviews-woocommerce'); ?></p>
                    <small>
                        <?php
                        if ($allow_video) {
                            printf(
                                /* translators: 1: max files, 2: max image size in MB, 3: max video size in MB */
                                esc_html__('Max %1$d files. Images up to %2$dMB, videos up to %3$dMB.', 'yay-customer-reviews-woocommerce'),
                                $max_files,
                                $max_image_size,
                                $max_video_size
                            );
                        } else {
                            printf(
                                /* translators: 1: max files, 2: max image size in MB */
                                esc_html__('Max %1$d files. Images up to %2$dMB.', 'yay-customer-reviews-woocommerce'),
                                $max_files,
                                $max_image_size
                            );
                        }
                        ?>
                    </small>
                </div>
            </div>
            <div class="yayrev-preview" id="yayrev-media-preview"></div>
        </div>

        <!-- Order Info -->
        <div class="yayrev-order-info">
            <p>
                <span class="yayrev-order-label"><?php esc_html_e('Order:', 'yay-customer-reviews-woocommerce'); ?></span>
                <span class="yayrev-order-value">#<?php echo esc_html($order->get_order_number()); ?></span>
            </p>
        </div>

        <!-- Submit -->
        <div class="yayrev-field yayrev-submit">
            <button type="submit" class="yayrev-submit-btn" id="yayrev-submit-btn">
                <span class="yayrev-btn-text"><?php esc_html_e('Submit Review', 'yay-customer-reviews-woocommerce'); ?></span>
                <span class="yayrev-btn-loading" style="display:none;">
                    <svg class="yayrev-spinner" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" stroke-dasharray="60" stroke-dashoffset="20"/>
                    </svg>
                    <?php esc_html_e('Submitting...', 'yay-customer-reviews-woocommerce'); ?>
                </span>
            </button>
        </div>

        <!-- Success Message (hidden by default) -->
        <div class="yayrev-success-message" id="yayrev-success-message" style="display:none;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            <h2><?php esc_html_e('Thank You!', 'yay-customer-reviews-woocommerce'); ?></h2>
            <p><?php esc_html_e('Your review has been submitted successfully.', 'yay-customer-reviews-woocommerce'); ?></p>
            <a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>" class="yayrev-continue-btn">
                <?php esc_html_e('Continue Shopping', 'yay-customer-reviews-woocommerce'); ?>
            </a>
        </div>
    </form>
</div>
