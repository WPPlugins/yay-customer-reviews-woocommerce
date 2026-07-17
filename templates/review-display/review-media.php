<?php
/**
 * Review media display template
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/review-display/review-media.php
 *
 * @var array       $media     Array of media items
 * @var WP_Comment  $comment   Comment object
 * @var int         $review_id Review ID
 */

defined('ABSPATH') || exit;

if (empty($media)) {
    return;
}

$items = array_map(function ($item) {
    return [
        'type'  => $item['type'],
        'thumb' => $item['thumbnail'],
        'full'  => $item['url'],
        'alt'   => $item['alt'] ?? '',
    ];
}, $media);

yayrev_media_thumbnails([
    'items'     => $items,
    'lightbox'  => $media,
    'review_id' => $review_id,
]);
