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

$product_id  = (int) $comment->comment_post_ID;
$product     = wc_get_product($product_id);
$rating      = intval(get_comment_meta($review_id, 'rating', true));
$is_verified = (bool) get_comment_meta($review_id, 'verified', true);
$review_title = yayrev_get_review_title($review_id);

$product_url    = ($product && $product->is_visible()) ? get_permalink($product_id) : '';
$product_name   = $product ? $product->get_name() : '';
$product_image  = $product ? $product->get_image('woocommerce_thumbnail') : '';

$media_service = yayrev_get_service('media');
$media         = $media_service ? $media_service->get_review_media($review_id, true) : [];

$store_replies = get_comments([
    'parent'  => $review_id,
    'status'  => 'approve',
    'orderby' => 'comment_date_gmt',
    'order'   => 'ASC',
]);

get_header();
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

        <div class="yayrev-single-review-page__card">

            <div class="yayrev-single-review-page__header">
                <div class="yayrev-single-review-page__author-row">
                    <?php echo get_avatar($comment, 48, '', '', ['class' => 'yayrev-single-review-page__avatar']); ?>
                    <div class="yayrev-single-review-page__author-info">
                        <span class="yayrev-single-review-page__author-name">
                            <?php echo esc_html($comment->comment_author); ?>
                        </span>
                        <?php if ($is_verified) : ?>
                            <span class="yayrev-single-review-page__verified">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.6 0 12 0zm-2 17.4L4.6 12l1.4-1.4L10 14.6l8-8L19.4 8 10 17.4z"/></svg>
                                <?php esc_html_e( 'Verified', 'yay-customer-reviews-woocommerce' ); ?>
                            </span>
                        <?php endif; ?>
                        <time class="yayrev-single-review-page__date" datetime="<?php echo esc_attr(get_comment_date('Y-m-d H:i:s', $comment)); ?>">
                            <?php echo esc_html(get_comment_date('Y-m-d', $comment)); ?>
                        </time>
                    </div>
                </div>

                <div class="yayrev-single-review-page__meta-row">
                    <?php if ($rating && wc_review_ratings_enabled()) : ?>
                        <div class="yayrev-single-review-page__stars" aria-label="<?php echo esc_attr(sprintf(__('%d out of 5 stars', 'yay-customer-reviews-woocommerce'), $rating)); ?>">
                            <?php for ($i = 1; $i <= 5; $i++) : ?>
                                <svg class="yayrev-single-review-page__star <?php echo $i <= $rating ? 'yayrev-single-review-page__star--filled' : 'yayrev-single-review-page__star--empty'; ?>" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                </svg>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($review_title)) : ?>
                <h1 class="yayrev-single-review-page__title"><?php echo esc_html($review_title); ?></h1>
            <?php endif; ?>

            <div class="yayrev-single-review-page__content">
                <?php echo wp_kses_post(get_comment_text($comment)); ?>
            </div>

            <?php if (!empty($media)) : ?>
                <div class="yayrev-single-review-page__media">
                    <?php foreach ($media as $item) : ?>
                        <?php if ($item['type'] === 'video') : ?>
                            <div class="yayrev-single-review-page__media-item yayrev-single-review-page__media-item--video">
                                <video src="<?php echo esc_url($item['url']); ?>" controls preload="metadata" class="yayrev-single-review-page__video"></video>
                            </div>
                        <?php else : ?>
                            <div class="yayrev-single-review-page__media-item">
                                <img src="<?php echo esc_url($item['url']); ?>" alt="" loading="lazy" decoding="async" class="yayrev-single-review-page__image">
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($store_replies)) : ?>
                <div class="yayrev-store-replies">
                    <?php foreach ($store_replies as $reply) : ?>
                        <?php yayrev_get_template('review-display/store-reply.php', ['reply' => $reply, 'reply_id' => $reply->comment_ID]); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>


    </div>
</div>

<?php get_footer(); ?>
