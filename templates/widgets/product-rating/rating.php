<?php
/**
 * Product Rating Widget Template
 *
 * @var array  $summary       Summary data from RatingSummaryService
 * @var string $stars_html    Pre-rendered star rating HTML
 * @var bool   $show_overall  Whether to show "X.X out of 5" text
 */

defined('ABSPATH') || exit;

$average = (float) $summary['average_rating'];
$levels = (int) $summary['levels'];
?>

<div class="yayrev-product-rating">
    <?php echo $stars_html; // Escaped by render_rating_html() ?>
    <?php if ($show_overall) : ?>
        <span class="yayrev-product-rating__overall">
            <?php
            echo esc_html(
                sprintf(
                    /* translators: %s: numeric average rating e.g. 3.8 */
                    __('%s out of %d', 'yay-customer-reviews-woocommerce'),
                    number_format_i18n($average, 1),
                    $levels
                )
            );
            ?>
        </span>
    <?php endif; ?>
</div>
