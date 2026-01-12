<?php

namespace YayRev\License;

defined( 'ABSPATH' ) || exit;

class CorePlugin {

	public static function get( $name ) {
		$data = array(
			'path'        => YAYREV_PLUGIN_DIR,
			'url'         => YAYREV_PLUGIN_URL,
			'basename'    => YAYREV_PLUGIN_BASENAME,
			'version'     => YAYREV_VERSION,
			'slug'        => 'yayrev',
			'link'        => 'https://yaycommerce.com/downloads/yayreviews-advanced-customer-reviews-for-woocommerce/',
			'download_id' => '64111',
		);

		if ( isset( $data[ $name ] ) ) {
			return $data[ $name ];
		}
		return null;
	}
}
