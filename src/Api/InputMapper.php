<?php
/**
 * Maps friendly, name-keyed values (JSON, PHP arrays) onto the field-key-keyed input the sanitise / validate pipeline
 * reads, so the REST API can reuse exactly the checks the edit screens use.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

defined( 'ABSPATH' ) || exit;

final class InputMapper {

	/**
	 * Convert one field's value. Containers are converted recursively; everything else passes through unchanged.
	 *
	 * Repeater:        list of rows, each keyed by sub field name.
	 * Flexible content: list of rows keyed by sub field name, each with `acf_fc_layout` (the layout name).
	 * Group:           object keyed by sub field name.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param mixed               $value Value keyed by name.
	 * @return mixed Value keyed by field key (containers) or the value itself.
	 */
	public static function to_input( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'group':
				return is_array( $value ) ? self::row( $field['sub_fields'] ?? array(), $value ) : array();

			case 'repeater':
				$rows = array();
				foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
					if ( is_array( $row ) ) {
						$rows[] = self::row( $field['sub_fields'] ?? array(), $row );
					}
				}
				return $rows;

			case 'flexible_content':
				$rows = array();
				foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$name   = isset( $row[ RowLoop::LAYOUT_KEY ] ) && is_scalar( $row[ RowLoop::LAYOUT_KEY ] ) ? (string) $row[ RowLoop::LAYOUT_KEY ] : '';
					$layout = null;
					foreach ( $field['layouts'] ?? array() as $candidate ) {
						if ( ( $candidate['name'] ?? null ) === $name ) {
							$layout = $candidate;
							break;
						}
					}
					if ( null === $layout ) {
						continue; // Unknown layouts are dropped, as the edit screen does.
					}
					$rows[] = array( '_layout' => $name ) + self::row( $layout['sub_fields'] ?? array(), $row );
				}
				return $rows;

			default:
				return $value;
		}
	}

	/**
	 * @param array<int,array<string,mixed>> $subs Sub fields.
	 * @param array<string,mixed>            $row  Values keyed by name.
	 * @return array<string,mixed> Values keyed by sub field key.
	 */
	private static function row( array $subs, array $row ): array {
		$out = array();
		foreach ( $subs as $sub ) {
			if ( array_key_exists( $sub['name'], $row ) ) {
				$out[ $sub['key'] ] = self::to_input( $sub, $row[ $sub['name'] ] );
			}
		}
		return $out;
	}
}
