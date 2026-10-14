<?php
/**
 * Single Store Review Page Template
 *
 * Renders a standalone public page for one store review at /store-reviews/{id}.
 * Parallel to templates/review-page/single-review-page.php (product reviews) -
 * re-derives and re-validates from the query var rather than trusting
 * StoreSingleReviewHooks::load_template()'s check, same defence-in-depth pattern.
 *
 * Reuses templates/store-reviews/single-review.php for the actual review card so
 * the review markup stays in one place, shared with the reviews list/shortcode/
 * block/AJAX endpoints (show_copy_link=false hides the copy-link button that
 * those other call sites get - moot when you're already on the review's own page).
 *
 * Not gated on the store_reviews.enabled setting - see StoreSingleReviewHooks'
 * class docblock; an already-shared link should keep resolving even if the
 * feature is later turned off.
 *
 * @package YayReviews\Templates
 */

defined('ABSPATH') || exit;

use YayRev\Premium\StoreReviews\Models\StoreReviewMedia;
use YayRev\Premium\StoreReviews\Models\StoreReviewReply;
use YayRev\Premium\StoreReviews\Repositories\StoreReviewRepository;
use YayRev\Premium\StoreReviews\Services\StoreReviewCollectionService;
use YayRev\Premium\StoreReviews\Services\StoreReviewDisplayService;
use YayRev\Services\ReviewAccessService;

$review_id = absint(get_query_var('yayrev_store_review_id'));
$repository = yayrev_container()->get(StoreReviewRepository::class);
$review = $review_id ? $repository->find($review_id) : null;

$display_service = yayrev_container()->get(StoreReviewDisplayService::class);

if (!$review || !$review->is_approved()) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
    include get_404_template();
    exit;
}

$review->set_media(StoreReviewMedia::get_for_review($review_id));
$review->set_replies(StoreReviewReply::get_for_review($review_id));

$criteria_options = yayrev_container()->get(StoreReviewCollectionService::class)->get_criteria_options();

$access_service = yayrev_container()->get(ReviewAccessService::class);
$can_view = $access_service->can_view_store_reviews();

yayrev_page_header();
?>

<div class="yayrev-store-review-page">
    <div class="yayrev-store-review-page__container">
        <?php if (!$can_view) : ?>
            <?php echo $access_service->render_login_gate(null, 'store-review-page', \YayRev\Premium\StoreReviews\Hooks\StoreSingleReviewHooks::get_review_url($review_id)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by render_login_gate() ?>
        <?php else : ?>
            <?php
            yayrev_get_template('store-reviews/single-review.php', [
                'review'           => $review,
                'display_service'  => $display_service,
                'criteria_options' => $criteria_options,
                'show_copy_link'   => false,
            ]);
            ?>
        <?php endif; ?>
    </div>
</div>

<?php yayrev_page_footer(); ?>
