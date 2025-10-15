<?php

namespace YayRev\Interfaces;

interface ReviewExtraFieldInterface {

	/**
	 * Register field.
	 *
	 * $form_fields include keys and html content.
	 *
	 * Example:
	 * array(
	 *     'key' => '<p>...</p>',
	 * )
	 *
	 * @param array $form_fields The form fields.
	 */
	public function register_field( $form_fields );

	/**
	 * Save field data to the comment meta.
	 *
	 * @param int $comment_id The comment ID.
	 */
	public function save_field_data( $comment_id );

}
