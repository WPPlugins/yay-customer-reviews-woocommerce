<?php
/**
 * All Reviews Widget - Pagination
 *
 * @var int $total Total reviews
 * @var int $pages Total pages
 * @var int $current Current page
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;
?>

<nav class="yayrev-widget__pagination" aria-label="<?php esc_attr_e('Reviews pagination', 'yay-customer-reviews-woocommerce'); ?>">
    <button type="button"
            class="yayrev-widget__page-btn yayrev-widget__page-btn--prev"
            <?php disabled($current, 1); ?>
            data-page="<?php echo esc_attr($current - 1); ?>">
        <span class="screen-reader-text"><?php esc_html_e('Previous page', 'yay-customer-reviews-woocommerce'); ?></span>
        &larr;
    </button>

    <div class="yayrev-widget__page-numbers">
        <?php
        $range = 2;
        $show_dots_start = false;
        $show_dots_end = false;

        for ($i = 1; $i <= $pages; $i++) :
            if ($i === 1 || $i === $pages || ($i >= $current - $range && $i <= $current + $range)) :
                ?>
                <button type="button"
                        class="yayrev-widget__page-btn <?php echo $i === $current ? 'yayrev-widget__page-btn--active' : ''; ?>"
                        data-page="<?php echo esc_attr($i); ?>"
                        <?php disabled($i, $current); ?>>
                    <?php echo esc_html($i); ?>
                </button>
                <?php
            elseif ($i < $current - $range && !$show_dots_start) :
                $show_dots_start = true;
                ?>
                <span class="yayrev-widget__page-dots">&hellip;</span>
                <?php
            elseif ($i > $current + $range && !$show_dots_end) :
                $show_dots_end = true;
                ?>
                <span class="yayrev-widget__page-dots">&hellip;</span>
                <?php
            endif;
        endfor;
        ?>
    </div>

    <button type="button"
            class="yayrev-widget__page-btn yayrev-widget__page-btn--next"
            <?php disabled($current, $pages); ?>
            data-page="<?php echo esc_attr($current + 1); ?>">
        <span class="screen-reader-text"><?php esc_html_e('Next page', 'yay-customer-reviews-woocommerce'); ?></span>
        &rarr;
    </button>
</nav>
