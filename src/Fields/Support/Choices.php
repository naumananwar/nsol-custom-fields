<?php
/**
 * Parsing of choice lists.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

defined( 'ABSPATH' ) || exit;

final class Choices {

	/**
	 * Parse "value : Label" lines. A line without a colon uses the text as both value and label.
	 * Later duplicates of a value are ignored. Pure.
	 *
	 * @return array<string,string> value => label
	 */
	public static function parse( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				$value = $label = $line;
			} else {
				$value = trim( substr( $line, 0, $pos ) );
				$label = trim( substr( $line, $pos + 1 ) );
				if ( '' === $label ) {
					$label = $value;
				}
			}
			if ( '' === $value || isset( $out[ $value ] ) ) {
				continue;
			}
			$out[ (string) $value ] = $label;
		}
		return $out;
	}

	/**
	 * Split a default value into a list of values (one per line, or comma separated for single line input).
	 *
	 * @return string[]
	 */
	public static function split_values( string $text ): array {
		$parts = preg_split( '/\r\n|\r|\n/', trim( $text ) ) ?: array();
		if ( 1 === count( $parts ) ) {
			$parts = explode( ',', $parts[0] );
		}
		return array_values( array_filter( array_map( 'trim', $parts ), static fn( $v ) => '' !== $v ) );
	}

	/**
	 * Normalise a stored/submitted value into a list of strings. Pure.
	 *
	 * @param mixed $value Scalar, array or null.
	 * @return string[]
	 */
	public static function to_list( $value ): array {
		if ( null === $value || '' === $value ) {
			return array();
		}
		$items = is_array( $value ) ? $value : array( $value );
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$out[] = (string) $item;
			}
		}
		return $out;
	}
}
