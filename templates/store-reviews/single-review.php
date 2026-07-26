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
    $avatar_html = yayrev_avatar_html([
        'email' => $review->get_author_email(),
        'name'  => $author_name,
        'size'  => 48,
        'style' => yayrev_get_setting('store_reviews.display_avatar_style', 'gravatar'),
        'class' => 'yayrev-store-review__avatar',
    ]);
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

// Format date (site-timezone fallback text; the localizer format key drives
// the browser-timezone rewrite in time-localizer.js)
$date_html = '';
$date_localizer_format = 'default';
if ($show_date && $display_service) {
    $date_html = $display_service->format_date($review->get_created_at());
    $date_localizer_format = $display_service->get_localizer_format();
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
                    <?php yayrev_verified_badge(); ?>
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

        // Store ratings follow the global rating type; provide its lightbox payload
        // so the gallery panel renders icons consistently with the store display.
        $rating_type_service = yayrev_container()->get(\YayRev\Services\RatingTypeService::class);
        $store_rating_type   = $rating_type_service->get_global();

        // Build review data for lightbox panel
        $review_data = [
            'author'     => $author_name,
            'avatar'     => yayrev_avatar_data([
                'email' => $review->get_author_email(),
                'name'  => $author_name,
                'size'  => 48,
                'style' => yayrev_get_setting('store_reviews.display_avatar_style', 'gravatar'),
            ]),
            'date'       => $date_html ?: date_i18n(get_option('date_format'), strtotime($review->get_created_at())),
            // Localizable markup for the lightbox panel (media-gallery.js
            // prefers dateHtml; the time-localizer rewrites it browser-local).
            'dateHtml'   => yayrev_time_tag($review->get_created_at_gmt(), [
                'format' => $date_localizer_format,
                'text'   => $date_html ?: date_i18n(get_option('date_format'), strtotime($review->get_created_at())),
            ]),
            'rating'     => $review->get_overall_rating(),
            'ratingType' => $rating_type_service->get_lightbox_payload($store_rating_type, (int) round($review->get_overall_rating())),
            'verified'   => $show_verified && $review->is_verified_buyer(),
            'title'      => $review->get_title(),
            'content'    => wp_kses_post(nl2br(esc_html($review->get_content()))),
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
        $items = array_map(function ($m) {
            return [
                'type'  => $m->is_video() ? 'video' : 'image',
                'thumb' => $m->get_thumbnail_url() ?: '',
                'full'  => $m->get_full_url(),
                'alt'   => $m->get_alt_text() ?: __('Review image', 'yay-customer-reviews-woocommerce'),
            ];
        }, $media_items);
        yayrev_media_thumbnails([
            'items'       => $items,
            'lightbox'    => $lightbox_data,
            'review_id'   => $review->get_id(),
            'extra_class' => 'yayrev-store-review__media',
            'thumb_size'  => 80,
        ]);
    endif;
    ?>

    <?php if ($show_date && $date_html) : ?>
        <footer class="yayrev-store-review__footer">
            <?php
            echo yayrev_time_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup.
                $review->get_created_at_gmt(),
                [
                    'format' => $date_localizer_format,
                    'class'  => 'yayrev-store-review__date',
                    'text'   => $date_html,
                ]
            );
            ?>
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
                        <?php
                        echo yayrev_time_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup.
                            $reply->get_created_at_gmt(),
                            [
                                'format' => 'relative',
                                'class'  => 'yayrev-store-review__reply-date',
                                'text'   => human_time_diff(strtotime($reply->get_created_at_gmt()), time()) . ' ' . __('ago', 'yay-customer-reviews-woocommerce'),
                            ]
                        );
                        ?>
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
