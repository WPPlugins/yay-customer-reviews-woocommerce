<?php
/**
 * Rating Summary — average score block (score, stars, "Based on N reviews").
 *
 * Shared by the classic, hero and histogram layouts; each layout restyles it
 * through its wrapper modifier. Markup is the original classic block, unchanged.
 *
 * @var array $summary Summary data from RatingSummaryService
 */

defined('ABSPATH') || exit;

$average = $summary['average_rating'];
$rating_type = $summary['rating_type'];
$display_mode = $rating_type['display_mode'] ?? 'progressive';
?>
    <!-- Average Score Section -->
    <div class="yayrev-rating-summary__average">
        <div class="yayrev-rating-summary__score-wrapper">
            <span class="yayrev-rating-summary__score"><?php echo esc_html(number_format($average, 1)); ?></span>
            <div class="yayrev-rating-summary__stars yayrev-rating-summary__stars--<?php echo esc_attr($display_mode); ?>">
                <?php
                // Average rating stars via the central renderer.
                echo yayrev_rating_html((float) $average, $rating_type, 'yayrev-rating-summary__render'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </div>
        </div>
<?php yayrev_get_template('rating-summary/partials/count-line.php', ['summary' => $summary]); ?>
    </div>
