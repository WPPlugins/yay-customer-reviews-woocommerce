<?php
/**
 * UGC Media Grid - Individual media items from customer reviews
 *
 * @var array $media_items Array of media items
 * @var array $atts        Shortcode attributes (columns, media_type, layout, button, show_topics)
 */

defined('ABSPATH') || exit;

if (empty($media_items)) {
    return;
}

$columns     = (int) $atts['columns'];
$layout      = $atts['layout'] === 'masonry' ? 'masonry' : 'grid';
$btn_display = $atts['button'] ?? 'both'; // 'both' | 'shop_now' | 'buy_now'
$show_topics = !empty($atts['show_topics']);

$show_shop = in_array($btn_display, ['both', 'shop_now'], true);
$show_buy  = in_array($btn_display, ['both', 'buy_now'], true);

?>
<div class="yayrev-ugc-media yayrev-ugc-media--<?php echo esc_attr($layout); ?>"
     style="--yayrev-ugc-columns: <?php echo esc_attr($columns); ?>;"
     role="region"
     aria-label="<?php esc_attr_e('Customer Media Gallery', 'yay-customer-reviews-woocommerce'); ?>">

    <?php foreach ($media_items as $item):
        $item_data = [
            'review_id'       => (int) $item['review_id'],
            'display_url'     => $item['display_url'],
            'video_url'       => $item['video_url'],
            'is_video'        => (bool) $item['is_video'],
            'author'          => $item['author'],
            'avatar'          => $item['avatar'],
            'rating'          => (int) $item['rating'],
            'rating_type'     => $item['rating_type'],
            'badges'          => $item['badges'],
            'review_title'    => $item['review_title'],
            'review_content'  => $item['review_content'],
            'review_date'     => $item['review_date'],
            'review_verified' => (bool) $item['review_verified'],
            'product_id'      => (int) ($item['product_id'] ?? 0),
            'product_url'     => $item['product_url'],
            'product_name'    => $item['product_name'],
            'product_image'   => $item['product_image'] ?? '',
        ];

        $rating      = (int) $item['rating'];
        $purchasable = !empty($item['product_purchasable']);
        $has_product = $purchasable && (!empty($item['product_url']) || !empty($item['product_id']));
        $review_date = !empty($item['review_date']) ? yayrev_format_date($item['review_date']) : '';
    ?>
        <div class="yayrev-ugc-media__item"
             data-item="<?php echo esc_attr(wp_json_encode($item_data)); ?>"
             role="group"
             aria-label="<?php printf(esc_attr__('Review media by %s', 'yay-customer-reviews-woocommerce'), esc_attr($item['author'])); ?>">

            <?php if ($item['is_video']): ?>
                <video class="yayrev-ugc-media__thumb"
                       src="<?php echo esc_url($item['video_url']); ?>"
                       <?php if (!empty($item['display_url'])): ?>poster="<?php echo esc_url($item['display_url']); ?>"<?php endif; ?>
                       preload="metadata"
                       muted
                       playsinline
                       loop
                       aria-label="<?php printf(esc_attr__('Review video by %s', 'yay-customer-reviews-woocommerce'), esc_attr($item['author'])); ?>"></video>

                <span class="yayrev-ugc-media__play" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 48 48" fill="none">
                        <circle cx="24" cy="24" r="24" fill="rgba(0,0,0,0.5)"/>
                        <polygon points="19,15 19,33 35,24" fill="#fff"/>
                    </svg>
                </span>
            <?php else: ?>
                <img class="yayrev-ugc-media__thumb"
                     src="<?php echo esc_url($item['display_url']); ?>"
                     alt="<?php printf(esc_attr__('Review photo by %s', 'yay-customer-reviews-woocommerce'), esc_attr($item['author'])); ?>"
                     loading="lazy"
                     decoding="async" />
            <?php endif; ?>

            <div class="yayrev-ugc-media__hover" aria-hidden="true">

                <?php if ($rating > 0): ?>
                <div class="yayrev-ugc-media__stars" aria-hidden="true">
                    <?php echo yayrev_rating_html((float) $rating, yayrev_rating_type((int) ($item['product_id'] ?? 0)), 'yayrev-ugc-media__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($item['review_content'])): ?>
                <p class="yayrev-ugc-media__review-text">
                    <?php echo esc_html(wp_trim_words($item['review_content'], 18, '…')); ?>
                </p>
                <?php endif; ?>

                <?php if ($show_topics) { do_action('yayrev_widget_review_after_content', (int) $item['review_id'], false); /* aria-hidden hover overlay - no focusable topic links */ } ?>

                <?php if ($has_product): ?>
                <div class="yayrev-ugc-media__actions">
                    <?php if ($show_shop && !empty($item['product_url'])): ?>
                        <a class="yayrev-ugc-media__btn yayrev-ugc-media__btn--shop"
                           href="<?php echo esc_url($item['product_url']); ?>"
                           tabindex="-1">
                            <?php esc_html_e('Shop Now', 'yay-customer-reviews-woocommerce'); ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($show_buy && !empty($item['product_id'])): ?>
                        <button type="button"
                                class="yayrev-ugc-media__btn yayrev-ugc-media__btn--buy"
                                tabindex="-1">
                            <?php esc_html_e('Buy Now', 'yay-customer-reviews-woocommerce'); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="yayrev-ugc-media__meta">
                    <?php if (!empty($item['author'])): ?>
                        <span class="yayrev-ugc-media__author"><?php echo esc_html($item['author']); ?></span>
                    <?php endif; ?>
                    <?php if ($review_date): ?>
                        <span class="yayrev-ugc-media__date"><?php echo yayrev_time_tag($item['review_date'], ['text' => $review_date]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builds escaped markup. ?></span>
                    <?php endif; ?>
                </div>

            </div>

        </div>
    <?php endforeach; ?>

</div>
