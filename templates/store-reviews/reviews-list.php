<?php
/**
 * Store Reviews List Template
 *
 * @var array $reviews
 * @var array $pagination
 * @var bool $has_reviews
 * @var float $average_rating
 * @var int $total_reviews
 * @var array $rating_distribution
 * @var int $vendor_id
 * @var string $vendor_name
 * @var bool $show_summary
 * @var string $current_url
 * @var \YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService $display_service
 * @var int $min_rating
 * @var bool $show_review_button
 * @var string $review_button_text
 * @var bool $can_review
 * @var string|null $cannot_review_reason
 * @var string $review_form_html
 * @var bool $reviews_login_required
 * @var string $login_gate_html
 */

defined('ABSPATH') || exit;

$current_rating = isset($_GET['rating']) ? absint($_GET['rating']) : 0;
$current_sort = isset($_GET['sort']) ? sanitize_text_field($_GET['sort']) : 'newest';
$min_rating = isset($min_rating) ? absint($min_rating) : 0;

// Central renderer + default stars type for the single-icon filter buttons.
$store_rating_type = yayrev_rating_type();
?>

<div class="yayrev-store-reviews" data-vendor="<?php echo esc_attr($vendor_id); ?>">

    <?php if ($show_summary) : ?>
        <div class="yayrev-store-reviews__summary">
            <?php
            yayrev_get_template('store-reviews/rating-summary.php', [
                'average_rating' => $average_rating,
                'total_reviews' => $total_reviews,
                'rating_distribution' => $rating_distribution,
                'vendor_name' => $vendor_name,
                'min_rating' => $min_rating,
            ]);
            ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($reviews_login_required)) : ?>
        <?php echo $login_gate_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <?php else : ?>

    <?php if (!empty($show_media_gallery) && !empty($media_gallery)) : ?>
        <div class="yayrev-store-reviews__media-gallery">
            <?php
            // Routed through the template path so a theme override of
            // store-reviews/store-media.php still applies; the default template
            // is a shim that forwards to yayrev_media_grid().
            yayrev_get_template('store-reviews/store-media.php', [
                'media'         => $media_gallery,
                'counts'        => $media_counts,
                'context'       => 'store',
                'container_id'  => $vendor_id,
                'preview_count' => $media_preview_count ?? 6,
                'thumb_size'    => 80,
                'show_header'   => true,
                'vendor_id'     => $vendor_id,
            ]);
            ?>
        </div>
    <?php endif; ?>

    <?php if ($has_reviews) : ?>

        <!-- Filters -->
        <div class="yayrev-store-reviews__filters">
            <div class="yayrev-store-reviews__sort-wrap">
                <label for="yayrev-store-sort" class="screen-reader-text">
                    <?php esc_html_e('Sort reviews', 'yay-customer-reviews-woocommerce'); ?>
                </label>
                <select id="yayrev-store-sort" class="yayrev-store-reviews__sort" name="sort">
                    <option value="newest" <?php selected($current_sort, 'newest'); ?>>
                        <?php esc_html_e('Newest First', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <option value="oldest" <?php selected($current_sort, 'oldest'); ?>>
                        <?php esc_html_e('Oldest First', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <option value="highest" <?php selected($current_sort, 'highest'); ?>>
                        <?php esc_html_e('Highest Rated', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <option value="lowest" <?php selected($current_sort, 'lowest'); ?>>
                        <?php esc_html_e('Lowest Rated', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <?php if (yayrev_get_setting('store_reviews.helpful_voting_enabled', false)) : ?>
                    <option value="helpful" <?php selected($current_sort, 'helpful'); ?>>
                        <?php esc_html_e('Most Helpful', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="yayrev-store-reviews__rating-filter" role="group" aria-label="<?php esc_attr_e('Filter by rating', 'yay-customer-reviews-woocommerce'); ?>">
                <button type="button"
                    class="yayrev-filter-btn <?php echo $current_rating === 0 ? 'yayrev-filter-btn--active' : ''; ?>"
                    data-rating="">
                    <?php esc_html_e('All', 'yay-customer-reviews-woocommerce'); ?>
                </button>
                <?php for ($i = 5; $i >= 1; $i--) : ?>
                    <button type="button"
                        class="yayrev-filter-btn <?php echo $current_rating === $i ? 'yayrev-filter-btn--active' : ''; ?>"
                        data-rating="<?php echo esc_attr($i); ?>">
                        <?php echo esc_html($i); ?>
                        <span class="yayrev-star-icon"><?php echo yayrev_rating_icon($store_rating_type, $i); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    </button>
                <?php endfor; ?>
            </div>
        </div>

        <!-- Reviews List -->
        <div class="yayrev-store-reviews__list">
            <?php foreach ($reviews as $review) : ?>
                <?php yayrev_get_template('store-reviews/single-review.php', [
                    'review'           => $review,
                    'display_service'  => $display_service ?? null,
                    'criteria_options' => $criteria_options ?? [],
                ]); ?>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($pagination['pages'] > 1) : ?>
            <nav class="yayrev-store-reviews__pagination" aria-label="<?php esc_attr_e('Reviews pagination', 'yay-customer-reviews-woocommerce'); ?>">
                <?php
                $pagination_args = [
                    'base' => add_query_arg('review-page', '%#%', $current_url ?? ''),
                    'format' => '',
                    'current' => $pagination['current'],
                    'total' => $pagination['pages'],
                    'prev_text' => '<span class="screen-reader-text">' . __('Previous', 'yay-customer-reviews-woocommerce') . '</span><span aria-hidden="true">&laquo;</span>',
                    'next_text' => '<span class="screen-reader-text">' . __('Next', 'yay-customer-reviews-woocommerce') . '</span><span aria-hidden="true">&raquo;</span>',
                    'type' => 'list',
                ];

                // Preserve current filters in pagination
                if ($current_rating > 0) {
                    $pagination_args['add_args'] = ['rating' => $current_rating];
                }
                if ($current_sort !== 'newest') {
                    $pagination_args['add_args']['sort'] = $current_sort;
                }

                echo paginate_links($pagination_args);
                ?>
            </nav>
        <?php endif; ?>

    <?php else : ?>

        <div class="yayrev-store-reviews__empty">
            <svg class="yayrev-store-reviews__empty-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
            </svg>
            <p><?php esc_html_e('No reviews yet. Be the first to share your experience!', 'yay-customer-reviews-woocommerce'); ?></p>
        </div>

    <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($show_review_button)) : ?>
        <?php if (!empty($can_review)) : ?>
            <div class="yayrev-store-reviews__write-cta">
                <p><?php esc_html_e('Have you shopped with us?', 'yay-customer-reviews-woocommerce'); ?></p>
                <button type="button" class="yayrev-btn yayrev-btn--primary yayrev-store-review-dialog-trigger">
                    <?php echo esc_html($review_button_text); ?>
                </button>
            </div>

            <template id="yayrev-store-review-dialog-tpl">
                <div class="yayrev-store-review-dialog-overlay">
                    <div class="yayrev-store-review-dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>">
                        <button type="button" class="yayrev-store-review-dialog__close" aria-label="<?php esc_attr_e('Close', 'yay-customer-reviews-woocommerce'); ?>">&times;</button>
                        <div class="yayrev-store-review-dialog__body">
                            <?php echo $review_form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </div>
                </div>
            </template>
        <?php elseif (!empty($cannot_review_reason)) : ?>
            <div class="yayrev-store-reviews__write-cta">
                <?php if ($cannot_review_reason === 'login_required') : ?>
                    <p><?php esc_html_e('Please log in to write a review.', 'yay-customer-reviews-woocommerce'); ?></p>
                    <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>" class="yayrev-btn yayrev-btn--primary">
                        <?php esc_html_e('Log In', 'yay-customer-reviews-woocommerce'); ?>
                    </a>
                <?php elseif ($cannot_review_reason === 'already_reviewed') : ?>
                    <p><?php esc_html_e('You have already reviewed this store. Thank you for your feedback!', 'yay-customer-reviews-woocommerce'); ?></p>
                <?php elseif ($cannot_review_reason === 'cooldown') : ?>
                    <p><?php esc_html_e('Thank you for your previous review! You can submit another review soon.', 'yay-customer-reviews-woocommerce'); ?></p>
                <?php elseif ($cannot_review_reason === 'purchase_required') : ?>
                    <p><?php esc_html_e('Only customers who have made a purchase can write a review.', 'yay-customer-reviews-woocommerce'); ?></p>
                    <a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>" class="yayrev-btn yayrev-btn--primary">
                        <?php esc_html_e('Browse Products', 'yay-customer-reviews-woocommerce'); ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

</div>
