<?php
/**
 * Date/time conversion between native input values, storage formats and return formats.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Kinds: "date" (input Y-m-d), "datetime" (input Y-m-d\TH:i), "time" (input H:i).
 * Storage format is a PHP date() format chosen per field (e.g. Ymd, Y-m-d H:i:s, U, H:i:s).
 * Date-only values are wall dates and always use UTC so they never shift with time zones.
 */
final class DateFormats {

	private const INPUT = array(
		'date'     => 'Y-m-d',
		'datetime' => 'Y-m-d\TH:i',
		'time'     => 'H:i',
	);

	/**
	 * Parse a string using a format; null when it does not match exactly.
	 */
	public static function parse( string $value, string $format, ?\DateTimeZone $tz = null ): ?\DateTimeImmutable {
		$tz  = $tz ?? new \DateTimeZone( 'UTC' );
		$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value, $tz );
		if ( false === $date ) {
			return null;
		}
		$errors = \DateTimeImmutable::getLastErrors();
		if ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
			return null;
		}
		// Reject normalised overflow such as 2024-02-31.
		if ( $date->format( $format ) !== $value ) {
			return null;
		}
		// A timestamp is an instant; show it in the requested zone (other formats are already wall time in $tz).
		return 'U' === $format ? $date->setTimezone( $tz ) : $date;
	}

	/**
	 * Native input value -> storage string. '' stays ''. Null when invalid.
	 * Values already in the storage format are accepted too (programmatic updates).
	 */
	public static function from_input( string $input, string $storage, string $kind, ?\DateTimeZone $tz = null ): ?string {
		$input = trim( $input );
		if ( '' === $input ) {
			return '';
		}
		$tz = 'date' === $kind ? new \DateTimeZone( 'UTC' ) : $tz;
		foreach ( self::input_variants( $kind ) as $format ) {
			$date = self::parse( $input, $format, $tz );
			if ( null !== $date ) {
				return $date->format( $storage );
			}
		}
		return null !== self::parse( $input, $storage, $tz ) ? $input : null;
	}

	/**
	 * Storage string -> native input value ('' when it cannot be parsed).
	 */
	public static function to_input( string $stored, string $storage, string $kind, ?\DateTimeZone $tz = null ): string {
		$date = self::parse( $stored, $storage, 'date' === $kind ? new \DateTimeZone( 'UTC' ) : $tz );
		return null === $date ? '' : $date->format( self::INPUT[ $kind ] ?? 'Y-m-d' );
	}

	/**
	 * Storage string -> return format. Falls back to the stored string when it cannot be parsed.
	 */
	public static function format( string $stored, string $storage, string $return, string $kind, ?\DateTimeZone $tz = null ): string {
		$date = self::parse( $stored, $storage, 'date' === $kind ? new \DateTimeZone( 'UTC' ) : $tz );
		return null === $date ? $stored : $date->format( $return );
	}

	/**
	 * @return string[]
	 */
	private static function input_variants( string $kind ): array {
		switch ( $kind ) {
			case 'datetime':
				return array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i' );
			case 'time':
				return array( 'H:i', 'H:i:s' );
			default:
				return array( 'Y-m-d' );
		}
	}
}
