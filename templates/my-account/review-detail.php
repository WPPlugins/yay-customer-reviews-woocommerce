<?php
/**
 * My Account - Review Detail
 *
 * Mirrors templates/review-page/single-review-page.php's card markup for the
 * account context. Deliberately a separate template, not a shared partial
 * with the public page. Only the CSS (single-review-page.css, media gallery) is reused, re-enqueued in
 * MyAccountHooks::enqueue_review_detail_assets() rather than duplicated.
 *
 * Ownership and status (approve/hold only, spam excluded - same scope as the
 * reviews list) are already validated by MyAccountService::is_customer_review()
 * before this template loads.
 *
 * @var int $review_id Parsed review ID from the reviews/{id} endpoint value.
 */

defined('ABSPATH') || exit;

$comment = get_comment($review_id);

$product_id  = (int) $comment->comment_post_ID;
$product     = wc_get_product($product_id);
$rating      = intval(get_comment_meta($review_id, 'rating', true));
$is_verified = (bool) get_comment_meta($review_id, 'verified', true);
$review_title = yayrev_get_review_title($review_id);
$is_pending  = $comment->comment_approved !== '1';

$product_url    = ($product && $product->is_visible()) ? get_permalink($product_id) : '';
$product_name   = $product ? $product->get_name() : '';
$product_image  = $product ? $product->get_image('woocommerce_thumbnail') : '';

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
?>

<div class="yayrev-my-reviews yayrev-my-reviews--detail">
    <a href="<?php echo esc_url(\YayRev\Support\MyAccountEndpoints::url(\YayRev\Support\MyAccountEndpoints::REVIEWS)); ?>" class="yayrev-review-detail__back">
        <?php
        /* translators: %s is the merchant-configured name of the My Account reviews tab. */
        echo esc_html(sprintf(
            __('Back to %s', 'yay-customer-reviews-woocommerce'),
            \YayRev\Support\MyAccountEndpoints::label(\YayRev\Support\MyAccountEndpoints::REVIEWS)
        ));
        ?>
    </a>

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
                    <?php echo yayrev_avatar_html([
                        'email' => $comment->comment_author_email,
                        'name'  => $comment->comment_author,
                        'size'  => 48,
                        'style' => 'gravatar',
                        'class' => 'yayrev-single-review-page__avatar',
                    ]); ?>
                    <div class="yayrev-single-review-page__author-info">
                        <span class="yayrev-single-review-page__author-name">
                            <?php echo esc_html($comment->comment_author); ?>
                        </span>
                        <?php if ($is_verified) : ?>
                            <?php yayrev_verified_badge($comment); ?>
                        <?php endif; ?>
                        <?php if ($is_pending) : ?>
                            <span class="yayrev-my-review__status yayrev-status--pending">
                                <?php esc_html_e('Pending Approval', 'yay-customer-reviews-woocommerce'); ?>
                            </span>
                        <?php endif; ?>
                        <?php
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

            <?php if (!empty($store_replies)) : ?>
                <h3 class="yayrev-review-detail__replies-title">
                    <?php
                    /* translators: %d: number of store replies */
                    echo esc_html(sprintf(_n('Store reply (%d)', 'Store replies (%d)', count($store_replies), 'yay-customer-reviews-woocommerce'), count($store_replies)));
                    ?>
                </h3>
                <div class="yayrev-store-replies">
                    <?php foreach ($store_replies as $reply) : ?>
                        <?php yayrev_get_template('review-display/store-reply.php', ['reply' => $reply, 'reply_id' => $reply->comment_ID]); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>

    </div>
</div>
