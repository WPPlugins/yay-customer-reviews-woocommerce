<?php
/**
 * Single Review Page Template
 *
 * Renders a standalone public page for one review at /reviews/{id}.
 *
 * @package YayReviews\Templates
 */

defined('ABSPATH') || exit;

$review_id = absint(get_query_var('yayrev_review_id'));
$comment   = get_comment($review_id);

if (!$comment || $comment->comment_type !== 'review' || $comment->comment_approved !== '1') {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
    include get_404_template();
    exit;
}

// "Require login to view reviews": guests see the product context + the login
// gate, never the review - so its data isn't even loaded for them.
$review_access = yayrev_container()->get(\YayRev\Services\ReviewAccessService::class);
$can_view      = $review_access->can_view_product_reviews();
if (!$can_view) {
    nocache_headers();
}

$product_id  = (int) $comment->comment_post_ID;
$product     = wc_get_product($product_id);

$product_url    = ($product && $product->is_visible()) ? get_permalink($product_id) : '';
$product_name   = $product ? $product->get_name() : '';
$product_image  = $product ? $product->get_image('woocommerce_thumbnail') : '';

if ($can_view) {
    $rating       = intval(get_comment_meta($review_id, 'rating', true));
    $is_verified  = (bool) get_comment_meta($review_id, 'verified', true);
    $review_title = yayrev_get_review_title($review_id);

    $media_service = yayrev_get_service('media');
    $media         = $media_service ? $media_service->get_review_media($review_id, true) : [];

    // This product's rating type (respects custom types).
    $rating_type = yayrev_rating_type($product_id);

    $store_replies = get_comments([
        'parent'  => $review_id,
        'status'  => 'approve',
        'orderby' => 'comment_date_gmt',
        'order'   => 'ASC',
    ]);
}

yayrev_page_header();
?>

<div class="yayrev-single-review-page">
    <div class="yayrev-single-review-page__container">

        <?php if ($product_name) : ?>
        <div class="yayrev-single-review-page__product-context">
            <?php if ($product_image) : ?>
                <div class="yayrev-single-review-page__product-thumb">
                    <?php echo $product_image; // phpcs:ignore WordPress.Security.EscapeOutput ?>
                </div>
            <?php endif; ?>
            <div class="yayrev-single-review-page__product-info">
                <span class="yayrev-single-review-page__label">
                    <?php esc_html_e('Review for', 'yay-customer-reviews-woocommerce'); ?>
                </span>
                <span class="yayrev-single-review-page__product-name">
                    <?php echo esc_html($product_name); ?>
                </span>
            </div>
            <?php if ($product_url) : ?>
                <a href="<?php echo esc_url($product_url); ?>" class="yayrev-single-review-page__btn yayrev-single-review-page__btn--primary">
                    <?php esc_html_e('View Product', 'yay-customer-reviews-woocommerce'); ?>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </a>
            <?php else : ?>
                <span class="yayrev-single-review-page__btn yayrev-single-review-page__btn--disabled" aria-disabled="true">
                    <?php esc_html_e('View Product', 'yay-customer-reviews-woocommerce'); ?>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </span>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!$can_view) : ?>
            <?php echo $review_access->render_login_gate(null, 'review-page', \YayRev\Hooks\SingleReviewHooks::get_review_url($review_id)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped template. ?>
        <?php else : ?>

        <div class="yayrev-single-review-page__card">

            <div class="yayrev-single-review-page__header">
                <div class="yayrev-single-review-page__author-row">
                    <?php $author_name = yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class)->get_review_display_name((int) $comment->comment_ID); ?>
                    <?php echo yayrev_avatar_html([
                        'email' => $comment->comment_author_email,
                        'name'  => $author_name,
                        'size'  => 48,
                        'style' => 'gravatar',
                        'class' => 'yayrev-single-review-page__avatar',
                    ]); ?>
                    <div class="yayrev-single-review-page__author-info">
                        <span class="yayrev-single-review-page__author-name">
                            <?php echo esc_html($author_name); ?>
                        </span>
                        <?php if ($is_verified) : ?>
                            <?php yayrev_verified_badge($comment); ?>
                        <?php endif; ?>
                        <?php
                        // Filtered text (settings format, '' when date display is off —
                        // skip the tag so the localizer cannot resurrect a hidden date).
                        $date_text = get_comment_date('', $comment);
                        if ('' !== $date_text) {
                            echo yayrev_time_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup.
                                $comment->comment_date_gmt,
                                [
                                    'class' => 'yayrev-single-review-page__date',
                                    'text'  => $date_text,
                                ]
                            );
                        }
                        ?>
                    </div>
                </div>

                <div class="yayrev-single-review-page__meta-row">
                    <?php if ($rating && wc_review_ratings_enabled()) : ?>
                        <div class="yayrev-single-review-page__stars" aria-label="<?php echo esc_attr(sprintf(__('%d out of 5 stars', 'yay-customer-reviews-woocommerce'), $rating)); ?>">
                            <?php echo yayrev_rating_html((float) $rating, $rating_type, 'yayrev-single-review-page__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($review_title)) : ?>
                <h1 class="yayrev-single-review-page__title"><?php echo esc_html($review_title); ?></h1>
            <?php endif; ?>

            <div class="yayrev-single-review-page__content">
                <?php echo wp_kses_post(wpautop(get_comment_text($comment))); ?>
            </div>

            <?php if (!empty($media)) : ?>
                <div class="yayrev-single-review-page__media">
                    <?php
                    $items = array_map(function ($item) {
                        $is_video = $item['type'] === 'video';
                        return [
                            'type'  => $item['type'],
                            'thumb' => $is_video ? ($item['thumbnail'] ?? '') : ($item['thumbnail'] ?: $item['url']),
                            'full'  => $item['url'],
                            'alt'   => $item['alt'] ?? '',
                        ];
                    }, $media);
                    yayrev_media_thumbnails([
                        'items'     => $items,
                        'lightbox'  => $media,
                        'review_id' => $review_id,
                    ]);
                    ?>
                </div>
            <?php endif; ?>

            <?php
            /**
             * Fires after the review content/media on the standalone single
             * review page (/reviews/{id}/). Same extension point Review Topics'
             * "Topics in this review" line uses on the product page's review list
             * (woocommerce_review_after_comment_text) - this template doesn't go
             * through that hook, so it needs its own.
             */
            do_action('yayrev_single_review_page_after_content', $comment);
            ?>

            <?php if (!empty($store_replies)) : ?>
                <div class="yayrev-store-replies">
                    <?php foreach ($store_replies as $reply) : ?>
                        <?php yayrev_get_template('review-display/store-reply.php', ['reply' => $reply, 'reply_id' => $reply->comment_ID]); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>

        <?php
        /**
         * Fires after the review card on the standalone single review page
         * (/reviews/{id}/) - Related Reviews renders its section here.
         * Not fired for visitors behind the login gate.
         */
        do_action('yayrev_single_review_page_after_card', $comment);
        ?>

        <?php endif; // $can_view ?>

    </div>
</div>

<?php yayrev_page_footer(); ?>
