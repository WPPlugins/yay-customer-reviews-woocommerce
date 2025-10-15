<?php

use YayRev\Constants\BaseConstants;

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
		return 'comment' === $screen_id && isset( $_GET['c'] ) && metadata_exists( 'comment', sanitize_text_field( wp_unslash( $_GET['c'] ) ), 'rating' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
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
