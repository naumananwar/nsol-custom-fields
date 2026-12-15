<?php
/**
 * Conditional logic: normalisation and evaluation (pure).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Support\Choices;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

/**
 * A field's `conditional_logic` is a list of OR groups; each group is a list of AND rules
 * {field: <field key>, operator, value}. The JavaScript twin lives in assets/src/js/fields/conditional.js;
 * both are verified against tests/fixtures/conditional-cases.json.
 */
final class ConditionalLogic {

	public const OPERATORS = array( '==empty', '!=empty', '==', '!=', '==contains', '==pattern' );

	/**
	 * Normalise untrusted conditional logic. Returns [logic, error|null].
	 *
	 * @param mixed $raw Raw value.
	 * @return array{0:array,1:?string}
	 */
	public static function normalize( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array( array(), null );
		}
		$out = array();
		foreach ( $raw as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$rules = array();
			foreach ( $group as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$field    = isset( $rule['field'] ) && is_string( $rule['field'] ) ? $rule['field'] : '';
				$operator = isset( $rule['operator'] ) && is_string( $rule['operator'] ) ? $rule['operator'] : '';
				if ( 0 !== strpos( $field, MetaKeyResolver::FIELD_KEY_PREFIX ) || ! MetaKeyResolver::is_valid_key( $field ) ) {
					return array( array(), __( 'A conditional logic rule must reference a field.', 'nsol-custom-fields' ) );
				}
				if ( ! in_array( $operator, self::OPERATORS, true ) ) {
					return array( array(), __( 'Invalid conditional logic operator.', 'nsol-custom-fields' ) );
				}
				$value = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '';
				if ( '==pattern' === $operator && '' !== $value && false === @preg_match( self::pattern( $value ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- invalid user regex is reported below.
					return array( array(), __( 'A conditional logic pattern is not a valid regular expression.', 'nsol-custom-fields' ) );
				}
				$rules[] = array( 'field' => $field, 'operator' => $operator, 'value' => $value );
			}
			if ( $rules ) {
				$out[] = $rules;
			}
		}
		return array( $out, null );
	}

	/**
	 * All field keys referenced by a logic structure.
	 *
	 * @param array $logic Normalised logic.
	 * @return string[]
	 */
	public static function referenced_keys( array $logic ): array {
		$keys = array();
		foreach ( $logic as $group ) {
			foreach ( $group as $rule ) {
				$keys[] = $rule['field'];
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Whether a field is visible given current values. Empty logic means always visible.
	 *
	 * @param array                $logic  Normalised logic.
	 * @param array<string,mixed>  $values Field key => value.
	 */
	public static function is_visible( array $logic, array $values ): bool {
		if ( ! $logic ) {
			return true;
		}
		foreach ( $logic as $group ) {
			$all = true;
			foreach ( $group as $rule ) {
				if ( ! self::rule_matches( $rule['operator'], $values[ $rule['field'] ] ?? null, (string) $rule['value'] ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Evaluate one rule.
	 *
	 * @param string $operator One of OPERATORS.
	 * @param mixed  $actual   Current value of the referenced field.
	 * @param string $expected Rule value.
	 */
	public static function rule_matches( string $operator, $actual, string $expected ): bool {
		$values = Choices::to_list( $actual );

		switch ( $operator ) {
			case '==empty':
				return array() === $values;
			case '!=empty':
				return array() !== $values;
			case '==':
				return in_array( $expected, $values, true );
			case '!=':
				return ! in_array( $expected, $values, true );
			case '==contains':
				if ( '' === $expected ) {
					return false;
				}
				foreach ( $values as $value ) {
					if ( false !== strpos( $value, $expected ) ) {
						return true;
					}
				}
				return false;
			case '==pattern':
				if ( '' === $expected ) {
					return false;
				}
				$regex = self::pattern( $expected );
				foreach ( $values as $value ) {
					if ( 1 === @preg_match( $regex, $value ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- invalid regex simply does not match.
						return true;
					}
				}
				return false;
		}
		return false;
	}

	/**
	 * Turn a delimiter-less pattern into a PCRE pattern (unicode mode), like JavaScript's `new RegExp(p, 'u')`.
	 */
	public static function pattern( string $pattern ): string {
		return '~' . str_replace( '~', '\~', $pattern ) . '~u';
	}
}
