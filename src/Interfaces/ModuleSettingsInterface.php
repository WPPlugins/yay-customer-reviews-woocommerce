<?php

namespace YayRev\Interfaces;

interface ModuleSettingsInterface {

	/**
	 * Add default settings.
	 *
	 * $settings include keys and values.
	 *
	 * Example:
	 * array(
	 *     'key' => '<p>...</p>',
	 * )
	 *
	 * @param array $form_fields The form fields.
	 */
	public function add_default_settings( array $settings ): array;

}
