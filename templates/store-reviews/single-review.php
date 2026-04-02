<?php
/**
 * Single Store Review Template
 *
 * @var \YayRev\Premium\StoreReviews\Models\StoreReview $review
 * @var \YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService|null $display_service
 * @var array $criteria_options
 */

defined('ABSPATH') || exit;

use YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService;

// Get display service if not provided
if (!isset($display_service) || !$display_service) {
    try {
        $display_service = yayrev_container()->get(StoreReviewDisplayService::class);
    } catch (\Exception $e) {
        $display_service = null;
    }
}

// Format author name based on settings
$author_name = $review->get_author_name();
if ($display_service) {
    $author_name = $display_service->format_author_name($author_name);
}

// Get avatar based on settings
$avatar_html = '';
if ($display_service) {
    $avatar_html = $display_service->get_avatar_html($review->get_author_email(), $author_name, 48);
} else {
    $avatar_html = get_avatar($review->get_author_email(), 48, '', '', ['class' => 'yayrev-store-review__avatar']);
}

// Check display settings
$show_verified = $display_service ? $display_service->should_show_verified() : true;
$show_date = $display_service ? $display_service->should_show_date() : true;
$show_review_count = $display_service ? $display_service->should_show_review_count() : false;

// Get review count if enabled
$review_count_html = '';
if ($show_review_count && $display_service) {
    $count = $display_service->get_reviewer_review_count($review->get_author_email());
    $review_count_html = $display_service->format_review_count($count);
}

// Format date
$date_html = '';
if ($show_date && $display_service) {
    $date_html = $display_service->format_date($review->get_created_at());
}
?>

<article class="yayrev-store-review" id="store-review-<?php echo esc_attr($review->get_id()); ?>">
    <header class="yayrev-store-review__header">
        <div class="yayrev-store-review__author">
            <?php echo $avatar_html; ?>
            <div class="yayrev-store-review__author-info">
                <span class="yayrev-store-review__author-name">
                    <?php echo esc_html($author_name); ?>
                    <?php if ($review_count_html) : ?>
                        <span class="yayrev-store-review__review-count"><?php echo esc_html($review_count_html); ?></span>
                    <?php endif; ?>
                </span>
                <?php if ($show_verified && $review->is_verified_buyer()) : ?>
                    <span class="yayrev-store-review__verified" title="<?php esc_attr_e('Verified Buyer', 'yay-customer-reviews-woocommerce'); ?>">
                        <svg viewBox="0 0 24 24" fill="currentColor" width="14" height="14">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                        </svg>
                        <?php esc_html_e('Verified', 'yay-customer-reviews-woocommerce'); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="yayrev-store-review__rating">
            <?php echo StoreReviewDisplayService::render_stars($review->get_overall_rating()); ?>
        </div>
    </header>

    <?php if ($review->get_title()) : ?>
        <h4 class="yayrev-store-review__title"><?php echo esc_html($review->get_title()); ?></h4>
    <?php endif; ?>

    <div class="yayrev-store-review__content">
        <?php echo wp_kses_post(nl2br(esc_html($review->get_content()))); ?>
    </div>

    <?php if ($review->is_incentivized()) : ?>
        <div class="yayrev-store-review__disclosure">
            <small><?php esc_html_e('This reviewer received an incentive for this review.', 'yay-customer-reviews-woocommerce'); ?></small>
        </div>
    <?php endif; ?>

    <?php
    $criteria = $review->get_criteria_ratings();
    if (!empty($criteria)) :
    ?>
        <div class="yayrev-store-review__criteria">
            <?php
            $criteria_map = isset($criteria_options) ? $criteria_options : [];
            foreach ($criteria as $key => $value) :
                $label = !empty($criteria_map[$key]['label'])
                    ? $criteria_map[$key]['label']
                    : ucfirst(str_replace('_', ' ', $key));
            ?>
                <span class="yayrev-store-review__criterion">
                    <span class="yayrev-store-review__criterion-label"><?php echo esc_html($label); ?>:</span>
                    <span class="yayrev-store-review__criterion-value"><?php echo (int) $value; ?>/5</span>
                </span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php
    $media_items = $review->get_media();
    if (!empty($media_items)) :
        // Prepare lightbox data
        $lightbox_data = [];
        $placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');

        // Build review data for lightbox panel
        $review_data = [
            'author'   => $author_name,
            'avatar'   => [
                'type' => 'gravatar',
                'url'  => get_avatar_url($review->get_author_email(), ['size' => 48]),
            ],
            'date'     => $date_html ?: date_i18n(get_option('date_format'), strtotime($review->get_created_at())),
            'rating'   => $review->get_overall_rating(),
            'verified' => $show_verified && $review->is_verified_buyer(),
            'title'    => $review->get_title(),
            'content'  => wp_kses_post(nl2br(esc_html($review->get_content()))),
        ];

        // Build lightbox media array
        foreach ($media_items as $media) {
            $is_video = $media->is_video();
            // For videos, let thumbnail be empty so JS can extract it via Canvas API
            // For images, always use the thumbnail URL
            $thumbnail = $is_video
                ? $media->get_thumbnail_url() // Empty string if no custom poster
                : ($media->get_thumbnail_url() ?: $media->get_full_url());

            $lightbox_data[] = [
                'type'      => $is_video ? 'video' : 'image',
                'url'       => $media->get_full_url(),
                'full'      => $media->get_full_url(),
                'thumbnail' => $thumbnail,
                'alt'       => $media->get_alt_text(),
                'review'    => $review_data,
            ];
        }
    ?>
        <div class="yayrev-review-media yayrev-store-review__media" data-review-id="<?php echo esc_attr($review->get_id()); ?>">
            <div class="yayrev-media-thumbnails">
                <?php foreach ($media_items as $index => $media) : ?>
                    <?php $is_video = $media->is_video(); ?>
                    <div class="yayrev-media-thumb"
                         data-index="<?php echo esc_attr($index); ?>"
                         data-type="<?php echo $is_video ? 'video' : 'image'; ?>"
                         <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($media->get_full_url()); ?>"<?php endif; ?>>
                        <?php if ($is_video) : ?>
                            <div class="yayrev-video-thumb">
                                <img src="<?php echo esc_attr($media->get_thumbnail_url() ?: $placeholder_svg); ?>" alt="" loading="lazy" width="80" height="80"/>
                                <span class="yayrev-play-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                        <polygon points="5,3 19,12 5,21"/>
                                    </svg>
                                </span>
                            </div>
                        <?php else : ?>
                            <img src="<?php echo esc_url($media->get_thumbnail_url()); ?>"
                                 alt="<?php echo esc_attr($media->get_alt_text() ?: __('Review image', 'yay-customer-reviews-woocommerce')); ?>"
                                 loading="lazy" width="80" height="80"/>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <script type="application/json" class="yayrev-media-data">
        <?php echo wp_json_encode($lightbox_data); ?>
        </script>
    <?php endif; ?>

    <?php if ($show_date && $date_html) : ?>
        <footer class="yayrev-store-review__footer">
            <time class="yayrev-store-review__date" datetime="<?php echo esc_attr($review->get_created_at()); ?>">
                <?php echo esc_html($date_html); ?>
            </time>
        </footer>
    <?php endif; ?>

    <?php if (!empty($review->get_replies())) : ?>
        <div class="yayrev-store-review__replies">
            <?php foreach ($review->get_replies() as $reply) : ?>
                <div class="yayrev-store-review__reply <?php echo !empty($reply->is_owner_reply()) ? 'yayrev-store-review__reply--owner' : ''; ?>">
                    <div class="yayrev-store-review__reply-header">
                        <strong class="yayrev-store-review__reply-author">
                            <?php if (!empty($reply->is_owner_reply())) : ?>
                                <?php esc_html_e('Store Response', 'yay-customer-reviews-woocommerce'); ?>
                            <?php else : ?>
                                <?php
                                $user = get_userdata($reply->get_user_id() ?? 0);
                                echo esc_html($user ? $user->display_name : __('User', 'yay-customer-reviews-woocommerce'));
                                ?>
                            <?php endif; ?>
                        </strong>
                        <time class="yayrev-store-review__reply-date">
                            <?php echo esc_html(human_time_diff(strtotime($reply->get_created_at()), current_time('timestamp'))); ?>
                            <?php esc_html_e('ago', 'yay-customer-reviews-woocommerce'); ?>
                        </time>
                    </div>
                    <div class="yayrev-store-review__reply-content">
                        <?php echo wp_kses_post(nl2br(esc_html($reply->get_content()))); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php do_action('yayrev_store_review_after_content', $review); ?>
</article>
