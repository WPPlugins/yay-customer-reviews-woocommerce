<?php
/**
 * All Reviews Widget - Main Layout
 *
 * @var array $atts Shortcode attributes
 * @var array $reviews Initial reviews
 * @var int $total Total review count
 * @var int $pages Total pages
 * @var int $current_page Current page number
 * @var array $wall_media Cross-product media items for the media wall (empty if disabled)
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$widget_id = 'yayrev-all-reviews-' . wp_unique_id();
?>

<div id="<?php echo esc_attr($widget_id); ?>"
     class="yayrev-widget yayrev-all-reviews-widget"
     data-config="<?php echo esc_attr(wp_json_encode($atts)); ?>">

    <?php if ($atts['show_filters']) : ?>
        <?php yayrev_get_template('widgets/all-reviews/filters.php', [
            'atts' => $atts,
        ]); ?>
    <?php endif; ?>

    <?php if (!empty($atts['show_media_wall']) && !empty($wall_media)) : ?>
        <?php yayrev_get_template('widgets/all-reviews/media-wall.php', [
            'media'         => $wall_media,
            'counts'        => $wall_counts ?? [],
            'preview_count' => $wall_preview_count ?? 6,
        ]); ?>
    <?php endif; ?>

    <div class="yayrev-widget__content">
        <div class="yayrev-widget__header">
            <span class="yayrev-widget__count">
                <?php yayrev_get_template('widgets/all-reviews/count.php', [
                    'total'    => $total,
                    'current'  => $current_page,
                    'per_page' => $atts['per_page'],
                    'shown'    => count($reviews),
                ]); ?>
            </span>
        </div>

        <div class="yayrev-widget__reviews <?php 
        ?>">
            <?php if (empty($reviews)) : ?>
                <?php yayrev_get_template('widgets/all-reviews/empty.php'); ?>
            <?php else : ?>
                <?php foreach ($reviews as $review) : ?>
                    <?php yayrev_get_template('widgets/all-reviews/review-item.php', [
                        'review'       => $review,
                        'show_product' => $atts['show_product'],
                        'show_author'  => $atts['show_author'] ?? true,
                        'show_date'    => $atts['show_date'] ?? true,
                        'show_verified' => $atts['show_verified'] ?? true,
                        'show_badges'  => $atts['show_badges'] ?? true,
                        'show_media'   => $atts['show_media'] ?? true,
                        'show_topics'  => $atts['show_topics'] ?? true,
                        'show_replies' => $atts['show_replies'] ?? true,
                        'related'      => $atts['related'] ?? null,
                    ]); ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($pages > 1) : ?>
            <?php yayrev_get_template('widgets/all-reviews/pagination.php', [
                'total'   => $total,
                'pages'   => $pages,
                'current' => $current_page,
            ]); ?>
        <?php endif; ?>
    </div>

    <div class="yayrev-widget__loading" style="display: none;">
        <div class="yayrev-widget__spinner"></div>
        <span><?php esc_html_e('Loading reviews...', 'yay-customer-reviews-woocommerce'); ?></span>
    </div>
</div>
