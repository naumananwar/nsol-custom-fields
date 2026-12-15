<?php
/**
 * Sanitises and validates submitted input for a set of fields.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

defined( 'ABSPATH' ) || exit;

final class FieldValidator {

	/**
	 * Process submitted input keyed by field key.
	 *
	 * - Fields absent from the input are skipped (their stored value is left alone).
	 * - Fields hidden by conditional logic (their own, or their tab's) are skipped entirely: not validated, not saved.
	 * - Presentational fields (message, tab, accordion) never produce values.
	 *
	 * @param array<int,array<string,mixed>> $fields   Field definitions in display order.
	 * @param array<string,mixed>            $input    Unslashed input keyed by field key.
	 * @param FieldTypeRegistry|null         $types    Type registry.
	 * @param callable|null                  $existing Receives a field and returns its stored value (for rules that
	 *                                                 refer to fields not present in the input), or null.
	 * @return array{values:array<string,array{field:array,value:mixed}>,errors:array<string,string>}
	 */
	public static function process( array $fields, array $input, ?FieldTypeRegistry $types = null, ?callable $existing = null ): array {
		$types = $types ?? FieldTypeRegistry::instance();

		// Pass 1: sanitise everything that was submitted.
		$sanitised = array();
		foreach ( $fields as $field ) {
			$type = $types->get( $field['type'] );
			if ( null === $type || ! $type->stores_value() || ! array_key_exists( $field['key'], $input ) ) {
				continue;
			}
			$value = $type->sanitize( $input[ $field['key'] ], $field );
			$sanitised[ $field['key'] ] = apply_filters( 'nsol/sanitize_value', $value, $field );
		}

		// Values that conditional logic can see: submitted values win, stored values fill the gaps.
		$visible_values = array();
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field['key'], $sanitised ) ) {
				$visible_values[ $field['key'] ] = $sanitised[ $field['key'] ];
			} elseif ( null !== $existing ) {
				$visible_values[ $field['key'] ] = $existing( $field );
			}
		}

		// Pass 2: validate visible fields.
		$visible = self::visibility( $fields, $visible_values );
		$values  = array();
		$errors  = array();
		foreach ( $fields as $field ) {
			$type = $types->get( $field['type'] );
			if ( null === $type || ! $type->stores_value() || ! array_key_exists( $field['key'], $sanitised ) ) {
				continue;
			}
			if ( empty( $visible[ $field['key'] ] ) ) {
				continue;
			}

			$value = $sanitised[ $field['key'] ];
			$check = $type->validate( $value, $field );
			if ( true === $check ) {
				$check = apply_filters( 'nsol/validate_value', true, $value, $field );
			}
			if ( true !== $check ) {
				$errors[ $field['key'] ] = is_string( $check ) ? $check : __( 'Invalid value.', 'nsol-custom-fields' );
				continue;
			}
			$values[ $field['key'] ] = array(
				'field' => $field,
				'value' => $type->prepare_save( $value, $field ),
			);
		}
		return array( 'values' => $values, 'errors' => $errors );
	}

	/**
	 * Which fields are visible for the given values, keyed by field key.
	 *
	 * A field is hidden when its own conditional logic fails or when it sits in a hidden tab. A hidden field counts as
	 * having no value for fields that depend on it, so chains resolve consistently. The result is computed to a fixed
	 * point (bounded by the number of fields, which also makes circular rules terminate). The JavaScript twin is
	 * `resolveVisibility()` in assets/src/js/fields/conditional.js; both are checked against the same fixtures.
	 *
	 * @param array<int,array<string,mixed>> $fields Fields in display order.
	 * @param array<string,mixed>            $values Field key => value.
	 * @return array<string,bool>
	 */
	public static function visibility( array $fields, array $values ): array {
		$visible = array();
		foreach ( $fields as $field ) {
			$visible[ $field['key'] ] = true;
		}
		for ( $i = 0, $max = count( $fields ) + 1; $i < $max; $i++ ) {
			$effective = array();
			foreach ( $values as $key => $value ) {
				$effective[ $key ] = ( $visible[ $key ] ?? true ) ? $value : null;
			}
			$next     = array();
			$tab_open = true;
			foreach ( $fields as $field ) {
				$own = ConditionalLogic::is_visible( $field['conditional_logic'] ?? array(), $effective );
				if ( 'tab' === $field['type'] ) {
					$tab_open = $own;
					$next[ $field['key'] ] = $own;
					continue;
				}
				$next[ $field['key'] ] = $own && $tab_open;
			}
			if ( $next === $visible ) {
				break;
			}
			$visible = $next;
		}
		return $visible;
	}
}
