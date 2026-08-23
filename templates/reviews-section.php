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

	<?php if ( get_option( 'woocommerce_review_rating_verification_required' ) === 'no' || wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) : ?>
		<?php
		$commenter    = wp_get_current_commenter();
		$comment_form = array(
			/* translators: %s is product title */
			'title_reply'         => have_comments() ? esc_html__( 'Add a review', 'woocommerce' ) : sprintf( esc_html__( 'Be the first to review &ldquo;%s&rdquo;', 'woocommerce' ), get_the_title() ),
			/* translators: %s is product title */
			'title_reply_to'      => esc_html__( 'Leave a Reply to %s', 'woocommerce' ),
			'title_reply_before'  => '<h3 id="reply-title" class="comment-reply-title" role="heading" aria-level="3" style="margin-bottom: 1rem;">',
			'title_reply_after'   => '</h3>',
			'comment_notes_after' => '',
			'label_submit'        => esc_html__( 'Submit', 'woocommerce' ),
			'logged_in_as'        => '',
			'comment_field'       => '',
		);

		$name_email_required = (bool) get_option( 'require_name_email', 1 );
		$fields              = array(
			'author' => array(
				'label'        => __( 'Name', 'woocommerce' ),
				'type'         => 'text',
				'value'        => $commenter['comment_author'],
				'required'     => $name_email_required,
				'autocomplete' => 'name',
			),
			'email'  => array(
				'label'        => __( 'Email', 'woocommerce' ),
				'type'         => 'email',
				'value'        => $commenter['comment_author_email'],
				'required'     => $name_email_required,
				'autocomplete' => 'email',
			),
		);

		$comment_form['fields'] = array();

		foreach ( $fields as $key => $field ) {
			$field_html  = '<p class="comment-form-' . esc_attr( $key ) . '">';
			$field_html .= '<label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] );

			if ( $field['required'] ) {
				$field_html .= '&nbsp;<span class="required">*</span>';
			}

			$field_html .= '</label><input id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $field['type'] ) . '" autocomplete="' . esc_attr( $field['autocomplete'] ) . '" value="' . esc_attr( $field['value'] ) . '" size="30" ' . ( $field['required'] ? 'required' : '' ) . ' /></p>';

			$comment_form['fields'][ $key ] = $field_html;
		}

		$account_page_url = wc_get_page_permalink( 'myaccount' );
		if ( $account_page_url ) {
			/* translators: %s opening and closing link tags respectively */
			$comment_form['must_log_in'] = '<p class="must-log-in">' . sprintf( esc_html__( 'You must be %1$slogged in%2$s to post a review.', 'woocommerce' ), '<a href="' . esc_url( $account_page_url ) . '">', '</a>' ) . '</p>';
		}

		if ( wc_review_ratings_enabled() ) {
			$comment_form['comment_field'] = '<div class="comment-form-rating"><label for="rating" id="comment-form-rating-label">' . esc_html__( 'Your rating', 'woocommerce' ) . ( wc_review_ratings_required() ? '&nbsp;<span class="required">*</span>' : '' ) . '</label><select name="rating" id="rating" required>
				<option value="">' . esc_html__( 'Rate&hellip;', 'woocommerce' ) . '</option>
				<option value="5">' . esc_html__( 'Perfect', 'woocommerce' ) . '</option>
				<option value="4">' . esc_html__( 'Good', 'woocommerce' ) . '</option>
				<option value="3">' . esc_html__( 'Average', 'woocommerce' ) . '</option>
				<option value="2">' . esc_html__( 'Not that bad', 'woocommerce' ) . '</option>
				<option value="1">' . esc_html__( 'Very poor', 'woocommerce' ) . '</option>
			</select></div>';
		}

		$comment_form['comment_field'] .= '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'Your review', 'woocommerce' ) . '&nbsp;<span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="8" required></textarea></p>';

		$form_args   = apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form );
		$form_layout = yayrev_container()->get( SettingsInterface::class )->get( 'review_form.form_layout', 'inline' );
		?>

		<?php if ( $form_layout === 'inline' ) : ?>
			<div id="review_form_wrapper">
				<?php do_action( 'yayrev_before_review_form' ); ?>
				<div id="review_form">
					<?php comment_form( $form_args ); ?>
				</div>
				<?php do_action( 'yayrev_after_review_form' ); ?>
			</div>
		<?php else : ?>
			<?php echo do_shortcode( '[yayrev_review_form mode="' . esc_attr( $form_layout ) . '" already_reviewed="allow_new_review"]' ); ?>
		<?php endif; ?>

	<?php else : ?>
		<p class="woocommerce-verification-required"><?php esc_html_e( 'Only logged in customers who have purchased this product may leave a review.', 'woocommerce' ); ?></p>
	<?php endif; ?>
</div>
