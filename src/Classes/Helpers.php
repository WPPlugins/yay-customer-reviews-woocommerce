<?php
namespace YayRev\Classes;

use YayRev\Constants\BaseConstants;

/**
 * Helpers class
 */
class Helpers {

	/**
	 * Merge arrays recursively
	 *
	 * @param array $args The arguments to merge.
	 * @param array $defaults The default values.
	 * @return array The merged array.
	 */
	public static function wp_parse_args_recursive( &$args, $defaults ) {
		$args   = (array) $args;
		$result = $defaults;

		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) && isset( $result[ $key ] ) && is_array( $result[ $key ] ) ) {
				// If both $args and $defaults have an array at this key, merge them recursively
				$result[ $key ] = self::wp_parse_args_recursive( $value, $result[ $key ] );
			} else {
				// Otherwise, overwrite or add the value
				$result[ $key ] = $value;
			}
		}

		return $result;
	}

}
