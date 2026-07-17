<?php
/**
 * All Reviews Widget - Media Wall (cross-product customer photos & videos).
 *
 * Renders through the shared media-grid component (context=all-reviews). Media
 * spans multiple products, so each item's `review` payload carries a `product`
 * (url/name/image) that the gallery renders as a "View product" footer. Kept as
 * a shim so the theme-override path still resolves:
 * yourtheme/yay-customer-reviews-woocommerce/widgets/all-reviews/media-wall.php
 *
 * @var array $media         All media items (with embedded review + product data).
 * @var array $counts        Media counts (total, images, videos).
 * @var int   $preview_count Number of tiles to show.
 */

defined('ABSPATH') || exit;

if (empty($media)) {
    return;
}

yayrev_media_grid([
    'media'         => $media,
    'counts'        => $counts ?? [],
    'context'       => 'all-reviews',
    'preview_count' => $preview_count ?? 6,
    'show_header'   => true,
    'extra_class'   => 'yayrev-all-reviews-media-wall',
]);
