<?php
/**
 * New Review Page Template
 *
 * Renders a standalone public page at /reviews/new for submitting a review,
 * using the same native comment_form() the product page uses. When no product
 * can be resolved from context, shows a searchable picker instead; selecting
 * one AJAX-swaps in the form (see review-product-picker.js / new-review-page.js).
 *
 * @package YayReviews\Templates
 */

defined('ABSPATH') || exit;

// This page embeds per-user eligibility state (a REST nonce, already-reviewed
// status) in its markup - it must never be served from a full-page cache.
nocache_headers();

/** @var \YayRev\Hooks\NewReviewPageHooks $new_review_page_hooks */
$new_review_page_hooks = yayrev_container()->get(\YayRev\Hooks\NewReviewPageHooks::class);
$context_product_id    = $new_review_page_hooks->get_context_product_id();

yayrev_page_header();
?>

<div class="yayrev-new-review-page">
    <div class="yayrev-new-review-page__container">

        <h1 class="yayrev-new-review-page__heading">
            <?php esc_html_e('Write a Review', 'yay-customer-reviews-woocommerce'); ?>
        </h1>

        <!-- AJAX submit notice slot (new-review-page.js) - outside #yayrev-new-review-form
             so it survives that container's innerHTML swaps. Always starts hidden. -->
        <div id="yayrev-new-review-notice" class="yayrev-new-review-page__notice" role="alert" hidden></div>

        <?php if ($context_product_id) : ?>

            <div id="yayrev-new-review-form" class="yayrev-new-review-page__form">
                <?php echo $new_review_page_hooks->render_review_form_html($context_product_id); // phpcs:ignore WordPress.Security.EscapeOutput -- self-generated from escaped WC/WP building blocks, see render_review_form_html(). ?>
            </div>

        <?php else : ?>


            <div class="yayrev-product-picker" data-yayrev-product-picker>
                <label class="yayrev-product-picker__label" for="yayrev-product-picker-input">
                    <?php esc_html_e('Choose a product to review', 'yay-customer-reviews-woocommerce'); ?>
                </label>

                <div class="yayrev-product-picker__field" role="combobox" aria-haspopup="listbox" aria-owns="yayrev-product-picker-listbox" aria-expanded="false">
                    <input
                        type="search"
                        id="yayrev-product-picker-input"
                        class="yayrev-product-picker__input"
                        placeholder="<?php esc_attr_e('Search for a product...', 'yay-customer-reviews-woocommerce'); ?>"
                        autocomplete="off"
                        aria-autocomplete="list"
                        aria-controls="yayrev-product-picker-listbox"
                    />
                    <ul id="yayrev-product-picker-listbox" class="yayrev-product-picker__list" role="listbox" hidden></ul>
                </div>

                <div class="yayrev-product-picker__status" role="status" aria-live="polite"></div>
                <div class="yayrev-product-picker__selected" hidden></div>
            </div>

            <div id="yayrev-new-review-form" class="yayrev-new-review-page__form" hidden></div>

        <?php endif; ?>

    </div>
</div>

<?php yayrev_page_footer(); ?>
