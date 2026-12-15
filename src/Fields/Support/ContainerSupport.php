<?php
/**
 * Row level helpers shared by group, repeater and flexible content.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;

defined( 'ABSPATH' ) || exit;

/**
 * A "row" is one set of sub field values: a group's value, one repeater row, or one flexible content row.
 * Submitted rows are keyed by sub field KEY; logical rows are keyed by sub field NAME.
 */
final class ContainerSupport {

	/**
	 * Sanitise submitted input for one row. Sub fields that were not submitted (for example because conditional
	 * logic hid them) are left out of the row.
	 *
	 * @param array<int,array<string,mixed>> $subs  Sub fields.
	 * @param array<string,mixed>            $input Row keyed by sub field key.
	 * @return array<string,mixed>
	 */
	public static function sanitize_row( array $subs, array $input, ?FieldTypeRegistry $types = null ): array {
		$types = $types ?? FieldTypeRegistry::instance();
		$row   = array();
		foreach ( $subs as $sub ) {
			$type = $types->get( $sub['type'] );
			if ( null === $type || ! $type->stores_value() || ! array_key_exists( $sub['key'], $input ) ) {
				continue;
			}
			$row[ $sub['name'] ] = apply_filters( 'nsol/sanitize_value', $type->sanitize( $input[ $sub['key'] ], $sub ), $sub );
		}
		return $row;
	}

	/**
	 * Validate one sanitised row. Sub fields hidden by conditional logic are skipped.
	 *
	 * @param array<int,array<string,mixed>> $subs Sub fields.
	 * @param array<string,mixed>            $row  Logical row keyed by sub field name.
	 * @return string[] Error messages.
	 */
	public static function validate_row( array $subs, array $row, ?FieldTypeRegistry $types = null ): array {
		$types  = $types ?? FieldTypeRegistry::instance();
		$values = array();
		foreach ( $subs as $sub ) {
			if ( array_key_exists( $sub['name'], $row ) ) {
				$values[ $sub['key'] ] = $row[ $sub['name'] ];
			}
		}
		$visible  = FieldValidator::visibility( $subs, $values );
		$messages = array();

		foreach ( $subs as $sub ) {
			$type = $types->get( $sub['type'] );
			if ( null === $type || ! $type->stores_value() || empty( $visible[ $sub['key'] ] ) ) {
				continue;
			}
			if ( ! array_key_exists( $sub['name'], $row ) ) {
				if ( ! empty( $sub['required'] ) ) {
					/* translators: %s: field label */
					$messages[] = sprintf( __( '%s is required.', 'nsol-custom-fields' ), $sub['label'] );
				}
				continue;
			}
			$check = $type->validate( $row[ $sub['name'] ], $sub );
			if ( true === $check ) {
				$check = apply_filters( 'nsol/validate_value', true, $row[ $sub['name'] ], $sub );
			}
			if ( true !== $check ) {
				foreach ( explode( "\n", is_string( $check ) ? $check : __( 'Invalid value.', 'nsol-custom-fields' ) ) as $line ) {
					$messages[] = $line;
				}
			}
		}
		return $messages;
	}

	/**
	 * Final normalisation before writing.
	 *
	 * @param array<int,array<string,mixed>> $subs Sub fields.
	 * @param array<string,mixed>            $row  Logical row.
	 * @return array<string,mixed>
	 */
	public static function prepare_row( array $subs, array $row, ?FieldTypeRegistry $types = null ): array {
		$types = $types ?? FieldTypeRegistry::instance();
		foreach ( $subs as $sub ) {
			$type = $types->get( $sub['type'] );
			if ( null !== $type && $type->stores_value() && array_key_exists( $sub['name'], $row ) ) {
				$row[ $sub['name'] ] = $type->prepare_save( $row[ $sub['name'] ], $sub );
			}
		}
		return $row;
	}

	/**
	 * Apply every sub field's return format. Values that are not stored come back as null.
	 *
	 * @param array<int,array<string,mixed>> $subs Sub fields.
	 * @param mixed                          $row  Logical row.
	 * @return array<string,mixed>
	 */
	public static function format_row( array $subs, $row, ?FieldTypeRegistry $types = null ): array {
		$types = $types ?? FieldTypeRegistry::instance();
		$row   = is_array( $row ) ? $row : array();
		$out   = array();
		foreach ( $subs as $sub ) {
			$type = $types->get( $sub['type'] );
			if ( null === $type || ! $type->stores_value() ) {
				continue;
			}
			$value = $row[ $sub['name'] ] ?? null;
			if ( null === $value ) {
				$value = $type->default_value( $sub );
			}
			$out[ $sub['name'] ] = null === $value ? null : $type->format( $value, $sub );
		}
		return $out;
	}

	/**
	 * Join error messages into the single string the validator expects.
	 *
	 * @param string[] $messages Messages.
	 * @return true|string
	 */
	public static function result( array $messages ) {
		return $messages ? implode( "\n", $messages ) : true;
	}
}
