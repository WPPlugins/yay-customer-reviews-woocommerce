<?php

namespace YayRev\Modules\ReviewForm;

use YayRev\SingletonTrait;
use YayRev\Classes\RatingTypesHelper;
use YayRev\Constants\BaseConstants;

/**
 * Review form constructor
 *
 * @method static ReviewFormConstructor get_instance()
 * @since 1.0.2
 */
class ReviewFormConstructor {

	use SingletonTrait;

	/**
	 * Constructor
	 */
	protected function __construct() {

		add_filter( 'woocommerce_product_review_comment_form_args', array( $this, 'add_fields_to_current_form' ), 100 );
		add_filter( 'comment_form_field_comment', array( $this, 'render_fields' ), 100 );

		ReviewContent::get_instance();
		ReviewTitle::get_instance();
		ReviewMedia::get_instance();
		ReviewGDPR::get_instance();
		ReviewOrder::get_instance();
	}

	public function get_fields() {

		$default_fields = array(
			'nonce_field' => array(
				'html' => wp_nonce_field( 'yayrev-nonce', 'yayrev_nonce' ),
			),
		);

		$default_fields['rating_field'] = array(
			'html'     => $this->get_rating_field(),
			'priority' => 10,
		);

		$all_fields = apply_filters(
			'yayrev_review_form_fields',
			$default_fields
		);

		usort(
			$all_fields,
			function( $a, $b ) {
				return ( $a['priority'] ?? 10 ) - ( $b['priority'] ?? 10 );
			}
		);

		return $all_fields;
	}

	/**
	 * Add fields to the current form
	 * This is used in the case of non-logged in users
	 *
	 * @param array $comment_form The comment form arguments.
	 * @return array The comment form arguments.
	 */
	public function add_fields_to_current_form( $form_fields ) {

		if ( is_user_logged_in() ) {
			return $form_fields;
		}

		if ( ! \is_product() ) {
			return $form_fields;
		}

		$fields = $this->get_fields();

		foreach ( $fields as $field_key => $field_data ) {
			$form_fields['fields'][ $field_key ] = $field_data['html'];
		}

		return $form_fields;
	}

	public function render_fields( $comment_html ) {

		if ( ! \is_product() ) {
			return $comment_html;
		}

		$fields = $this->get_fields();

		$result = '';
		if ( is_user_logged_in() ) {
			foreach ( $fields as $field_data ) {
				$result .= $field_data['html'];
			}
		} else {
			$result = $comment_html;
		}

		return $result;
	}

	/**
	 * Verify the nonce
	 *
	 * @return bool True if the nonce is valid, false otherwise.
	 */
	public static function verify_nonce() {
		if ( ! isset( $_POST['yayrev_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yayrev_nonce'] ) ), 'yayrev-nonce' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Get the rating field HTML for the review form
	 *
	 * @return string The rating field HTML or empty string if not applicable
	 */
	public function get_rating_field() {
		$replyto = isset( $_GET['replytocom'] ) ? absint( $_GET['replytocom'] ) : false;

		// Early return if ratings are disabled or this is a reply
		if ( ! \wc_review_ratings_enabled() || $replyto ) {
			return '';
		}

		$product_id = get_the_ID();
		$rating_type = RatingTypesHelper::get_rating_type_for_product( $product_id );

		// Early return if no rating type is configured
		if ( empty( $rating_type ) ) {
			return '';
		}

		$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );

		// Early return if no visible ratings
		if ( empty( $visible_ratings ) ) {
			return '';
		}

		// Prepare rating data
		$icon_size = $rating_type['iconSize'] ?? 'medium';
		$size_map = array(
			'small'  => 26,
			'medium' => 42,
			'large'  => 60,
		);
		$size_px = $size_map[ $icon_size ] ?? 42;
		$is_basic_5_star = $rating_type['id'] === BaseConstants::BASIC_5_STAR;
		$is_required = \wc_review_ratings_required();

		// Get label text
		$has_custom_name = ! empty( $rating_type['name'] ) && 
						   isset( $rating_type['id'] ) && 
						   $rating_type['id'] !== BaseConstants::BASIC_5_STAR;
		$label_text = $has_custom_name ? $rating_type['name'] : __( 'Your rating', 'woocommerce' );

		ob_start();
		?>
		<div class="comment-form-rating yayrev-review-rating">
			<label for="rating" id="comment-form-rating-label">
				<?php echo esc_html( $label_text ); ?>
				<?php if ( $is_required ) : ?>
					&nbsp;<span class="required">*</span>
				<?php endif; ?>
			</label>
			<input name="rating" type="hidden" value="" <?php echo $is_required ? 'required' : ''; ?>>
			<div class="yayrev-review-rating__stars" data-rating-type="<?php echo esc_attr( $rating_type['id'] ); ?>">
				<?php if ( $is_basic_5_star ) : ?>
					<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
						<span class="yayrev-review-rating__star-item"   data-rating-value="<?php echo esc_attr( $i ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="<?php echo esc_attr( $size_px ); ?>" height="<?php echo esc_attr( $size_px ); ?>" fill="none" viewBox="0 0 20 18" class="mr-1">
								<path fill="#D5DDE7" d="M8.536.734c.323-.979 1.73-.979 2.053 0l1.517 4.595c.145.437.56.733 1.027.733h4.91c1.046 0 1.48 1.317.635 1.921l-3.973 2.84c-.378.27-.537.75-.392 1.187l1.518 4.595c.323.979-.815 1.792-1.661 1.187l-3.973-2.84c-.378-.27-.89-.27-1.269 0l-3.973 2.84c-.846.605-1.984-.208-1.66-1.187l1.517-4.595a1.052 1.052 0 00-.392-1.187L.447 7.983c-.846-.604-.411-1.92.634-1.92h4.911c.468 0 .882-.297 1.027-.734L8.536.734z"/>
							</svg>
						</span>
					<?php endfor; ?>
				<?php else : ?>
					<?php foreach ( $visible_ratings as $rating ) : 
						$is_custom = ! empty( $rating['iconSrc'] );
						$css_class = $is_custom ? 'yayrev-review-rating__star-item--custom' : '';
						?>
						<span class="yayrev-review-rating__star-item <?php echo esc_attr( $css_class ); ?>"
							  data-rating-value="<?php echo esc_attr( $rating['value'] ); ?>"
							  data-is-rating-custom="<?php echo $is_custom ? '1' : '0'; ?>">
							<?php if ( $is_custom ) : ?>
								<img src="<?php echo esc_url( $rating['iconSrc'] ); ?>"
									 alt="<?php echo esc_attr( $rating['name'] ); ?>"
									 width="<?php echo esc_attr( $size_px ); ?>"
									 height="<?php echo esc_attr( $size_px ); ?>"
									 class="yayrev-rating-icon" />
								<span class="yayrev-rating-label"><?php echo esc_html( $rating['name'] ); ?></span>
							<?php endif; ?>
						</span>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

}
