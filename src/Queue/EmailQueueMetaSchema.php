<?php

namespace YayRev\Queue;

/**
 * Email queue meta schema for tracking customer email interactions
 *
 * @method static EmailQueueMetaSchema get_instance()
 */
class EmailQueueMetaSchema {

	/**
	 * Table name
	 *
	 * @var string
	 */
	public const TABLE_NAME = 'yayrev_email_queue_meta';

	/**
	 * Create email queue meta table
	 *
	 * @return void
	 */
	public static function create_table() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return;
		}

		/* @codingStandardsIgnoreStart */
		$wpdb->query(
			$wpdb->prepare(
				'CREATE TABLE %i (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email_id bigint(20) NOT NULL,
				meta_key varchar(255) NOT NULL,
				meta_value longtext,
				PRIMARY KEY (id),
				KEY email_id (email_id),
				KEY meta_key (meta_key)
				)
				ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
				',
				$table_name
			)
		);
		/* @codingStandardsIgnoreEnd */
	}

	/**
	 * Update email queue meta data
	 *
	 * @param int $email_id The email id.
	 * @param string $meta_key The meta key.
	 * @param string $meta_value The meta value.
	 * @param int   $meta_id Optional meta ID to update specific entry.
	 * @return int|false Meta ID on success, false on failure.
	 */
	public static function update_email_queue_meta_data( $email_id, $meta_key, $meta_value, $meta_id = 0 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if ( $meta_id > 0 ) {
			$result = $wpdb->update(
				$table_name,
				array( 'meta_value' => $meta_value ),
				array( 'id' => $meta_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			return $result !== false ? $meta_id : false;
		}

		$existing = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email_id = %d AND meta_key = %s',
				$table_name,
				$email_id,
				$meta_key
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $existing ) {
			$result = $wpdb->update(
				$table_name,
				array( 'meta_value' => $meta_value ),
				array(
					'email_id' => $email_id,
					'meta_key' => $meta_key,
				),
				array( '%s' ),
				array( '%d', '%s' )
			);
			return $result !== false ? $existing->id : false;
		} else {
			$result = $wpdb->insert(
				$table_name,
				array(
					'email_id'   => $email_id,
					'meta_key'   => $meta_key,
					'meta_value' => $meta_value,
				)
			);
			return $result ? $wpdb->insert_id : false;
		}
	}

	/**
	 * Count the number of emails opened within a specific time period
	 *
	 * @param string $time_period The time period to filter by ('week', 'month', 'year').
	 * @return int|string|null The count of opened emails or null on failure.
	 */
	public static function count_email_opened( $time_period ) {
		global $wpdb;

		$table_name = $wpdb->prefix . self::TABLE_NAME;

		$base_query = "
			SELECT COUNT(DISTINCT email_open.email_id) AS total_opened
			FROM {$table_name} AS email_open
			INNER JOIN {$table_name} AS email_opened_at 
				ON email_open.email_id = email_opened_at.email_id
			WHERE 
				email_open.meta_key = %s
				AND email_open.meta_value = %s
				AND email_opened_at.meta_key = %s
		";

		$prepared_query = $wpdb->prepare(
			$base_query,
			'email_open',
			'yes',
			'email_opened_at'
		);

		$time_filter = '';
		switch ( $time_period ) {
			case 'week':
				$time_filter = ' AND YEARWEEK(email_opened_at.meta_value, 1) = YEARWEEK(CURDATE(), 1)';
				break;
			case 'month':
				$time_filter = ' AND YEAR(email_opened_at.meta_value) = YEAR(CURDATE()) AND MONTH(email_opened_at.meta_value) = MONTH(CURDATE())';
				break;
			case 'year':
				$time_filter = ' AND YEAR(email_opened_at.meta_value) = YEAR(CURDATE())';
				break;
		}

		$final_query = $prepared_query . $time_filter;

		$result = $wpdb->get_var( $final_query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		
		return $result;
	}

	/**
	 * Count the number of emails opened within a specific time period
	 *
	 * @param string $time_period The time period to filter by ('week', 'month', 'year').
	 * @return int|string|null The count of opened emails or null on failure.
	 */
	public static function count_email_clicked_link( $time_period ) {
		global $wpdb;

		$table_name = $wpdb->prefix . self::TABLE_NAME;

		$base_query = "
			SELECT COUNT(DISTINCT email_clicked_link.email_id) AS total_clicked_link
			FROM {$table_name} AS email_clicked_link
			INNER JOIN {$table_name} AS email_clicked_link_at 
				ON email_clicked_link.email_id = email_clicked_link_at.email_id
			WHERE 
				email_clicked_link.meta_key = %s
				AND email_clicked_link.meta_value = %s
				AND email_clicked_link_at.meta_key = %s
		";

		$prepared_query = $wpdb->prepare(
			$base_query,
			'email_clicked_link',
			'yes',
			'email_clicked_link_at'
		);

		$time_filter = '';
		switch ( $time_period ) {
			case 'week':
				$time_filter = ' AND YEARWEEK(email_clicked_link_at.meta_value, 1) = YEARWEEK(CURDATE(), 1)';
				break;
			case 'month':
				$time_filter = ' AND YEAR(email_clicked_link_at.meta_value) = YEAR(CURDATE()) AND MONTH(email_clicked_link_at.meta_value) = MONTH(CURDATE())';
				break;
			case 'year':
				$time_filter = ' AND YEAR(email_clicked_link_at.meta_value) = YEAR(CURDATE())';
				break;
		}

		$final_query = $prepared_query . $time_filter;

		$result = $wpdb->get_var( $final_query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		
		return $result;
	}
}
