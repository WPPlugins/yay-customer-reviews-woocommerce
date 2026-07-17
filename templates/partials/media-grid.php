<?php
/**
 * Shared media-grid block — "all customer photos & videos" aggregate galleries.
 *
 * Single source of truth for the product / store / happy-customers-wall grids.
 * Echoed via yayrev_media_grid(). Emits BOTH the neutral `yayrev-media-grid*`
 * classes and the legacy `yayrev-product-media*` classes on every element
 * (dual-class) so theme overrides on the old names and the existing
 * media-gallery.js delegation keep working during and after the migration.
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/partials/media-grid.php
 *
 * @var array     $media        FULL media pool. Also the lightbox JSON payload — do NOT pre-slice.
 *                              Each item: [
 *                                'type'      => 'image'|'video',
 *                                'url'       => string  (full/video URL; data-video-url for videos),
 *                                'thumbnail' => string  (grid <img> src; empty video => placeholder),
 *                                'full'      => string,
 *                                'alt'       => string,
 *                                'review_id' => int,
 *                                'source'    => 'product'|'store'  (disambiguates cross-source review_id),
 *                                'review'    => array  (normalized panel payload),
 *                              ]
 * @var array     $counts       ['total'=>int,'images'=>int,'videos'=>int].
 * @var string    $context      'product'|'store'|'wall' — wrapper modifier + legacy data-* attr.
 * @var int       $container_id product_id / vendor_id / 0.
 * @var int       $preview_count Tiles rendered (array_slice); overflow = total - preview_count.
 * @var bool      $show_header  Header (count title + "See all"); wall passes false.
 * @var int|null  $thumb_size   Emits width/height on <img> when set (store passes 80).
 * @var string    $more_label   'count' => "+N" ; 'text' => "More" (wall).
 * @var string    $extra_class  Extra class appended to the wrapper.
 */

defined('ABSPATH') || exit;

$media        = $media        ?? [];
$counts       = array_merge(['total' => count($media), 'images' => 0, 'videos' => 0], $counts ?? []);
$context      = $context      ?? 'product';
$container_id = $container_id ?? 0;
$preview_count= $preview_count?? count($media);
$show_header  = $show_header  ?? true;
$thumb_size   = $thumb_size   ?? null;
$more_label   = $more_label   ?? 'count';
$extra_class  = $extra_class  ?? '';

if (empty($media)) {
    return;
}

$total         = (int) ($counts['total'] ?? count($media));
$show_all_link = $total > $preview_count;
$preview_items = array_slice($media, 0, $preview_count);

$placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');
$dim_attr = $thumb_size ? ' width="' . (int) $thumb_size . '" height="' . (int) $thumb_size . '"' : '';

// Legacy data-* attr per surface (BC with existing JS/markup expectations).
$legacy_data_attr = $context === 'store'
    ? ' data-vendor-id="' . esc_attr($container_id) . '"'
    : ' data-product-id="' . esc_attr($container_id) . '"';

$wrapper_class = trim('yayrev-media-grid yayrev-media-grid--' . $context . ' yayrev-product-media ' . $extra_class);
?>
<div class="<?php echo esc_attr($wrapper_class); ?>" data-context="<?php echo esc_attr($context); ?>" data-id="<?php echo esc_attr($container_id); ?>"<?php echo $legacy_data_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
    <?php if ($show_header) : ?>
        <div class="yayrev-media-grid__header yayrev-product-media-header">
            <h3 class="yayrev-media-grid__title yayrev-product-media-title">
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
                <button type="button" class="yayrev-media-grid__view-all yayrev-product-media-view-all" data-action="view-all">
                    <?php esc_html_e('See all', 'yay-customer-reviews-woocommerce'); ?>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="9 18 15 12 9 6"></polyline>
                    </svg>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="yayrev-media-grid__grid yayrev-product-media-grid">
        <?php foreach ($preview_items as $index => $item) :
            $is_video = ($item['type'] ?? 'image') === 'video';
            $thumb    = $item['thumbnail'] ?? '';
            $is_more  = $show_all_link && $index === $preview_count - 1;
            ?>
            <div class="yayrev-media-grid__item yayrev-product-media-item"
                 data-index="<?php echo esc_attr($index); ?>"
                 data-type="<?php echo esc_attr($item['type'] ?? 'image'); ?>"
                 data-review-id="<?php echo esc_attr($item['review_id'] ?? 0); ?>"
                 data-source="<?php echo esc_attr($item['source'] ?? 'product'); ?>"
                 <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($item['url'] ?? ''); ?>"<?php endif; ?>>
                <?php if ($is_video) : ?>
                    <div class="yayrev-media-grid__video yayrev-product-media-video">
                        <img src="<?php echo $thumb ? esc_url($thumb) : esc_attr($placeholder_svg); ?>" alt="" loading="lazy"<?php echo $dim_attr; ?> />
                        <span class="yayrev-media-grid__play yayrev-product-media-play">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5,3 19,12 5,21"/>
                            </svg>
                        </span>
                    </div>
                <?php else : ?>
                    <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($item['alt'] ?? ''); ?>" loading="lazy"<?php echo $dim_attr; ?> />
                <?php endif; ?>

                <?php if ($is_more) : ?>
                    <div class="yayrev-media-grid__more yayrev-product-media-more" data-action="view-all">
                        <span><?php echo $more_label === 'text'
                            ? esc_html__('More', 'yay-customer-reviews-woocommerce')
                            : '+' . esc_html($total - $preview_count); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php /* Sibling of the grid wrapper: media-gallery.js resolves the JSON via siblings()/closest(). */ ?>
<script type="application/json" class="yayrev-media-grid__data yayrev-product-media-data"><?php
    echo wp_json_encode($media, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
