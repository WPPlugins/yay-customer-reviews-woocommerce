<?php
/**
 * Display single product reviews (comments)
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/single-product-reviews.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 9.7.0
 */

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\ReviewAccessService;
use YayRev\Services\ReviewDisplayService;
use YayRev\Services\ReviewFilterService;

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! comments_open() ) {
	return;
}

$wrapper_class = apply_filters('yayrev_reviews_wrapper_class', 'woocommerce-Reviews yayrev-reviews');
// The form moves in the markup, not by CSS order, so tab order matches what shoppers see.
$form_first = yayrev_container()->get( ReviewDisplayService::class )->get_product_reviews_layout() === 'form_above';
yayrev_container()->get( ReviewFilterService::class )->begin_list_page();
?>
<div id="reviews" class="<?php echo esc_attr($wrapper_class); ?>">
	<?php if ( $form_first ) : ?>
		<?php yayrev_get_template( 'review-form/native-form.php', array( 'product' => $product ) ); ?>
	<?php endif; ?>
	<div id="comments">
		<?php $count = $product->get_review_count() ?? 0; ?>
		<?php if ( wc_review_ratings_enabled() ) : ?>
			<p class="yayrev-reviews-eyebrow"><?php echo esc_html( get_the_title() ); ?></p>
			<h3 class="woocommerce-Reviews-title">
				<?php
				// Still passed through WooCommerce's filter so themes and plugins can reword it.
				echo apply_filters( 'woocommerce_reviews_title', esc_html__( 'Ratings & reviews', 'yay-customer-reviews-woocommerce' ), $count, $product ); // WPCS: XSS ok.
				?>
			</h3>
		<?php endif; ?>

		<?php
		/** @var ReviewAccessService $review_access */
		$review_access = yayrev_container()->get( ReviewAccessService::class );
		if ( ! $review_access->can_view_product_reviews() ) :
			echo $review_access->render_login_gate();
		else :
		?>
		<?php do_action('yayrev_before_reviews_list'); ?>
		<?php
		// Filters in the URL are applied on first paint, so the heading counts what they leave.
		$list_count = yayrev_container()->get( ReviewFilterService::class )->get_url_filtered_total( $product->get_id() ) ?? $count;
		?>
		<h3 class="yayrev-reviews-list-title">
			<?php esc_html_e( 'Customer reviews', 'yay-customer-reviews-woocommerce' ); ?>
			<?php if ( $count > 0 ) : ?>
				<span class="yayrev-reviews-list-count"><?php echo esc_html( number_format_i18n( $list_count ) ); ?></span>
			<?php endif; ?>
		</h3>
		<?php if ( have_comments() ) : ?>
			<ol class="commentlist">
				<?php wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', array( 'callback' => 'woocommerce_comments', 'reverse_top_level' => false ) ) ); ?>
			</ol>
			<?php
			if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) :
				echo '<nav class="woocommerce-pagination yayrev-ajax-pagination">';
				paginate_comments_links(
					apply_filters(
						'woocommerce_comment_pagination_args',
						array(
							'prev_text' => is_rtl() ? '&rarr;' : '&larr;',
							'next_text' => is_rtl() ? '&larr;' : '&rarr;',
							'type'      => 'list',
						)
					)
				);
				echo '</nav>';
			endif;
			?>
		<?php else :
			// No reviews at all vs. a filter that matched none. ReviewFilterRequest::from_url()
			// always returns a request, so it can't tell the two apart.
			$have_no_reviews = (int) $product->get_review_count() === 0;
			$filter_bar_enabled = (bool) yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class)->get('filter_bar.enabled', true);
			if ( $have_no_reviews ) {
				yayrev_empty_state([
					'title' => __('No reviews yet', 'yay-customer-reviews-woocommerce'),
					'text'  => __('Be the first to share what you think of this product.', 'yay-customer-reviews-woocommerce'),
				]);
			} else {
				yayrev_empty_state([
					'title'        => __('No matching reviews', 'yay-customer-reviews-woocommerce'),
					'text'         => __('Try other filters, or clear them to see every review.', 'yay-customer-reviews-woocommerce'),
					'action_label' => $filter_bar_enabled ? __('Clear all filters', 'yay-customer-reviews-woocommerce') : '',
					'action_class' => 'yayrev-clear-all',
				]);
			}
		endif; ?>
		<?php do_action('yayrev_after_reviews_list'); ?>
		<?php endif; ?>
	</div>

	<?php if ( ! $form_first ) : ?>
		<?php yayrev_get_template( 'review-form/native-form.php', array( 'product' => $product ) ); ?>
	<?php endif; ?>
</div>
<?php yayrev_container()->get( ReviewFilterService::class )->end_list_page(); ?>
