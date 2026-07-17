<?php
/**
 * Review Comments Template
 *
 * Closing li is left out on purpose!.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/single-product/review.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woo.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 2.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<li <?php comment_class(); ?> id="li-comment-<?php comment_ID(); ?>">

	<div id="comment-<?php comment_ID(); ?>" class="comment_container">
		<div class="comment-header">
			<div class="comment-header__start"><?php
				/**
				 * The woocommerce_review_before hook
				 *
				 * @hooked woocommerce_review_display_gravatar - 10
				 */
				do_action( 'woocommerce_review_before', $comment );
				?></div>
			<div class="comment-header__end">
				<?php
				remove_action( 'woocommerce_review_before_comment_meta', 'woocommerce_review_display_rating', 10 );
				/**
				 * The woocommerce_review_before_comment_meta hook.
				 *
				 * @hooked woocommerce_review_display_rating - 10
				 */
				do_action( 'woocommerce_review_before_comment_meta', $comment );

				/**
				 * The woocommerce_review_meta hook.
				 * inject the copy button inside the <p class="meta"> block.
				 *
				 * @hooked woocommerce_review_display_meta - 10
				 */
				$_copy_button = '';
				if ( '1' === $comment->comment_approved ) {
					$_copy_button = '<button'
						. ' class="yayrev-copy-link"'
						. ' data-review-url="' . esc_attr( \YayRev\Hooks\SingleReviewHooks::get_review_url( (int) $comment->comment_ID ) ) . '"'
						. ' data-tooltip="' . esc_attr__( 'Copy link', 'yay-customer-reviews-woocommerce' ) . '"'
						. ' data-copied-label="' . esc_attr__( 'Copied!', 'yay-customer-reviews-woocommerce' ) . '"'
						. ' aria-label="' . esc_attr__( 'Copy review link', 'yay-customer-reviews-woocommerce' ) . '"'
						. ' type="button">'
						. '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
						. '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>'
						. '<path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'
						. '</svg></button>';
				}

				ob_start();
				do_action( 'woocommerce_review_meta', $comment );
				echo str_replace( '</p>', $_copy_button . '</p>', ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
				<div class="yayrev-rating-row">
					<?php do_action( 'yayrev_review_rating_row', $comment ); ?>
				</div>
				<?php do_action( 'yayrev_review_after_rating_row', $comment ); ?>
			</div>
		</div>

		<div class="comment-body">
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
	</div>
