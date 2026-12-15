<?php
/**
 * Safe unserialize for data read from the database or from files: never creates objects.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

defined( 'ABSPATH' ) || exit;

final class Serial {

	/**
	 * Decode a serialized array; anything else (including objects) comes back as an empty array.
	 *
	 * @param mixed $value Stored value.
	 * @return array<mixed>
	 */
	public static function decode( $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value || ! preg_match( '/^a:\d+:\{/', $value ) ) {
			return array();
		}
		$data = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions -- allowed_classes is false; malformed data returns false.
		return is_array( $data ) ? self::strip_incomplete( $data ) : array();
	}

	/**
	 * Remove anything that is not plain data (an object that could not be created becomes __PHP_Incomplete_Class).
	 *
	 * @param array<mixed> $data Decoded data.
	 * @return array<mixed>
	 */
	private static function strip_incomplete( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_object( $value ) ) {
				unset( $data[ $key ] );
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::strip_incomplete( $value );
			}
		}
		return $data;
	}
}
