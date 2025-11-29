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

	/**
	 * Encrypt a string using AES-256-CBC cipher
	 *
	 * @param string $string The string to encrypt.
	 * @param string $key The key to use for encryption.
	 * @return string The encrypted string.
	 */
	public static function encrypt( $string, $key = '' ) {
		$key = $key ?: ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' );
		$iv = openssl_random_pseudo_bytes(16);
		$encrypted = openssl_encrypt( $string, 'AES-256-CBC', $key, 0, $iv );
		return base64_encode( $encrypted . '::' . $iv ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
	
	/**
	 * Decrypt a string using AES-256-CBC cipher
	 *
	 * @param string $string The string to decrypt.
	 * @param string $key The key to use for decryption.
	 * @return string The decrypted string.
	 */
	public static function decrypt( $string, $key = '' ) {
		$key = $key ?: ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' );
		list( $encrypted_data, $iv ) = explode( '::', base64_decode( $string ), 2 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return openssl_decrypt( $encrypted_data, 'AES-256-CBC', $key, 0, $iv );
	}

}
