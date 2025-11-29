<?php
defined( 'ABSPATH' ) || exit;
use YayRev\Models\SettingsModel;

global $product, $wp_query;

if ( ! comments_open() ) {
	return;
}

$layout = SettingsModel::get_settings( 'styles.product_page.layout' );
?>
<div id="reviews" class="woocommerce-Reviews yayrev-reviews" data-layout="<?php echo esc_attr( $layout ); ?>">
	<div class="yayrev-reviews__reviews-section">
		<?php do_action( 'yayrev_before_reviews' ); ?>
		<div id="comments">
			<h3 class="woocommerce-Reviews-title"><?php esc_html_e( 'Customer reviews', 'woocommerce' ); ?></h3>
			<?php do_action( 'yayrev_before_reviews_list' ); ?>
			<?php if ( have_comments() ) : ?>
				<ol class="commentlist">
					<?php wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', array( 'callback' => 'woocommerce_comments' ) ) ); ?>
				</ol>
				<?php
				if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) :
					echo '<nav class="woocommerce-pagination">';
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
			<?php else : ?>
				<p class="woocommerce-noreviews"><?php esc_html_e( 'There is no review yet.', 'woocommerce' ); ?></p>
			<?php endif; ?>
			<?php do_action( 'yayrev_after_reviews_list' ); ?>
		</div>
		<?php do_action( 'yayrev_after_reviews' ); ?>
	</div>

	<?php
		ob_start();
	?>
			<div class="yayrev-reviews__form-section">
				<?php do_action( 'yayrev_before_review_form' ); ?>
				<?php if ( get_option( 'woocommerce_review_rating_verification_required' ) === 'no' || wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) : ?>
					<div class="yayrev-reviews__form" id="review_form_wrapper">
						<?php
						$rating_count = $product->get_rating_count();
						if ( ! empty( $rating_count ) ) :
							?>
						<h3 class="yayrev-reviews__form-title"><?php esc_html_e( 'Add your review', 'woocommerce' ); ?></h3>
						<?php endif; ?>
						<div id="review_form">
							<?php
							$commenter    = wp_get_current_commenter();
							$comment_form = array(
								/* translators: %s is product title */
								'title_reply'         => have_comments() ? '' : sprintf( esc_html__( '%1$sBe the first to review &ldquo;%2$s&rdquo;%3$s', 'woocommerce' ), '<strong>', get_the_title(), '</strong>' ),
								/* translators: %s is product title */
								'title_reply_to'      => esc_html__( 'Leave a Reply to %s', 'woocommerce' ),
								'title_reply_before'  => '<span id="reply-title" class="comment-reply-title">',
								'title_reply_after'   => '</span>',
								'comment_notes_after' => '',
								'logged_in_as'        => '',
								'comment_field'       => '',
								'submit_button' => '
								<div class="yayrev-form-buttons">
									<button name="%1$s" type="submit" id="%2$s" class="wp-element-button %3$s" value="%4$s" title="Submit review">' . __( 'Submit review', 'woocommerce' ) . '</button>' .
									( 'layout_2' === $layout ? '<button type="button" class="wp-element-button yayrev-cancel-button" title="cancel review">' . __( 'Cancel', 'woocommerce' ) . '</button>' : '' ) .
								'</div>',
								'cancel_reply_link'    => '<button type="button" class="wp-element-button yayrev-cancel-reply-button" title="cancel reply">' . __( 'Cancel', 'woocommerce' ) . '</button>',
							);

							$name_email_required = (bool) get_option( 'require_name_email', 1 );
							$comment_form['fields'] = array(
								'author' => '<p class="comment-form-author"><label for="author">' . __( 'Name', 'woocommerce' ) . ( $name_email_required ? ' <span class="required">*</span>' : '' ) . '</label> ' .
								'<input id="author" name="author" type="text" value="' . esc_attr( $commenter['comment_author'] ) . '" size="30"' . ( $name_email_required ? ' required' : '' ) . ' placeholder="' . __( 'Enter your name', 'woocommerce' ) . '" /></p>',
								'email'  => '<p class="comment-form-email"><label for="email">' . __( 'Email', 'woocommerce' ) . ( $name_email_required ? ' <span class="required">*</span>' : '' ) . '</label> ' .
								'<input id="email" name="email" type="email" value="' . esc_attr( $commenter['comment_author_email'] ) . '" size="30"' . ( $name_email_required ? ' required' : '' ) . ' placeholder="' . __( 'Enter your email', 'woocommerce' ) . '" /></p>',
							);

							$account_page_url = wc_get_page_permalink( 'myaccount' );
							if ( $account_page_url ) {
								/* translators: %s opening and closing link tags respectively */
								$comment_form['must_log_in'] = '<p class="must-log-in">' . sprintf( esc_html__( 'You must be %1$slogged in%2$s to post a review.', 'woocommerce' ), '<a href="' . esc_url( $account_page_url ) . '">', '</a>' ) . '</p>';
							}

							comment_form( apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form ) );
							?>
						</div>
					</div>
				<?php else : ?>
					<p class="woocommerce-verification-required"><?php esc_html_e( 'Only logged in customers who have purchased this product may leave a review.', 'woocommerce' ); ?></p>
				<?php endif; ?>
				<?php do_action( 'yayrev_after_review_form' ); ?>
			</div>
		<?php
		$review_form = ob_get_clean();
		?>
	<?php
	if ( 'layout_2' === $layout ) {
		?>
		<div class="yayrev-portal yayrev-review-form-portal">
			<div class="yayrev-modal">
				<div class="yayrev-modal-header">
					<h1><?php echo esc_html__( 'Review Form', 'yay-customer-reviews-woocommerce' ); ?></h1>
				</div>
				<div class="yayrev-modal-content">
					<?php echo $review_form; ?>
				</div>
			</div>
			<div class="yayrev-modal-backdrop"></div>
		</div>
		<?php
	} else {
		echo $review_form;
	}
	?>
</div>
