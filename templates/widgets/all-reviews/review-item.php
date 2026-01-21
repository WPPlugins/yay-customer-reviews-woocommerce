<?php
/**
 * All Reviews Widget - Single Review Item
 *
 * @var YayRev\Models\Review $review Review object
 * @var bool $show_product Whether to show product info
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$rating = $review->get_rating();
$meta = $review->get_meta();
$product = $review->product ?? null;
$review_id = $review->get_id();
$product_id = $review->get_product_id();

// Get services for rendering
$rating_type_service = yayrev_container()->get(\YayRev\Services\RatingTypeService::class);
$media_service = yayrev_container()->get(\YayRev\Services\MediaService::class);
$display_service = yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class);
$settings = yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class);

$rating_type = $rating_type_service->get_for_product($product_id);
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
            <?php if ( ! empty( $product['image'] ) ) : ?>
            <a href="<?php echo esc_url($product['url']); ?>" class="yayrev-widget-review__product-image">
                <img width="30" height="30" src="<?php echo esc_url($product['image']); ?>" alt="<?php echo esc_attr($product['name']); ?>" />
            </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <header class="yayrev-widget-review__header">
        <div class="yayrev-widget-review__author">
            <?php if ($avatar_style === 'gravatar' && !$is_anonymous) : ?>
                <?php echo get_avatar($reviewer_email, 40, '', '', ['class' => 'yayrev-widget-review__avatar']); ?>
            <?php elseif ($avatar_style === 'initials') : ?>
                <span class="yayrev-widget-review__avatar yayrev-widget-review__avatar--initials">
                    <?php echo esc_html($display_service->get_avatar_initial($reviewer_name)); ?>
                </span>
            <?php endif; ?>
            <div class="yayrev-widget-review__author-info">
                <span class="yayrev-widget-review__author-name">
                    <?php echo esc_html($reviewer_name); ?>
                    <?php if ($show_review_count && $review_count > 0 && !$is_anonymous) : ?>
                        <span class="yayrev-widget-review__review-count">
                            <?php echo esc_html($display_service->format_review_count($review_count)); ?>
                        </span>
                    <?php endif; ?>
                </span>
                <?php if ($show_review_date) : ?>
                    <time class="yayrev-widget-review__date" datetime="<?php echo esc_attr($review->get_date()); ?>">
                        <?php echo esc_html(yayrev_format_date($review->get_date())); ?>
                    </time>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($rating > 0) : ?>
            <div class="yayrev-widget-review__rating" aria-label="<?php echo esc_attr(sprintf(__('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $rating)); ?>">
                <?php echo $rating_type_service->render_rating_html($rating, $rating_type, 'yayrev-widget-review-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($show_verified_badge && yayrev_is_verified_review($review_id)) : ?>
    <footer class="yayrev-widget-review__footer">
            <span class="yayrev-widget-review__badge yayrev-widget-review__badge--verified">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                </svg>
                <?php esc_html_e('Verified purchase', 'yay-customer-reviews-woocommerce'); ?>
            </span>
        </footer>
    <?php endif; ?>

    <?php if ($meta && $meta->get_title()) : ?>
        <h4 class="yayrev-widget-review__title">
            <?php echo esc_html($meta->get_title()); ?>
        </h4>
    <?php endif; ?>

    <div class="yayrev-widget-review__content">
        <?php echo wp_kses_post($review->get_content()); ?>
    </div>

    <?php if ($media_enabled) :
    // Get media from both old (_yayrev_images) and new (_yayrev_media_ids) meta keys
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
        // Prepare media data for lightbox JSON
        $placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');

        // Build rating type data for lightbox
        $wc_rating = (int) $rating;
        $display_level = $rating_type_service->wc_rating_to_level($wc_rating, $rating_type['levels']);
        $rating_type_data = [
            'id'          => $rating_type['id'],
            'type'        => $rating_type['type'],
            'levels'      => $rating_type['levels'],
            'displayMode' => $rating_type['display_mode'] ?? 'progressive',
            'icons'       => $rating_type_service->get_display_icons($rating_type),
            'labels'      => $rating_type_service->get_display_labels($rating_type),
            'showLabel'   => $rating_type['show_label'] ?? false,
            'displayLevel' => $display_level,
        ];

        $lightbox_media = [];
        foreach ($all_media as $item) {
            $is_video = !empty($item['is_video']);
            $lightbox_media[] = [
                'type'      => $is_video ? 'video' : 'image',
                'url'       => $item['full'],
                'thumbnail' => $is_video ? $placeholder_svg : $item['url'],
                'alt'       => $item['alt'] ?? '',
                'full'      => $item['full'],
                'review'    => [
                    'author'     => $review->get_author(),
                    'rating'     => $wc_rating,
                    'ratingType' => $rating_type_data,
                    'content'    => wp_strip_all_tags($review->get_content()),
                    'date'       => wp_date(get_option('date_format'), strtotime($review->get_date())),
                    'avatar'     => ['type' => 'gravatar', 'url' => get_avatar_url($review->get_author_email(), ['size' => 40])],
                    'verified'   => yayrev_is_verified_review($review_id),
                    'pinned'     => false,
                ],
            ];
        }
    ?>
        <div class="yayrev-review-media yayrev-widget-review__media" data-review-id="<?php echo esc_attr($review_id); ?>">
            <div class="yayrev-media-thumbnails">
                <?php foreach ($all_media as $index => $media) : ?>
                    <?php $is_video = !empty($media['is_video']); ?>
                    <div class="yayrev-media-thumb"
                         data-index="<?php echo esc_attr($index); ?>"
                         data-type="<?php echo $is_video ? 'video' : 'image'; ?>"
                         <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($media['full']); ?>"<?php endif; ?>>
                        <?php if ($is_video) : ?>
                            <div class="yayrev-video-thumb">
                                <img src="<?php echo esc_attr($placeholder_svg); ?>" alt="" loading="lazy" />
                                <span class="yayrev-play-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                        <polygon points="5,3 19,12 5,21"/>
                                    </svg>
                                </span>
                            </div>
                        <?php else : ?>
                            <img src="<?php echo esc_url($media['url']); ?>"
                                 alt="<?php echo esc_attr($media['alt'] ?: __('Review image', 'yay-customer-reviews-woocommerce')); ?>"
                                 loading="lazy" />
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <script type="application/json" class="yayrev-media-data">
        <?php echo wp_json_encode($lightbox_media); ?>
        </script>
    <?php endif; ?>
    <?php endif; // $media_enabled ?>

</article>
