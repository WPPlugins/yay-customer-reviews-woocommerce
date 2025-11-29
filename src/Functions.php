<?php

use YayRev\Constants\BaseConstants;
use YayRev\Classes\RatingTypesHelper;

if ( ! function_exists( 'yayrev_get_template_html' ) ) {
	/**
	 * Get template html.
	 *
	 * @param string $template The template name.
	 * @param array|null $args The arguments.
	 * @param string|null $root_path The root path.
	 * @param bool $echo Whether to echo the html.
	 * @return string The html.
	 */
	function yayrev_get_template_html( $template, $args = array(), $root_path = YAYREV_VIEW_PATH, $echo = false ) {

		if ( empty( $args ) ) {
			$args = array();
		}

		if ( is_null( $root_path ) ) {
			$root_path = YAYREV_VIEW_PATH;
		}

		$full_path = $root_path . $template;
		if ( file_exists( $full_path ) ) {
			extract( $args ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			ob_start();
			require $full_path;
			$html = ob_get_clean();
			if ( $echo ) {
				$allowed_svg = array_merge(
					wp_kses_allowed_html( 'post' ),
					array(
						'svg'      => array(
							'class'       => true,
							'aria-hidden' => true,
							'role'        => true,
							'xmlns'       => true,
							'width'       => true,
							'height'      => true,
							'viewbox'     => true, // lowercase only!
							'fill'        => true,
						),
						'path'     => array(
							'fill'            => true,
							'd'               => true,
							'stroke'          => true,
							'stroke-width'    => true,
							'stroke-linecap'  => true,
							'stroke-linejoin' => true,
							'style'           => true,
						),
						'g'        => array(
							'fill'      => true,
							'clip-path' => true,
						),
						'defs'     => array(),
						'clippath' => array(
							'id' => true,
						),
						'rect'     => array(
							'x'      => true,
							'y'      => true,
							'width'  => true,
							'height' => true,
							'fill'   => true,
						),
					)
				);
				echo wp_kses( $html, $allowed_svg );
			} else {
				return $html;
			}
		} else {
			exit( wp_kses_post( $full_path . ' <strong>NOT FOUND</strong>' ) );
		}
	}
}

if ( ! function_exists( 'yayrev_maybe_init_wc_mailer' ) ) {
	/**
	 * Initialize WooCommerce mailer if not initialized.
	 *
	 * @return void
	 */
	function yayrev_maybe_init_wc_mailer() {
		if ( ! class_exists( 'WC_Email' ) ) {
			\WC()->mailer();
		}
	}
}

if ( ! function_exists( 'yayrev_is_wc_review' ) ) {
	/**
	 * Check if the comment is a WooCommerce review.
	 *
	 * @param WP_Comment|int|string $comment The comment object.
	 * @return bool True if the comment is a WooCommerce review, false otherwise.
	 */
	function yayrev_is_wc_review( $comment ) {

		if ( ! is_string( $comment ) && ! is_int( $comment ) && ! ( $comment instanceof \WP_Comment ) ) {
			return false;
		}

		$comment = get_comment( $comment );

		if ( ! ( $comment instanceof \WP_Comment ) ) {
			return false;
		}

		return BaseConstants::REVIEW_COMMENT_TYPE === $comment->comment_type;
	}
}

if ( ! function_exists( 'yayrev_is_single_review_page' ) ) {
	/**
	 * Check if the current page is a single review page
	 *
	 * @return bool True if the current page is a single review page, false otherwise
	 */
	function yayrev_is_single_review_page() {
		$screen    = \get_current_screen();
		$screen_id = $screen ? $screen->id : '';

		if ( 'comment' !== $screen_id || ! isset( $_GET['c'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		$comment_id = absint( wp_unslash( $_GET['c'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $comment_id > 0 && metadata_exists( 'comment', $comment_id, 'rating' );
	}
}


if ( ! function_exists( 'yayrev_is_review_reply' ) ) {
	/**
	 * Check if the comment is a review reply.
	 *
	 * @param WP_Comment|int $comment The comment object.
	 * @return bool True if the comment is a review reply, false otherwise.
	 *
	 * @since 1.0.2
	 */
	function yayrev_is_review_reply( $comment ) {

		if ( ! yayrev_is_wc_review( $comment ) ) {
			return false;
		}

		$comment = get_comment( $comment );

		return ! empty( $comment->comment_parent );
	}
}


if ( ! function_exists( 'yayrev_is_brandy_installed' ) ) {
	/**
	 * Check if Brandy is installed.
	 *
	 * @return bool True if Brandy is installed, false otherwise.
	 *
	 * @since 1.0.3
	 */
	function yayrev_is_brandy_installed() {
		return defined( 'BRANDY_VERSION' );
	}
}

if ( ! function_exists( 'yayrev_map_rating_to_visible_level' ) ) {
	/**
	 * Map a rating value to the closest visible level in a rating type.
	 *
	 * @param float $rating The rating value (1-5).
	 * @param array $visible_ratings Array of visible rating items from rating type.
	 * @return int The mapped visible level value.
	 * 
	 * @since 1.0.3
	 */
	function yayrev_map_rating_to_visible_level( $rating, $visible_ratings ) {
		if ( empty( $visible_ratings ) || ! is_array( $visible_ratings ) ) {
			return (int) round( $rating );
		}

		// Extract visible level values and sort them
		$visible_values = array_map( function( $item ) { 
			return (int) $item['value']; 
		}, $visible_ratings );
		sort( $visible_values );

		// Map rating to visible level using ranges
		$rating_float = (float) $rating;
		$rating_float = max( 1, min( 5, $rating_float ) ); // Clamp to 1-5

		$mapped_value = $visible_values[0]; // Default to lowest

		if ( count( $visible_values ) > 1 ) {
			$range_size = 4.0 / ( count( $visible_values ) - 1 ); // 5-1 = 4
			$index = (int) floor( ( $rating_float - 1.0 ) / $range_size );
			$index = max( 0, min( count( $visible_values ) - 1, $index ) );
			$mapped_value = $visible_values[ $index ];
		}

		return $mapped_value;
	}
}

if ( ! function_exists( 'yayrev_rating_html' ) ) {
	/**
	 * Get the rating html.
	 *
	 * @param int $rating The rating.
	 * @param string $size The size label: small|medium|large.
	 * @param int|null $product_id Optional product id for resolving custom rating type.
	 * @return string The rating html.
	 *
	 * @since 1.0.3
	 */
	function yayrev_rating_html( $rating, $size = 'medium', $product_id = null ) {
		if ( is_null( $product_id ) ) {
			$product_id = function_exists( 'get_the_ID' ) ? get_the_ID() : null;
		}

		// Build tooltip text - only for custom rating types
		$tooltip_text = '';
		if ( $product_id ) {
			$rating_type = RatingTypesHelper::get_rating_type_for_product( $product_id );
			if ( ! empty( $rating_type ) && isset( $rating_type['id'] ) && BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
				$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );
				if ( ! empty( $visible_ratings ) && is_array( $visible_ratings ) ) {
					$mapped_value = yayrev_map_rating_to_visible_level( $rating, $visible_ratings );
					foreach ( $visible_ratings as $item ) {
						if ( isset( $item['value'] ) && (int) $item['value'] === $mapped_value ) {
							$tooltip_text = esc_attr( $item['name'] ?? '' );
							break;
						}
					}
				}
			}
		}

		$title_attr = ! empty( $tooltip_text ) ? ' title="' . $tooltip_text . '"' : '';
		$rating_html = '<div class="yayrev-rating-html ' . esc_attr( $size ) . '"' . $title_attr . '>';

		$size_px = 20;
		$rendered_custom_icon = false;

		if ( $product_id ) {
			$rating_type = RatingTypesHelper::get_rating_type_for_product( $product_id );
			if ( ! empty( $rating_type ) && isset( $rating_type['id'] ) && BaseConstants::BASIC_5_STAR !== $rating_type['id'] ) {
				$visible_ratings = RatingTypesHelper::get_visible_ratings( $rating_type );
				if ( ! empty( $visible_ratings ) && is_array( $visible_ratings ) ) {
					$mapped_value = yayrev_map_rating_to_visible_level( $rating, $visible_ratings );
					$selected = null;
					foreach ( $visible_ratings as $item ) {
						if ( isset( $item['value'] ) && (int) $item['value'] === $mapped_value ) {
							$selected = $item;
							break;
						}
					}
					if ( $selected && ! empty( $selected['iconSrc'] ) ) {
						$rating_html .= '<img src="' . esc_url( $selected['iconSrc'] ) . '" alt="' . esc_attr( $selected['name'] ?? '' ) . '" width="' . esc_attr( $size_px ) . '" height="' . esc_attr( $size_px ) . '" class="yayrev-rating-icon" />';
						$rendered_custom_icon = true;
					}
				}
			}
		}

		if ( ! $rendered_custom_icon ) {
			ob_start();
			for ( $i = 1; $i <= 5; $i++ ) :
				if ( floatval( $rating ) < $i ) :
					?>
					<svg xmlns="http://www.w3.org/2000/svg" width="<?php echo esc_attr( $size_px ); ?>" height="<?php echo esc_attr( $size_px ); ?>" fill="none" viewBox="0 0 20 18" class="yayrev-rating-star"><path fill="#D5DDE7" d="M8.536.734c.323-.979 1.73-.979 2.053 0l1.517 4.595c.145.437.56.733 1.027.733h4.91c1.046 0 1.48 1.317.635 1.921l-3.973 2.84c-.378.27-.537.75-.392 1.187l1.518 4.595c.323.979-.815 1.792-1.661 1.187l-3.973-2.84c-.378-.27-.89-.27-1.269 0l-3.973 2.84c-.846.605-1.984-.208-1.66-1.187l1.517-4.595a1.052 1.052 0 00-.392-1.187L.447 7.983c-.846-.604-.411-1.92.634-1.92h4.911c.468 0 .882-.297 1.027-.734L8.536.734z"></path></svg>
					<?php
				elseif ( $rating > $i && $rating < $i + 1 ) :
					?>
					<svg class="yayrev-rating-star yayrev-rating-star--half" width="<?php echo esc_attr( $size_px ); ?>" height="<?php echo esc_attr( $size_px ); ?>" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 18" style="enable-background:new 0 0 20 18" xml:space="preserve"><g><path class="st0" d="M8.2,1.2c0.4-1.3,2.4-1.3,2.8,0l1.2,3.7c0.2,0.6,0.8,1,1.4,1h4c1.4,0,2,1.8,0.9,2.6l-3.3,2.3 c-0.5,0.4-0.7,1-0.5,1.6L16,16c0.4,1.3-1.1,2.4-2.3,1.6l-3.3-2.3c-0.5-0.4-1.2-0.4-1.7,0l-3.3,2.3c-1.2,0.8-2.7-0.3-2.3-1.6 l1.2-3.7c0.2-0.6,0-1.2-0.5-1.6L0.6,8.4c-1.2-0.8-0.6-2.6,0.9-2.6h4c0.6,0,1.2-0.4,1.4-1L8.2,1.2z"/><defs><filter id="Adobe_OpacityMaskFilter" filterUnits="userSpaceOnUse" x="-1.8" y="-1.6" width="12.4" height="21.2"><feColorMatrix type="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 1 0"/></filter></defs><mask maskUnits="userSpaceOnUse" x="-1.8" y="-1.6" width="12.4" height="21.2" id="mask0_126_1216_00000016763313929093347650000009477849712184371857_"><path class="st1" d="M8.2,1.2c0.4-1.3,2.4-1.3,2.8,0l1.2,3.7c0.2,0.6,0.8,1,1.4,1h4c1.4,0,2,1.8,0.9,2.6l-3.3,2.3 c-0.5,0.4-0.7,1-0.5,1.6L16,16c0.4,1.3-1.1,2.4-2.3,1.6l-3.3-2.3c-0.5-0.4-1.2-0.4-1.7,0l-3.3,2.3c-1.2,0.8-2.7-0.3-2.3-1.6 l1.2-3.7c0.2-0.6,0-1.2-0.5-1.6L0.6,8.4c-1.2-0.8-0.6-2.6,0.9-2.6h4c0.6,0,1.2-0.4,1.4-1L8.2,1.2z"/></mask><g class="st2"><rect x="-1.8" y="-1.6" class="st3" width="12.4" height="21.2"/></g></g></svg>
					<?php
				else :
					?>
					<svg xmlns="http://www.w3.org/2000/svg" width="<?php echo esc_attr( $size_px ); ?>" height="<?php echo esc_attr( $size_px ); ?>" fill="none" viewBox="0 0 20 18" class="yayrev-rating-star yayrev-rating-star--active"><path fill="#FFAC70" d="M8.536.734c.323-.979 1.73-.979 2.053 0l1.517 4.595c.145.437.56.733 1.027.733h4.91c1.046 0 1.48 1.317.635 1.921l-3.973 2.84c-.378.27-.537.75-.392 1.187l1.518 4.595c.323.979-.815 1.792-1.661 1.187l-3.973-2.84c-.378-.27-.89-.27-1.269 0l-3.973 2.84c-.846.605-1.984-.208-1.66-1.187l1.517-4.595a1.052 1.052 0 00-.392-1.187L.447 7.983c-.846-.604-.411-1.92.634-1.92h4.911c.468 0 .882-.297 1.027-.734L8.536.734z"></path></svg>
					<?php
				endif;
			endfor;
			$rating_html .= ob_get_clean();
		}

		$rating_html .= '</div>';
		return $rating_html;
	}
}
