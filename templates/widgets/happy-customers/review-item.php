<?php
/**
 * Happy Customers Widget - Single Review Item (product or store)
 *
 * Three-column layout: author aside | review body (rating, content, votes, product card) | media.
 * Media markup keeps the media-gallery.js lightbox contract
 * (.yayrev-review-media > .yayrev-media-thumb + .yayrev-media-data JSON).
 *
 * @var array $item  ['type' => 'product'|'store', 'data' => Review|StoreReview]
 * @var bool $show_author
 * @var bool $show_date
 * @var bool $show_verified
 * @var bool $show_badges
 * @var bool $show_media
 * @var bool $show_votes
 * @var bool $show_topics Whether to show the "Topics in this review" topics line (product reviews only)
 * @var array|null $related Related reviews button: ['show' => bool, 'count' => ?int, 'signals' => ?string] (product reviews only)
 * @var bool $show_replies Whether to show store/vendor replies beneath the review
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$type   = $item['type'];
$review = $item['data'];

$settings        = yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class);
$display_service = yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class);
$media_service   = yayrev_container()->get(\YayRev\Services\MediaService::class);
$media_enabled   = $media_service->is_enabled();
$show_votes      = isset($show_votes) ? (bool) $show_votes : true;
$show_topics     = isset($show_topics) ? (bool) $show_topics : true;
$show_replies    = isset($show_replies) ? (bool) $show_replies : false;

if ($type === 'product') {
    /* ---- Product review ---- */
    $review_id    = $review->get_id();
    $rating       = $review->get_rating();
    $meta         = $review->get_meta();
    $product      = $review->product ?? null;
    $author_name  = $display_service->get_review_display_name($review_id);
    $author_real_name = $review->get_author(); // multicolour avatar tone key
    $author_email = $review->get_author_email();
    $is_anonymous = $display_service->is_review_anonymous($review_id);
    $date         = $review->get_date();
    $title        = $meta ? $meta->get_title() : '';
    $content      = $review->get_content();
    $is_verified  = yayrev_is_verified_review($review_id);
    $has_reward   = $meta ? $meta->has_reward() : false;
    $subject_name = $product ? $product['name'] : '';
    $subject_url  = $product ? $product['url'] : '';
    $subject_img  = $product ? $product['image'] : '';

    $rating_type_service = yayrev_container()->get(\YayRev\Services\RatingTypeService::class);
    $rating_type         = $rating_type_service->get_for_product($review->get_product_id());
    $rating_html         = $rating_type_service->render_rating_html($rating, $rating_type, 'yayrev-widget-review-rating');
    $review_url          = \YayRev\Hooks\SingleReviewHooks::get_review_url($review->get_id());
} else {
    /* ---- Store review ---- */
    $review_id    = 'store-' . $review->get_id();
    $rating       = $review->get_overall_rating();
    $author_name  = $review->get_author_name();
    $author_real_name = $author_name; // multicolour avatar tone key, before formatting
    // Store reviews follow Store Reviews → Display → Name Format.
    if (class_exists(\YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService::class)) {
        $author_name = yayrev_container()->get(\YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService::class)->format_author_name($author_name);
    }
    $author_email = $review->get_author_email();
    $is_anonymous = false;
    // GMT so yayrev_format_date() (UTC-input) matches the product branch's comment_date_gmt.
    $date         = $review->get_created_at_gmt();
    $title        = $review->get_title();
    $content      = $review->get_content();
    $is_verified  = $review->is_verified_buyer();
    $has_reward   = false;
    $subject_name = get_bloginfo('name');
    $subject_url  = home_url();
    $subject_img  = '';

    // Store reviews are not tied to a product, so they follow the global rating type.
    $rating_type_service = yayrev_container()->get(\YayRev\Services\RatingTypeService::class);
    $rating_html         = $rating_type_service->render_rating_html($rating, $rating_type_service->get_global(), 'yayrev-widget-review-rating');
    $review_url          = \YayRev\Premium\StoreReviews\Hooks\StoreSingleReviewHooks::get_review_url($review->get_id());
}

// Store reviews use their own avatar-style setting, not the global product one.
$avatar_style        = $type === 'store'
    ? $settings->get('store_reviews.display_avatar_style', 'gravatar')
    : $display_service->get_avatar_style();
$show_verified_badge = (bool) $settings->get('display.show_verified_badge', true);
?>

<article class="yayrev-widget-review yayrev-hc__review" data-review-id="<?php echo esc_attr($review_id); ?>" data-review-type="<?php echo esc_attr($type); ?>">

    <div class="yayrev-hc__review-aside">
        <?php if ($show_author || $show_date) : ?>
            <div class="yayrev-hc__author">
                <?php if ($show_author) : ?>
                    <?php echo yayrev_avatar_html([
                        'email' => $author_email,
                        'name'  => $author_name,
                        'color_key' => $author_real_name,
                        'anonymous' => $is_anonymous,
                        'size'  => 48,
                        'style' => ($avatar_style === 'gravatar' && $is_anonymous) ? 'none' : $avatar_style,
                        'class' => 'yayrev-hc__avatar yayrev-widget-review__avatar',
                    ]); ?>
                <?php endif; ?>
                <div class="yayrev-hc__author-info">
                    <?php if ($show_author) : ?>
                        <span class="yayrev-hc__author-line">
                            <span class="yayrev-hc__author-name"><?php echo esc_html($author_name); ?></span>
                            <?php echo yayrev_copy_link_button($review_url); // Escaped inside the helper ?>
                            <?php if ($show_verified && $show_verified_badge && $is_verified) : ?>
                                <?php yayrev_verified_badge(); ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($show_date && !empty($date)) : ?>
                        <?php echo yayrev_time_tag($date, ['class' => 'yayrev-hc__date']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="yayrev-hc__review-main">
        <?php if ($rating > 0) : ?>
            <div class="yayrev-hc__rating yayrev-widget-review__rating" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: rating */ __('Rated %d out of 5', 'yay-customer-reviews-woocommerce'), $rating)); ?>">
                <?php echo $rating_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($title)) : ?>
            <h4 class="yayrev-hc__title"><?php echo esc_html($title); ?></h4>
        <?php endif; ?>

        <div class="yayrev-hc__content">
            <?php echo wp_kses_post($content); ?>
        </div>

        <?php if ($show_topics && $type === 'product') : do_action('yayrev_widget_review_after_content', (int) $review->get_id()); endif; ?>

        <?php if ($has_reward) : ?>
            <p class="yayrev-hc__provenance"><?php esc_html_e('Review earned a reward', 'yay-customer-reviews-woocommerce'); ?></p>
        <?php endif; ?>

        <?php if ($show_votes) : ?>
            <?php ?>
        <?php endif; ?>

        <?php ?>

        <?php if (!empty($subject_name) && $type === 'product') : ?>
            <a href="<?php echo esc_url($subject_url); ?>" class="yayrev-hc__product-card">
                <?php if (!empty($subject_img)) : ?>
                    <img class="yayrev-hc__product-thumb" src="<?php echo esc_url($subject_img); ?>" alt="<?php echo esc_attr($subject_name); ?>" loading="lazy" />
                <?php endif; ?>
                <span class="yayrev-hc__product-info">
                    <span class="yayrev-hc__product-label">
                        <?php echo esc_html__('Review for', 'yay-customer-reviews-woocommerce'); ?>
                    </span>
                    <span class="yayrev-hc__product-name"><?php echo esc_html($subject_name); ?></span>
                </span>
            </a>
        <?php endif; ?>

        <?php
        $replies = $type === 'product' ? $review->replies : $review->get_replies();
        if ($show_replies && !empty($replies)) :
        ?>
            <div class="yayrev-hc__replies">
                <?php if ($type === 'product') : ?>
                    <div class="yayrev-store-replies">
                        <?php foreach ($replies as $reply) : ?>
                            <?php yayrev_get_template('review-display/store-reply.php', ['reply' => $reply, 'reply_id' => $reply->comment_ID]); ?>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="yayrev-store-review__replies">
                        <?php foreach ($replies as $reply) : ?>
                            <?php yayrev_get_template('store-reviews/review-reply.php', ['reply' => $reply]); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php
    /* ---- Right column: review media ---- */
    $has_media_column = false;

    if ($show_media && $media_enabled && $type === 'product') :
        $review_id_int = $review->get_id();
        // Thumb strip and lightbox payload must share one source array, or the
        // strip's data-index no longer addresses the same item in the JSON.
        $lightbox_media = $media_service->get_review_media($review_id_int, true);
        if (!empty($lightbox_media)) :
            $has_media_column = true;
            $items = array_map(function ($m) {
                return [
                    'type'  => $m['type'],
                    'thumb' => $m['thumbnail'] ?? '',
                    'full'  => $m['url'],
                    'alt'   => $m['alt'] ?: __('Review image', 'yay-customer-reviews-woocommerce'),
                ];
            }, $lightbox_media);
    ?>
        <div class="yayrev-hc__review-media">
            <?php
            yayrev_media_thumbnails([
                'items'       => $items,
                'lightbox'    => $lightbox_media,
                'review_id'   => $review_id_int,
                'extra_class' => 'yayrev-widget-review__media',
            ]);
            ?>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($type === 'store' && $show_media && !empty($review->get_media())) :
        $has_media_column = true;
        $store_media = $review->get_media();

        // Review side-panel payload for the lightbox (store reviews use the
        // default stars type). Same shape as MediaService::get_review_data.
        $store_review_payload = [
            'id'                  => $review_id,
            'author'              => $author_name,
            'reviewCount'         => '',
            'avatar'              => yayrev_avatar_data([
                'email' => $author_email,
                'name'  => $author_name,
                'size'  => 48,
                'style' => $avatar_style,
                'color_key' => $author_real_name,
            ]),
            'date'                => yayrev_format_date($date),
            // $date is GMT (see the store-review branch above); media-gallery.js
            // prefers dateHtml and the time-localizer rewrites it browser-local.
            'dateHtml'            => yayrev_time_tag($date),
            'rating'              => (int) $rating,
            'ratingType'          => $rating_type_service->get_lightbox_payload($rating_type_service->get_global(), (int) round($rating)),
            'title'               => $title,
            'content'             => wp_kses_post($content),
            'verified'            => (bool) $is_verified,
            'badges'              => [
                [
                    'name'  => __('Store review', 'yay-customer-reviews-woocommerce'),
                    'color' => '#16a34a',
                    'icon'  => '',
                ],
            ],
            'reply'               => null,
            'variationAttributes' => '',
        ];

        $store_lightbox = array_map(static function ($media) use ($store_review_payload) {
            // Empty video thumbnail lets media-gallery.js canvas-extract a poster frame
            return [
                'type'      => $media->is_video() ? 'video' : 'image',
                'url'       => $media->get_full_url() ?: $media->get_url(),
                'thumbnail' => $media->is_video() ? ($media->get_thumbnail_url() ?: '') : ($media->get_thumbnail_url() ?: $media->get_url()),
                'full'      => $media->get_full_url() ?: $media->get_url(),
                'alt'       => '',
                'review'    => $store_review_payload,
            ];
        }, $store_media);

        $items = array_map(function ($m) {
            return [
                'type'  => $m->is_video() ? 'video' : 'image',
                'thumb' => $m->is_video()
                    ? ($m->get_thumbnail_url() ?: '')
                    : ($m->get_thumbnail_url() ?: $m->get_url()),
                'full'  => $m->get_full_url() ?: $m->get_url(),
                'alt'   => __('Review image', 'yay-customer-reviews-woocommerce'),
            ];
        }, $store_media);
    ?>
        <div class="yayrev-hc__review-media">
            <?php
            yayrev_media_thumbnails([
                'items'       => $items,
                'lightbox'    => $store_lightbox,
                'extra_class' => 'yayrev-widget-review__media',
            ]);
            ?>
        </div>
    <?php endif; ?>

    <?php if (!$has_media_column) : ?>
        <div class="yayrev-hc__review-media yayrev-hc__review-media--empty" aria-hidden="true"></div>
    <?php endif; ?>

</article>
