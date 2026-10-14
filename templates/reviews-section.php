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

use YayRev\Http\Requests\ReviewFilterRequest;
use YayRev\Contracts\SettingsInterface;
use YayRev\Services\ReviewAccessService;

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! comments_open() ) {
	return;
}

$wrapper_class = apply_filters('yayrev_reviews_wrapper_class', 'woocommerce-Reviews yayrev-reviews');
?>
<div id="reviews" class="<?php echo esc_attr($wrapper_class); ?>">
	<div id="comments">
		<h3 class="woocommerce-Reviews-title">
			<?php
			$count = $product->get_review_count() ?? 0;
			if ( wc_review_ratings_enabled() ) {
				/* translators: 1: reviews count 2: product name */
				$reviews_title = sprintf( esc_html( _n( '%1$s review for %2$s', '%1$s reviews for %2$s', $count, 'woocommerce' ) ), esc_html( $count ), '<span>' . get_the_title() . '</span>' );
				echo apply_filters( 'woocommerce_reviews_title', $reviews_title, $count, $product ); // WPCS: XSS ok.
			}
			?>
		</h3>

		<?php
		/** @var ReviewAccessService $review_access */
		$review_access = yayrev_container()->get( ReviewAccessService::class );
		if ( ! $review_access->can_view_product_reviews() ) :
			echo $review_access->render_login_gate();
		else :
		?>
		<?php do_action('yayrev_before_reviews_list'); ?>
		<h3 class="yayrev-reviews-list-title">
			<?php esc_html_e( 'Customer reviews', 'yay-customer-reviews-woocommerce' ); ?>
		</h3>
		<?php if ( have_comments() ) : ?>
			<ol class="commentlist">
				<?php wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', array( 'callback' => 'woocommerce_comments' ) ) ); ?>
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
			$request = ReviewFilterRequest::from_url($product->get_id());
			$have_no_reviews = ! $request;
			$filter_bar_enabled = (bool) yayrev_container()->get(\YayRev\Contracts\SettingsInterface::class)->get('filter_bar.enabled', true);
			$title = esc_html__('No reviews found', 'yay-customer-reviews-woocommerce');
			$clear_text = '';
            if ( $have_no_reviews ) {
				$message = esc_html__('No reviews found. Be the first to review this product.', 'yay-customer-reviews-woocommerce');
			} else {
				$message = esc_html__('No reviews match your current filters. Try adjusting or clearing your filters to see more reviews.', 'yay-customer-reviews-woocommerce');
				$clear_text = esc_html__('Clear all filters', 'yay-customer-reviews-woocommerce');
			}
            echo sprintf(
               '<div class="yayrev-empty-state">
                   <div class="yayrev-empty-state__icon">
                       <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                           <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                           <path d="M10 7v6m-3-3h6"/>
                       </svg>
                   </div>
                   <h3 class="yayrev-empty-state__title">%s</h3>
                   <p class="yayrev-empty-state__message">%s</p>
				   %s
               </div>',
               $title,
               $message,
               ( $have_no_reviews || ! $filter_bar_enabled ) ? '' : sprintf( '<button type="button" class="yayrev-empty-state__action yayrev-clear-all">%s</button>', $clear_text )
           );
		endif; ?>
		<?php do_action('yayrev_after_reviews_list'); ?>
		<?php endif; ?>
	</div>

	<?php yayrev_get_template( 'review-form/native-form.php', array( 'product' => $product ) ); ?>
</div>
