<?php

namespace YayRev\Models;

use YayRev\Queue\EmailQueueMetaSchema;

class QueueMetaModel {

	/**
	 * Update email queue meta
	 *
	 * @param int $email_id The email id.
	 * @param string $meta_key The meta key.
	 * @param string $meta_value The meta value.
	 * @param int $meta_id Optional meta ID to update specific entry.
	 *
	 * @return int|false Meta ID on success, false on failure.
	 *
	 * @return int|false Meta ID on success, false on failure.
	 */
	public static function update_meta( $email_id, $meta_key, $meta_value, $meta_id = 0 ) {
		$result = EmailQueueMetaSchema::update_email_queue_meta_data( $email_id, $meta_key, $meta_value, $meta_id );

		return $result;
	}
}
