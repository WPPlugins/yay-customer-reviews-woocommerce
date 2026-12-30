<?php
/**
 * Review Form Widget - Form Fields
 *
 * @var WC_Product                            $product         Product object
 * @var array                                 $config          JS config for the form
 * @var bool                                  $show_title      Show title field (from admin settings)
 * @var bool                                  $show_media      Show media upload (from admin settings)
 * @var bool                                  $is_guest            Is the current user a guest
 * @var bool                                  $guest_allowed       Are guest reviews allowed
 * @var bool                                  $guest_name_required Is guest name required
 * @var bool                                  $guest_email_required Is guest email required
 * @var \YayRev\Services\ReviewService        $review_service    Review service instance
 * @var \YayRev\Services\ReviewDisplayService $display_service   Display service instance
 * @var \YayRev\Services\MediaService         $media_service     Media service instance
 * @var array                                 $purchase_options  Purchase variation options
 * @var bool                                  $purchase_required Whether purchase selection is required
 * @var int                                   $selected_order_item_id Preselected order item ID
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$validation = $config['validation'];
$rating_type = $config['ratingType'];
?>

<form class="yayrev-review-form__form<?php echo ($config['formStyle'] ?? 'classic') === 'steps' ? ' yayrev-review-form--steps' : ''; ?>" method="post" data-product-name="<?php echo esc_attr($product->get_name()); ?>" novalidate>
    <input type="hidden" name="product_id" value="<?php echo esc_attr($product->get_id()); ?>">

    <?php ?>

    <?php // Purchase selector (logged-in users) ?>
    <?php if (!empty($purchase_options)) :
        yayrev_get_template('review-form/purchase-variation.php', [
            'options'          => $purchase_options,
            'selected'         => absint($selected_order_item_id ?? 0),
            'required'         => $purchase_required,
        ] + yayrev_container()->get(\YayRev\Services\ReviewPurchaseService::class)->get_dropdown_texts());
        foreach ($purchase_options as $purchase_option) {
            $option_review = !empty($purchase_option['reviewed']) ? get_comment((int) $purchase_option['review_id']) : null;
            if ($option_review instanceof WP_Comment) {
                echo yayrev_container()->get(\YayRev\Hooks\ReviewFormHooks::class)->render_already_reviewed($option_review, __('You already reviewed this option', 'yay-customer-reviews-woocommerce'), (int) $purchase_option['order_item_id']); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template
            }
        }
    endif; ?>

    <?php // Rating selector - uses shared rating input component ?>
    <div class="yayrev-form-field yayrev-form-field--rating" data-yayrev-step="rating">
        <label>
            <?php esc_html_e('Your rating', 'yay-customer-reviews-woocommerce'); ?>
            <?php if ($config['ratingRequired']) : ?>
                <span class="required" aria-hidden="true">*</span>
            <?php endif; ?>
        </label>
        <?php if (!empty($config['criteria'])) : ?>
            <?php wp_enqueue_style('yayrev-rating-criteria'); ?>
            <?php
            yayrev_get_template('rating-criteria/criteria-inputs.php', [
                'criteria'        => $config['criteria'],
                'required'        => $config['ratingRequired'],
                'instance_prefix' => 'rating-' . $product->get_id() . '-',
            ]);
            ?>
        <?php else : ?>
            <?php
            yayrev_get_template('components/rating-input.php', [
                'rating_type' => $rating_type,
                'name'        => 'rating',
                'required'    => $config['ratingRequired'],
                'instance_id' => 'rating-' . $product->get_id(),
            ]);
            ?>
        <?php endif; ?>
        <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
    </div>

    <?php // Title field ?>
    <?php if ($show_title && $validation['title']['enabled']) : ?>
        <p class="yayrev-form-field yayrev-form-field--title" data-yayrev-step="write">
            <label for="yayrev_widget_title_<?php echo esc_attr($product->get_id()); ?>">
                <?php esc_html_e('Review Title', 'yay-customer-reviews-woocommerce'); ?>
                <?php if ($validation['title']['required']) : ?>
                    <span class="required" aria-hidden="true">*</span>
                <?php else : ?>
                    <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
                <?php endif; ?>
            </label>
            <input type="text"
                   id="yayrev_widget_title_<?php echo esc_attr($product->get_id()); ?>"
                   name="title"
                   class="yayrev-input yayrev-title-input"
                   <?php if ($validation['title']['maxLength'] > 0) : ?>
                       maxlength="<?php echo esc_attr($validation['title']['maxLength']); ?>"
                       data-max-length="<?php echo esc_attr($validation['title']['maxLength']); ?>"
                   <?php endif; ?>
                   placeholder="<?php echo esc_attr($review_service->get_title_placeholder()); ?>"
                   <?php echo $validation['title']['required'] ? 'required' : ''; ?>>
            <?php if ($validation['title']['maxLength'] > 0) : ?>
                <span class="yayrev-char-count">
                    <span class="yayrev-current-count">0</span> / <?php echo esc_html($validation['title']['maxLength']); ?>
                </span>
            <?php endif; ?>
            <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
        </p>
    <?php endif; ?>

    <?php // Content field ?>
    <?php if ($validation['content']['enabled']) : ?>
        <p class="yayrev-form-field yayrev-form-field--content" data-yayrev-step="write">
            <label for="yayrev_widget_content_<?php echo esc_attr($product->get_id()); ?>">
                <?php esc_html_e('Your review', 'yay-customer-reviews-woocommerce'); ?>
                <?php if ($validation['content']['required']) : ?>
                    <span class="required" aria-hidden="true">*</span>
                <?php else : ?>
                    <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
                <?php endif; ?>
            </label>
            <textarea id="yayrev_widget_content_<?php echo esc_attr($product->get_id()); ?>"
                      name="content"
                      class="yayrev-input yayrev-content-input"
                      rows="5"
                      <?php if ($validation['content']['minLength'] > 0) : ?>
                          data-min-length="<?php echo esc_attr($validation['content']['minLength']); ?>"
                      <?php endif; ?>
                      <?php if ($validation['content']['maxLength'] > 0) : ?>
                          maxlength="<?php echo esc_attr($validation['content']['maxLength']); ?>"
                          data-max-length="<?php echo esc_attr($validation['content']['maxLength']); ?>"
                      <?php endif; ?>
                      <?php echo $validation['content']['required'] ? 'required' : ''; ?>></textarea>
            <?php if ($validation['content']['maxLength'] > 0) : ?>
                <span class="yayrev-char-count">
                    <span class="yayrev-current-count">0</span> / <?php echo esc_html($validation['content']['maxLength']); ?>
                </span>
            <?php endif; ?>
            <?php if ($validation['content']['minLength'] > 0 && !$validation['content']['required']) : ?>
                <span class="yayrev-hint">
                    <?php
                    printf(
                        esc_html__('If provided, review must be at least %d characters.', 'yay-customer-reviews-woocommerce'),
                        $validation['content']['minLength']
                    );
                    ?>
                </span>
            <?php endif; ?>
            <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
        </p>
    <?php endif; ?>

    <?php // Topic pills (Pro), right under the review text ?>
    <?php do_action('yayrev_review_topics_fields', $product); ?>

    <?php // Media upload ?>
    <?php if ($show_media && $config['mediaEnabled']) : ?>
        <div class="yayrev-form-field yayrev-form-field--media" data-yayrev-step="media">
            <div class="yayrev-media-upload-wrapper">
                <?php
                yayrev_get_template('review-form/media-upload.php', [
                    'accept'         => $media_service->get_accept_attribute(),
                    'max_files'      => $media_service->get_max_file_count(),
                    'image_allowed'  => $media_service->is_image_allowed(),
                    'video_allowed'  => $media_service->is_video_allowed(),
                    'image_settings' => $media_service->get_image_settings(),
                    'video_settings' => $media_service->get_video_settings(),
                ]);
                ?>
            </div>
            <input type="hidden" name="media_ids" value="">
        </div>
    <?php endif; ?>

    <?php // Guest name/email fields ?>
    <?php
    $guest_name_required  = $guest_name_required ?? true;
    $guest_email_required = $guest_email_required ?? true;
    if ($is_guest && $guest_allowed) :
        // Check WordPress setting for cookies consent checkbox
        $show_cookies_opt_in = (bool) get_option('show_comments_cookies_opt_in', false);
        // Get cookie hash for reading saved values
        $cookie_hash = defined('COOKIEHASH') ? COOKIEHASH : md5(get_site_url());
        $saved_author = isset($_COOKIE['comment_author_' . $cookie_hash]) ? wp_unslash($_COOKIE['comment_author_' . $cookie_hash]) : '';
        $saved_email = isset($_COOKIE['comment_author_email_' . $cookie_hash]) ? wp_unslash($_COOKIE['comment_author_email_' . $cookie_hash]) : '';
    ?>
        <div class="yayrev-review-form__guest-fields" data-yayrev-step="about"
             data-cookie-hash="<?php echo esc_attr($cookie_hash); ?>"
             data-show-cookies-opt-in="<?php echo $show_cookies_opt_in ? '1' : '0'; ?>">
            <p class="yayrev-form-field yayrev-form-field--name">
                <label for="yayrev_author_name_<?php echo esc_attr($product->get_id()); ?>">
                    <?php esc_html_e('Name', 'yay-customer-reviews-woocommerce'); ?>
                    <?php if ($guest_name_required) : ?>
                        <span class="required" aria-hidden="true">*</span>
                    <?php else : ?>
                        <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
                    <?php endif; ?>
                </label>
                <input type="text"
                       id="yayrev_author_name_<?php echo esc_attr($product->get_id()); ?>"
                       name="author_name"
                       class="yayrev-input"
                       value="<?php echo esc_attr($saved_author); ?>"
                       <?php echo $guest_name_required ? 'required' : ''; ?>
                       autocomplete="name">
                <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
            </p>
            <p class="yayrev-form-field yayrev-form-field--email">
                <label for="yayrev_author_email_<?php echo esc_attr($product->get_id()); ?>">
                    <?php esc_html_e('Email', 'yay-customer-reviews-woocommerce'); ?>
                    <?php if ($guest_email_required) : ?>
                        <span class="required" aria-hidden="true">*</span>
                    <?php else : ?>
                        <span class="optional">(<?php esc_html_e('optional', 'yay-customer-reviews-woocommerce'); ?>)</span>
                    <?php endif; ?>
                </label>
                <input type="email"
                       id="yayrev_author_email_<?php echo esc_attr($product->get_id()); ?>"
                       name="author_email"
                       class="yayrev-input"
                       value="<?php echo esc_attr($saved_email); ?>"
                       <?php echo $guest_email_required ? 'required' : ''; ?>
                       autocomplete="email">
                <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
            </p>
            <?php if ($show_cookies_opt_in) : ?>
                <p class="yayrev-form-field yayrev-form-field--cookies">
                    <label class="yayrev-checkbox-label">
                        <input type="checkbox"
                               id="yayrev_cookies_consent_<?php echo esc_attr($product->get_id()); ?>"
                               name="wp-comment-cookies-consent"
                               class="yayrev-checkbox yayrev-cookies-consent"
                               value="yes">
                        <span class="yayrev-checkbox-text">
                            <?php esc_html_e('Save my name and email in this browser for the next time I review.', 'yay-customer-reviews-woocommerce'); ?>
                        </span>
                    </label>
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php // GDPR checkbox ?>
    <?php if ($validation['gdpr']['enabled']) : ?>
        <p class="yayrev-form-field yayrev-form-field--gdpr" data-yayrev-step="confirm">
            <label class="yayrev-checkbox-label">
                <input type="checkbox"
                       name="gdpr_consent"
                       class="yayrev-checkbox"
                       <?php echo $validation['gdpr']['required'] ? 'required' : ''; ?>>
                <span class="yayrev-checkbox-text"><?php echo wp_kses_post($review_service->get_gdpr_text()); ?></span>
            </label>
            <span class="yayrev-error-message" role="alert" aria-live="polite" style="display: none;"></span>
        </p>
    <?php endif; ?>

    <?php // Anonymous checkbox ?>
    <?php if ($display_service->is_anonymous_allowed()) : ?>
        <p class="yayrev-form-field yayrev-form-field--anonymous" data-yayrev-step="confirm">
            <label class="yayrev-checkbox-label">
                <input type="checkbox" name="anonymous" class="yayrev-checkbox">
                <span class="yayrev-checkbox-text"><?php printf(esc_html__('Post this review anonymously (your name will be shown as "%s")', 'yay-customer-reviews-woocommerce'), esc_html($display_service->get_anonymous_text())); ?></span>
            </label>
        </p>
    <?php endif; ?>

    <?php // Submit button ?>
    <p class="yayrev-form-field yayrev-form-field--submit" data-yayrev-step="confirm">
        <button type="submit" class="button yayrev-submit-button">
            <?php esc_html_e('Submit review', 'yay-customer-reviews-woocommerce'); ?>
        </button>
    </p>
    <p class="yayrev-form-footnote"><?php esc_html_e('Your email address will not be published.', 'yay-customer-reviews-woocommerce'); ?></p>

    <?php // General error message area ?>
    <div class="yayrev-review-form__error" role="alert" aria-live="assertive" style="display: none;"></div>
    <div class="yayrev-review-form__loading" style="display: none;">
        <div class="yayrev-review-form__spinner"></div>
        <span><?php esc_html_e('Submitting...', 'yay-customer-reviews-woocommerce'); ?></span>
    </div>
</form>
