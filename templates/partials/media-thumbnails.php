<?php
/**
 * Shared review media-thumbnails strip.
 *
 * Single source of truth for the `.yayrev-media-thumbnails` per-review strip.
 * Echoed via yayrev_media_thumbnails(). (The happy-customers media wall now uses
 * the shared media-grid component, not this strip.)
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/partials/media-thumbnails.php
 *
 * @var array       $items       Media items, each: [
 *                                  'type'  => 'image'|'video',
 *                                  'thumb' => string  (img src for images / poster src for videos; empty => placeholder),
 *                                  'full'  => string  (video URL for data-video-url; unused for images),
 *                                  'alt'   => string,
 *                                ]
 * @var array|null   $lightbox    Full lightbox payload for the JSON <script>; null => omit script.
 * @var int|string   $review_id   Optional data-review-id on the wrapper.
 * @var string       $extra_class Extra class appended to .yayrev-review-media.
 * @var int|null     $thumb_size  Emits width/height on <img> when set (store passes 80).
 */

defined('ABSPATH') || exit;

$items       = $items       ?? [];
$lightbox    = $lightbox    ?? null;
$review_id   = $review_id   ?? null;
$extra_class = $extra_class ?? '';
$thumb_size  = $thumb_size  ?? null;

if (empty($items)) {
    return;
}

$placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');
$dim_attr = $thumb_size ? ' width="' . (int) $thumb_size . '" height="' . (int) $thumb_size . '"' : '';

$wrapper_class = trim('yayrev-review-media ' . $extra_class);
$rid_attr = ($review_id !== null && $review_id !== '')
    ? ' data-review-id="' . esc_attr($review_id) . '"'
    : '';
?>
<div class="<?php echo esc_attr($wrapper_class); ?>"<?php echo $rid_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
    <div class="yayrev-media-thumbnails">
        <?php foreach ($items as $index => $item) :
            $is_video = ($item['type'] ?? 'image') === 'video';
            $thumb    = $item['thumb'] ?? '';
            ?>
            <div class="yayrev-media-thumb"
                 data-index="<?php echo esc_attr($index); ?>"
                 data-type="<?php echo esc_attr($item['type'] ?? 'image'); ?>"
                 <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($item['full'] ?? ''); ?>"<?php endif; ?>>
                <?php if ($is_video) : ?>
                    <div class="yayrev-video-thumb">
                        <img src="<?php echo $thumb ? esc_url($thumb) : esc_attr($placeholder_svg); ?>" alt="" loading="lazy"<?php echo $dim_attr; ?> />
                        <span class="yayrev-play-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5,3 19,12 5,21"/>
                            </svg>
                        </span>
                    </div>
                <?php else : ?>
                    <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($item['alt'] ?? ''); ?>" loading="lazy"<?php echo $dim_attr; ?> />
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php if ($lightbox !== null) : /* Sibling of .yayrev-review-media: media-gallery.js resolves the JSON via $container.siblings(). */ ?>
<script type="application/json" class="yayrev-media-data"><?php echo wp_json_encode($lightbox); ?></script>
<?php endif; ?>
