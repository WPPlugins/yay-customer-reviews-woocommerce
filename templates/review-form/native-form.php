<?php
/**
 * Native review form - the WooCommerce comment_form() with the plugin's field
 * set, plus the verified-buyer gate in front of it.
 *
 * Single source of the form markup for both the product page
 * (templates/reviews-section.php) and /reviews/new
 * (NewReviewPageHooks::render_review_form_html()), so ReviewFormHooks /
 * MediaUploadHooks / RatingDisplayHooks decorate exactly the same form
 * everywhere. Rendered through yayrev_get_template(), so a theme can override
 * it at yourtheme/yay-customer-reviews-woocommerce/review-form/native-form.php.
 *
 * Expects (via yayrev_get_template() $args):
 *   WC_Product $product      Required.
 *   string     $title_reply  Optional; defaults to WooCommerce's "Add a review" /
 *                            "Be the first to review" wording.
 *   string     $title_tag    Optional heading tag for the title, default 'h3'.
 *   bool       $force_inline Optional; ignore the review_form.form_layout setting
 *                            and always render inline (the /reviews/new page has
 *                            nothing else to attach a popup/sidebar trigger to).
 *
 * @package YayReviews\Templates
 */

use YayRev\Contracts\SettingsInterface;
use YayRev\Hooks\NewReviewPageHooks;
use YayRev\Services\ReviewAccessService;

defined( 'ABSPATH' ) || exit;

if ( empty( $product ) || ! $product instanceof WC_Product ) {
	return;
}

$already_reviewed = yayrev_container()->get( \YayRev\Hooks\ReviewFormHooks::class )->get_already_reviewed_panel( $product );
if ( $already_reviewed !== '' ) {
	echo $already_reviewed; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template
	return;
}

$title_tag = isset( $title_tag ) ? $title_tag : 'h3';
// A signed email rating link already proves the purchase and carries the customer's name and email.
$has_rating_link = yayrev_container()->get( NewReviewPageHooks::class )->get_rating_link_context( $product->get_id() ) !== null;
?>
	<?php if ( $has_rating_link || get_option( 'woocommerce_review_rating_verification_required' ) === 'no' || wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) : ?>
		<?php
		$commenter    = wp_get_current_commenter();
		$comment_form = array(
			/* translators: %s is product title */
			'title_reply'         => isset( $title_reply ) ? $title_reply : ( have_comments() ? esc_html__( 'Add a review', 'woocommerce' ) : sprintf( esc_html__( 'Be the first to review &ldquo;%s&rdquo;', 'woocommerce' ), get_the_title() ) ),
			/* translators: %s is product title */
			'title_reply_to'      => esc_html__( 'Leave a Reply to %s', 'woocommerce' ),
			'title_reply_before'  => '<' . $title_tag . ' id="reply-title" class="comment-reply-title" role="heading" aria-level="3" style="margin-bottom: 1rem;">',
			'title_reply_after'   => '</' . $title_tag . '>',
			'comment_notes_before' => '<p class="comment-notes yayrev-form-subtitle">' . esc_html__( 'Share your experience with this product.', 'yay-customer-reviews-woocommerce' ) . '</p>',
			'comment_notes_after'  => '<p class="yayrev-form-footnote">' . esc_html__( 'Your email address will not be published.', 'yay-customer-reviews-woocommerce' ) . '</p>',
			'label_submit'        => esc_html__( 'Submit review', 'yay-customer-reviews-woocommerce' ),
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
			$field_html  = '<p class="comment-form-' . esc_attr( $key ) . '" data-yayrev-step="about">';
			$field_html .= '<label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] );

			if ( $field['required'] ) {
				$field_html .= '&nbsp;<span class="required">*</span>';
			}

			$field_html .= '</label><input id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $field['type'] ) . '" autocomplete="' . esc_attr( $field['autocomplete'] ) . '" value="' . esc_attr( $field['value'] ) . '" size="30" ' . ( $field['required'] ? 'required' : '' ) . ' /></p>';

			$comment_form['fields'][ $key ] = $field_html;
		}

		if ( $has_rating_link ) {
			$comment_form['fields'] = array();
		}

		// #reviews reopens the product's reviews tab after login; /reviews/new has no tab
		$login_url = yayrev_container()->get( ReviewAccessService::class )->get_login_url( is_product() ? '#reviews' : '' );
		/* translators: %s opening and closing link tags respectively */
		$comment_form['must_log_in'] = '<p class="must-log-in">' . sprintf( esc_html__( 'You must be %1$slogged in%2$s to post a review.', 'woocommerce' ), '<a href="' . esc_url( $login_url ) . '">', '</a>' ) . '</p>';

		if ( wc_review_ratings_enabled() ) {
			$comment_form['comment_field'] = '<div class="comment-form-rating" data-yayrev-step="rating"><label for="rating" id="comment-form-rating-label">' . esc_html__( 'Your rating', 'woocommerce' ) . ( wc_review_ratings_required() ? '&nbsp;<span class="required">*</span>' : '' ) . '</label><select name="rating" id="rating" required>
				<option value="">' . esc_html__( 'Rate&hellip;', 'woocommerce' ) . '</option>
				<option value="5">' . esc_html__( 'Perfect', 'woocommerce' ) . '</option>
				<option value="4">' . esc_html__( 'Good', 'woocommerce' ) . '</option>
				<option value="3">' . esc_html__( 'Average', 'woocommerce' ) . '</option>
				<option value="2">' . esc_html__( 'Not that bad', 'woocommerce' ) . '</option>
				<option value="1">' . esc_html__( 'Very poor', 'woocommerce' ) . '</option>
			</select></div>';
		}

		$comment_form['comment_field'] .= '<p class="comment-form-comment" data-yayrev-step="write"><label for="comment">' . esc_html__( 'Your review', 'woocommerce' ) . '&nbsp;<span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="8" required></textarea></p>';

		$form_args   = apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form );
		$form_layout = ! empty( $force_inline ) ? 'inline' : yayrev_container()->get( SettingsInterface::class )->get( 'review_form.form_layout', 'inline' );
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
