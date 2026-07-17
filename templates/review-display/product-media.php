<?php
/**
 * Product media gallery template (back-compat shim).
 *
 * The product/store/wall media grids converged into the shared
 * `partials/media-grid.php` (rendered via yayrev_media_grid()). This file is
 * kept so the documented theme-override path still resolves:
 * yourtheme/yay-customer-reviews-woocommerce/review-display/product-media.php
 *
 * @var array $media         All media items for the product (full pool).
 * @var array $counts        Media counts (total, images, videos).
 * @var int   $container_id  Product ID (legacy: $product_id).
 * @var int   $preview_count Number of tiles to show.
 */

defined('ABSPATH') || exit;

yayrev_media_grid([
    'media'         => $media ?? [],
    'counts'        => $counts ?? [],
    'context'       => $context ?? 'product',
    'container_id'  => $container_id ?? ($product_id ?? 0),
    'preview_count' => $preview_count ?? count($media ?? []),
    'show_header'   => $show_header ?? true,
]);
