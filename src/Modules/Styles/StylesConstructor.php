<?php

namespace YayRev\Modules\Styles;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\SingletonTrait;

/**
 * Reward constructor
 *
 * @method static StylesConstructor get_instance()
 */
class StylesConstructor implements ModuleSettingsInterface {

	use SingletonTrait;

	private function __construct() {

		$this->init_hooks();

		ProductPageStyles::get_instance();

	}

	public function init_hooks() {
		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );
	}

	public function add_default_settings( array $settings ): array {
		
		if ( ! isset( $settings['styles'] ) ) {
			$settings['styles']['product_page'] = array(
				'layout' => 'layout_1',
			);
		}
		
		return $settings;
	}
}
