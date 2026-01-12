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
?>

<div class="yayrev-review-media" data-review-id="<?php echo esc_attr($review_id); ?>">
    <div class="yayrev-media-thumbnails">
        <?php foreach ($media as $index => $item) : ?>
            <?php
            $is_video = $item['type'] === 'video';
            $has_thumbnail = !empty($item['thumbnail']);
            $placeholder_svg = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="#1a1a2e" width="100" height="100"/><polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/></svg>');
            ?>
            <div class="yayrev-media-thumb"
                 data-index="<?php echo esc_attr($index); ?>"
                 data-type="<?php echo esc_attr($item['type']); ?>"
                 <?php if ($is_video) : ?>data-video-url="<?php echo esc_url($item['url']); ?>"<?php endif; ?>>
                <?php if ($is_video) : ?>
                    <div class="yayrev-video-thumb">
                        <img src="<?php echo $has_thumbnail ? esc_url($item['thumbnail']) : esc_attr($placeholder_svg); ?>" alt="" loading="lazy" />
                        <span class="yayrev-play-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5,3 19,12 5,21"/>
                            </svg>
                        </span>
                    </div>
                <?php else : ?>
                    <img src="<?php echo esc_url($item['thumbnail']); ?>" alt="<?php echo esc_attr($item['alt']); ?>" loading="lazy" />
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Hidden data for modal -->
<script type="application/json" class="yayrev-media-data">
<?php echo wp_json_encode($media); ?>
</script>
