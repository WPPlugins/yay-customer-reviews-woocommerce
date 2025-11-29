<li <?php comment_class( 'yayrev-single-review' ); ?> id="li-comment-<?php comment_ID(); ?>">

	<div id="comment-<?php comment_ID(); ?>" class="comment_container yayrev-single-review-container">
		<div class="comment-header yayrev-single-review__header">
			<div class="yayrev-single-review__short-info">
				<div class="yayrev-single-review__short-info-left">
					<div class="comment-author__avatar"><?php \woocommerce_review_display_gravatar( $comment ); ?></div>
					<div class="yayrev-single-review__short-info-left-content">
						<?php
						if ( '0' === $comment->comment_approved ) :
							?>
							<em class="woocommerce-review__awaiting-approval">
							<?php esc_html_e( 'Your review is awaiting approval', 'woocommerce' ); ?>
							</em>
							<?php
						else :
							$verified = wc_review_is_from_verified_owner( $comment->comment_ID );
							?>
							<div class="woocommerce-review__author">
								<strong><?php comment_author(); ?> </strong>
								<?php
								if ( 'yes' === get_option( 'woocommerce_review_rating_verification_label' ) && $verified ) {
									echo yayrev_get_template_html( 'verified-owner-badge.php' );
								}
								?>
							</div>
							<?php  echo ( $comment->comment_parent === '0' ?  yayrev_rating_html( get_comment_meta( $comment->comment_ID, 'rating', true ), 'small' ) : '' ); ?>
						<?php endif; ?>
					</div>
					</div>
				<div class="yayrev-single-review__short-info-right">
					<div class="comment-time">
						<time class="woocommerce-review__published-date" datetime="<?php echo esc_attr( get_comment_date( 'c' ) ); ?>"><?php echo esc_html( get_comment_date( wc_date_format() ) ); ?></time>
					</div>
				</div>
			</div>
			<?php remove_action( 'woocommerce_review_meta', 'woocommerce_review_display_meta', 10 ); ?>
			<?php do_action( 'woocommerce_review_meta', $comment ); ?>
		</div>

		<div class="comment-body yayrev-single-review__body">
			<?php
				do_action( 'woocommerce_review_before_comment_text', $comment );

				/**
				 * The woocommerce_review_comment_text hook
				 *
				 * @hooked woocommerce_review_display_comment_text - 10
				 */
				do_action( 'woocommerce_review_comment_text', $comment );

				do_action( 'woocommerce_review_after_comment_text', $comment );
			?>

		</div>

		<div class="comment-footer yayrev-single-review__footer">
			<div class="review-actions">
				<?php
					edit_comment_link( __( 'Edit', 'woocommerce' ) );
				?>
				<?php
				comment_reply_link(
					array_merge(
						$args,
						array(
							'depth'     => $depth,
							'max_depth' => $args['max_depth'],
							'before'    => '<div class="reply">',
							'after'     => '</div>',
						)
					)
				);
				?>
			</div>
		</div>
	</div>
