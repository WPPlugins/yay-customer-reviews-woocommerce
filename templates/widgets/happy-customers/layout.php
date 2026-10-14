<?php
/**
 * Happy Customers Widget - Main Layout
 *
 * Section order matches the approved reference UI: summary header (average +
 * distribution bars + media wall) → tabs/toolbar → review rows → pagination.
 *
 * @var array      $atts Shortcode attributes
 * @var array      $reviews Combined reviews [{type: 'product'|'store', data: Review|StoreReview}]
 * @var int        $total Total review count (current filter scope)
 * @var int        $pages Total pages
 * @var int        $current_page Current page number
 * @var array|null $stats Widget-scope aggregate stats (null when summary is disabled)
 * @var array      $wall_media Recent media items for the wall
 * @var array|null $type_counts Per-type counts under active filters (null when filters are disabled)
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$widget_id = 'yayrev-happy-customers-' . wp_unique_id();
?>

<div id="<?php echo esc_attr($widget_id); ?>"
     class="yayrev-widget yayrev-all-reviews-widget yayrev-happy-customers-widget yayrev-hc"
     data-config="<?php echo esc_attr(wp_json_encode($atts)); ?>">

    <?php if ($atts['show_summary'] && !empty($stats) && $stats['total'] > 0) : ?>
        <?php yayrev_get_template('widgets/happy-customers/summary.php', [
            'stats'              => $stats,
            'wall_media'         => $atts['show_media_wall'] ? $wall_media : [],
            'wall_counts'        => $wall_counts ?? [],
            'wall_preview_count' => $wall_preview_count ?? 6,
            'atts'               => $atts,
        ]); ?>
    <?php elseif ($atts['show_media_wall'] && !empty($wall_media)) : ?>
        <?php yayrev_get_template('widgets/happy-customers/media-wall.php', [
            'wall_media'         => $wall_media,
            'wall_counts'        => $wall_counts ?? [],
            'wall_preview_count' => $wall_preview_count ?? 6,
        ]); ?>
    <?php endif; ?>

    <?php if ($atts['show_filters']) : ?>
        <?php yayrev_get_template('widgets/happy-customers/filters.php', [
            'atts'        => $atts,
            'type_counts' => $type_counts,
        ]); ?>
    <?php endif; ?>

    <div class="yayrev-widget__content">
        <span class="yayrev-widget__count screen-reader-text" aria-live="polite">
            <?php
            printf(
                /* translators: %s: review count */
                esc_html(_n('%s review', '%s reviews', $total, 'yay-customer-reviews-woocommerce')),
                esc_html(number_format_i18n($total))
            );
            ?>
        </span>

        <div class="yayrev-widget__reviews yayrev-hc__reviews">
            <?php if (empty($reviews)) : ?>
                <?php yayrev_get_template('widgets/all-reviews/empty.php'); ?>
            <?php else : ?>
                <?php foreach ($reviews as $item) : ?>
                    <?php yayrev_get_template('widgets/happy-customers/review-item.php', [
                        'item'            => $item,
                        'show_author'     => $atts['show_author'],
                        'show_date'       => $atts['show_date'],
                        'show_verified'   => $atts['show_verified'],
                        'show_badges'     => $atts['show_badges'],
                        'show_media'      => $atts['show_media'],
                        'show_votes'      => $atts['show_votes'],
                        'show_topics'     => $atts['show_topics'],
                        'related'         => $atts['related'] ?? null,
                        'show_replies'    => $atts['show_replies'],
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
