<?php
/**
 * Happy Customers Widget — Customer Photos & Videos Wall.
 *
 * Thin render: the per-review panel payload is built upstream in
 * HappyCustomerService::get_wall_media() (normalized media-grid item shape),
 * so this template just forwards to the shared grid component.
 *
 * @var array $wall_media         Full normalized media pool (lightbox browses all).
 * @var array $wall_counts        Media counts (total, images, videos).
 * @var int   $wall_preview_count Tiles shown (unified display.product_media_preview_count).
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

if (empty($wall_media)) {
    return;
}

yayrev_media_grid([
    'media'         => $wall_media,
    'counts'        => $wall_counts ?? [],
    'context'       => 'wall',
    'preview_count' => $wall_preview_count ?? 6,
    'show_header'   => false,
]);
