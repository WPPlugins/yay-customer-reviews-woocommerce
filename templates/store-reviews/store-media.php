<?php
/**
 * Store Reviews - Media Gallery Template
 *
 * Displays all customer photos & videos from store reviews
 *
 * @var array $media         All media items for the vendor
 * @var array $counts        Media counts (total, images, videos)
 * @var int   $vendor_id     Vendor ID (0 for main store)
 * @var int   $preview_count Number of items to show in preview
 */

defined('ABSPATH') || exit;

if (empty($media)) {
    return;
}

$total = $counts['total'];
$show_all_link = $total > $preview_count;
$preview_items = array_slice($media, 0, $preview_count);
$placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');
?>

<div class="yayrev-store-media" data-vendor-id="<?php echo esc_attr($vendor_id); ?>">
    <div class="yayrev-store-media__header">
        <h3 class="yayrev-store-media__title">
            <?php
            if ($counts['videos'] > 0 && $counts['images'] > 0) {
                printf(
                    esc_html__('Customer photos & videos (%d)', 'yay-customer-reviews-woocommerce'),
                    $total
                );
            } elseif ($counts['videos'] > 0) {
                printf(
                    esc_html__('Customer videos (%d)', 'yay-customer-reviews-woocommerce'),
                    $total
                );
            } else {
                printf(
                    esc_html__('Customer photos (%d)', 'yay-customer-reviews-woocommerce'),
                    $total
                );
            }
            ?>
        </h3>
        <?php if ($show_all_link) : ?>
            <button type="button" class="yayrev-store-media__view-all yayrev-product-media-view-all" data-action="view-all">
                <?php esc_html_e('See all', 'yay-customer-reviews-woocommerce'); ?>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </button>
        <?php endif; ?>
    </div>

    <div class="yayrev-store-media__grid yayrev-product-media">
        <?php foreach ($preview_items as $index => $item) : ?>
            <?php
            $is_video = $item['type'] === 'video';
            $has_thumbnail = !empty($item['thumbnail']);
            ?>
            <div class="yayrev-store-media__item yayrev-product-media-item"
                 data-index="<?php echo esc_attr($index); ?>"
                 data-type="<?php echo esc_attr($item['type']); ?>"
                 data-review-id="<?php echo esc_attr($item['review_id']); ?>"
                 <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($item['url']); ?>"<?php endif; ?>>
                <?php if ($is_video) : ?>
                    <div class="yayrev-store-media__video">
                        <img src="<?php echo $has_thumbnail ? esc_url($item['thumbnail']) : esc_attr($placeholder_svg); ?>" alt="" loading="lazy" width="80" height="80"/>
                        <span class="yayrev-store-media__play">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5,3 19,12 5,21"/>
                            </svg>
                        </span>
                    </div>
                <?php else : ?>
                    <img src="<?php echo esc_url($item['thumbnail']); ?>" alt="<?php echo esc_attr($item['alt']); ?>" loading="lazy" width="80" height="80"/>
                <?php endif; ?>

                <?php if ($show_all_link && $index === $preview_count - 1) : ?>
                    <div class="yayrev-store-media__more yayrev-product-media-more" data-action="view-all">
                        <span>+<?php echo esc_html($total - $preview_count); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <!-- Hidden data for gallery lightbox (sibling of grid) -->
    <script type="application/json" class="yayrev-product-media-data">
    <?php echo wp_json_encode($media); ?>
    </script>
</div>
