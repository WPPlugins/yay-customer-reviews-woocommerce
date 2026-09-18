<?php
/**
 * All Reviews Widget - Single Review Item
 *
 * @var YayRev\Models\Review $review Review object
 * @var bool $show_product Whether to show product info
 * @var bool $show_author Whether to show author info
 * @var bool $show_date Whether to show review date
 * @var bool $show_verified Whether to show verified badge
 * @var bool $show_badges Whether to show review badges
 * @var bool $show_media Whether to show media attachments
 * @var bool $show_topics Whether to show the "Also mentioned" topics line
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$show_topics = isset($show_topics) ? (bool) $show_topics : true;

$rating = $review->get_rating();
$meta = $review->get_meta();
$product = $review->product ?? null;
$review_id = $review->get_id();
$product_id = $review->get_product_id();

// Get services for rendering
$media_service = yayrev_container()->get(\YayRev\Services\MediaService::class);
$display_service = yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class);
$settings = yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class);

$rating_type = yayrev_rating_type($product_id);
$media_enabled = $media_service->is_enabled();

// Display settings
$show_verified_badge = (bool) $settings->get('display.show_verified_badge', true);
$show_review_count = $display_service->should_show_review_count();
$avatar_style = $display_service->get_avatar_style();

// Get formatted reviewer name (handles anonymous + name format)
$reviewer_name = $display_service->get_review_display_name($review_id);
$is_anonymous = $display_service->is_review_anonymous($review_id);

// Get review count for this reviewer
$reviewer_email = $review->get_author_email();
$review_count = $show_review_count ? $display_service->get_reviewer_review_count($reviewer_email) : 0;

$show_review_date = $display_service->should_show_review_date();

?>

<article class="yayrev-widget-review" data-review-id="<?php echo esc_attr($review_id); ?>">
    <?php if ($show_product && $product) : ?>
        <div class="yayrev-widget-review__product">
            <span class="yayrev-widget-review__product-label">
                <?php esc_html_e('Review for:', 'yay-customer-reviews-woocommerce'); ?>
            </span>
            <a href="<?php echo esc_url($product['url']); ?>"
               class="yayrev-widget-review__product-link">
                <?php echo esc_html($product['name']); ?>
            </a>
        </div>
    <?php endif; ?>

    <?php // Author/rating on the left, product thumbnail on the right, spanning both rows. ?>
    <div class="yayrev-widget-review__top">
        <div class="yayrev-widget-review__top-main">
        <header class="yayrev-widget-review__header">
            <?php if ($show_author || ($show_review_date && $show_date)) : ?>
            <div class="yayrev-widget-review__author">
                <?php if ($show_author): ?>
                    <?php echo yayrev_avatar_html([
                        'email' => $reviewer_email,
                        'name'  => $reviewer_name,
                        'size'  => 32,
                        'style' => ($avatar_style === 'gravatar' && $is_anonymous) ? 'none' : $avatar_style,
                        'class' => 'yayrev-widget-review__avatar',
                    ]); ?>
                <?php endif; ?>
                <div class="yayrev-widget-review__author-info">
                    <?php if ($show_author): ?>
                    <span class="yayrev-widget-review__author-name">
                        <?php echo esc_html($reviewer_name); ?>
                        <?php if ($show_review_count && $review_count > 0 && !$is_anonymous) : ?>
                            <span class="yayrev-widget-review__review-count">
                                <?php echo esc_html($display_service->format_review_count($review_count)); ?>
                            </span>
                        <?php endif; ?>
                    </span>
                    <?php endif;?>
                    <?php if ($show_review_date && $show_date) : ?>
                        <?php echo yayrev_time_tag($review->get_date(), ['class' => 'yayrev-widget-review__date']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php ?>
        </header>

        <div class="yayrev-widget-review__rating-row">
            <?php if ($rating > 0) : ?>
                <div class="yayrev-widget-review__rating" aria-label="<?php echo esc_attr(sprintf(__('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $rating)); ?>">
                    <?php echo yayrev_rating_html($rating, $rating_type, 'yayrev-widget-review-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            <?php endif; ?>
            <?php if ($show_verified && $show_verified_badge && yayrev_is_verified_review($review_id)) : 
                yayrev_verified_badge();
            endif; ?>
        </div>

        </div><?php // .yayrev-widget-review__top-main ?>

        <?php if ($show_product && $product && ! empty($product['image'])) : ?>
            <a href="<?php echo esc_url($product['url']); ?>" class="yayrev-widget-review__product-image">
                <img src="<?php echo esc_url($product['image']); ?>" alt="<?php echo esc_attr($product['name']); ?>" loading="lazy" />
            </a>
        <?php endif; ?>
    </div><?php // .yayrev-widget-review__top ?>

    <?php if ($meta && $meta->get_title()) : ?>
        <h4 class="yayrev-widget-review__title">
            <?php echo esc_html($meta->get_title()); ?>
        </h4>
    <?php endif; ?>

    <div class="yayrev-widget-review__content">
        <?php echo wp_kses_post($review->get_content()); ?>
    </div>

    <?php if ($show_media && $media_enabled) :
    // Get media from meta keys
    $images = yayrev_get_review_images($review_id, 'thumbnail');
    $media_ids = $meta ? $meta->get_media_ids() : [];

    // Merge media from both sources (avoid duplicates)
    $all_media = [];
    $seen_ids = [];

    // Add images from old meta key
    foreach ($images as $image) {
        if (!in_array($image['id'], $seen_ids, true)) {
            $all_media[] = $image;
            $seen_ids[] = $image['id'];
        }
    }

    // Add media from new meta key
    foreach ($media_ids as $media_id) {
        if (!in_array($media_id, $seen_ids, true)) {
            $is_video = wp_attachment_is('video', $media_id);
            $full = wp_get_attachment_url($media_id);
            $url = $is_video ? $full : wp_get_attachment_image_url($media_id, 'thumbnail');
            if ($url) {
                $all_media[] = [
                    'id'       => $media_id,
                    'url'      => $url,
                    'full'     => $full,
                    'alt'      => get_post_meta($media_id, '_wp_attachment_image_alt', true),
                    'is_video' => $is_video,
                ];
                $seen_ids[] = $media_id;
            }
        }
    }

    if (!empty($all_media)) :
        // Use centralized MediaService for consistent lightbox data
        $lightbox_media = $media_service->get_review_media($review_id, true);
        $items = array_map(function ($m) {
            $is_video = !empty($m['is_video']);
            return [
                'type'  => $is_video ? 'video' : 'image',
                'thumb' => $is_video ? '' : $m['url'],
                'full'  => $m['full'] ?? '',
                'alt'   => $m['alt'] ?: __('Review image', 'yay-customer-reviews-woocommerce'),
            ];
        }, $all_media);
        yayrev_media_thumbnails([
            'items'       => $items,
            'lightbox'    => $lightbox_media,
            'review_id'   => $review_id,
            'extra_class' => 'yayrev-widget-review__media',
        ]);
    endif;
    endif; // $media_enabled
    ?>

    <?php if ($show_topics) : do_action('yayrev_widget_review_after_content', (int) $review_id); endif; ?>

    <?php ?>

</article>
