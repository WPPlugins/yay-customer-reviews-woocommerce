<?php
namespace YayRev\Classes;

class View {
	public static function load( $file, $data = array(), $echo = true ) {
		$file = implode( '/', explode( '.', $file ) );

		$full_path = YAYREV_VIEW_PATH . $file . '.php';
		if ( file_exists( $full_path ) ) {
			extract( $data ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			ob_start();
			require $full_path;
			$html = ob_get_clean();
			if ( $echo ) {
				echo wp_kses_post( $html );
			} else {
				return $html;
			}
		} else {
			exit( wp_kses_post( $full_path . ' <strong>NOT FOUND</strong>' ) );
		}
	}
}
