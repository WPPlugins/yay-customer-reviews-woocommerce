<?php
/**
 * Review Gallery Card - Single media review card with gradient overlay
 *
 * @var array $review_data Enriched review data (review, media_items, media_count, product_url)
 * @var array $atts        Shortcode attributes
 * @var int   $index       Card index
 */

defined('ABSPATH') || exit;

$review      = $review_data['review'];
$media_items = $review_data['media_items'];
$media_count = $review_data['media_count'];
$product_url = $review_data['product_url'];

// First item for initial display
$media_url = $media_items[0]['url'];
$is_video  = $media_items[0]['is_video'];

$review_id      = $review->get_id();
$rating         = $review->get_rating();
$content        = $review->get_content();
$author         = yayrev_container()->get(\YayRev\Services\ReviewDisplayService::class)->get_review_display_name($review_id);
$excerpt_length = (int) $atts['excerpt_length'];

// Rating type for custom rating display
$product_id = $review->get_product_id();
$rating_type = yayrev_rating_type($product_id);

// Truncate review text
$is_truncated = mb_strlen($content) > $excerpt_length;
$truncated = $is_truncated
    ? mb_substr($content, 0, $excerpt_length) . "\xe2\x80\xa6"
    : $content;

$card_url = $product_url ? $product_url . '#reviews' : '';
$tag = $card_url ? 'a' : 'div';
$href_attr = $card_url ? ' href="' . esc_url($card_url) . '"' : '';

// JSON media data for JS (only when multi-media)
$data_media_attr = '';
if ($media_count > 1) {
    $media_json = array_map(function ($item) {
        return ['url' => $item['url'], 'is_video' => $item['is_video']];
    }, $media_items);
    $data_media_attr = ' data-media="' . esc_attr(wp_json_encode($media_json)) . '"';
}
?>
<<?php echo $tag; ?><?php echo $href_attr; ?>
    class="yayrev-review-gallery__card"<?php echo $data_media_attr; ?>
    role="group"
    aria-label="<?php printf(esc_attr__('Photo review by %s', 'yay-customer-reviews-woocommerce'), esc_attr($author)); ?>">

    <!-- Media hero -->
    <img class="yayrev-review-gallery__media"
         src="<?php echo esc_url($media_url); ?>"
         alt="<?php printf(esc_attr__('Review photo by %s', 'yay-customer-reviews-woocommerce'), esc_attr($author)); ?>"
         loading="lazy"
         decoding="async" />

    <?php
    // For multi-media cards, always render play icon (JS toggles visibility per media type)
    // For single-media cards, only render if first item is video
    $show_play = ($media_count > 1) || $is_video;
    $play_style = $is_video ? '' : ' style="display:none"';
    ?>
    <?php if ($show_play): ?>
        <!-- Play icon overlay -->
        <span class="yayrev-review-gallery__play" aria-hidden="true"<?php echo $play_style; ?>>
            <svg width="32" height="32" viewBox="0 0 48 48" fill="none">
                <circle cx="24" cy="24" r="24" fill="rgba(0,0,0,0.5)"/>
                <polygon points="19,15 19,33 35,24" fill="#fff"/>
            </svg>
        </span>
    <?php endif; ?>

    <?php if ($media_count > 1): ?>
        <!-- Media count badge -->
        <span class="yayrev-review-gallery__badge" aria-label="<?php printf(esc_attr__('%d photos', 'yay-customer-reviews-woocommerce'), $media_count); ?>">
            1/<?php echo esc_html($media_count); ?>
        </span>

        <!-- Inner media navigation arrows -->
        <button type="button" class="yayrev-review-gallery__media-prev"
                aria-label="<?php esc_attr_e('Previous photo', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </button>
        <button type="button" class="yayrev-review-gallery__media-next"
                aria-label="<?php esc_attr_e('Next photo', 'yay-customer-reviews-woocommerce'); ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m9 18 6-6-6-6"/>
            </svg>
        </button>
    <?php endif; ?>

    <!-- Gradient overlay with info -->
    <div class="yayrev-review-gallery__overlay">
        <!-- Rating -->
        <?php if ($rating > 0) : ?>
            <div class="yayrev-review-gallery__rating">
                <?php echo yayrev_rating_html($rating, $rating_type, 'yayrev-gallery-rating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($truncated)): ?>
            <p class="yayrev-review-gallery__excerpt"><?php echo esc_html($truncated); ?></p>
        <?php endif; ?>

        <?php if (!empty($atts['show_topics'])) { do_action('yayrev_widget_review_after_content', (int) $review_id, false); /* card is a link - no nested topic links */ } ?>

        <span class="yayrev-review-gallery__author">&mdash; <?php echo esc_html($author); ?></span>
    </div>
</<?php echo $tag; ?>>
