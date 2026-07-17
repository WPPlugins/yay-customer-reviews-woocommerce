<?php
/**
 * Store Reviews media gallery template (back-compat shim).
 *
 * The product/store/wall media grids converged into the shared
 * `partials/media-grid.php` (rendered via yayrev_media_grid()). This file is
 * kept so the documented theme-override path still resolves:
 * yourtheme/yay-customer-reviews-woocommerce/store-reviews/store-media.php
 *
 * @var array $media         All media items for the vendor (full pool).
 * @var array $counts        Media counts (total, images, videos).
 * @var int   $container_id  Vendor ID (legacy: $vendor_id).
 * @var int   $preview_count Number of tiles to show.
 */

defined('ABSPATH') || exit;

yayrev_media_grid([
    'media'         => $media ?? [],
    'counts'        => $counts ?? [],
    'context'       => $context ?? 'store',
    'container_id'  => $container_id ?? ($vendor_id ?? 0),
    'preview_count' => $preview_count ?? count($media ?? []),
    'thumb_size'    => $thumb_size ?? 80,
    'show_header'   => $show_header ?? true,
]);
