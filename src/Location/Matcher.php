<?php
/**
 * Evaluates location rule groups against a screen context.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location;

defined( 'ABSPATH' ) || exit;

final class Matcher {

	/**
	 * A location is a list of rule groups (OR). Each group is a list of rules (AND).
	 * An empty location never matches, so a group needs at least one rule to be shown.
	 *
	 * @param array<int,array<int,array{param:string,operator:string,value:string}>> $location Rule groups.
	 * @param array<string,mixed>                                                   $context  Screen context.
	 */
	public static function matches( array $location, array $context ): bool {
		$registry = RuleRegistry::instance();

		foreach ( $location as $group ) {
			if ( ! is_array( $group ) || array() === $group ) {
				continue;
			}
			$all = true;
			foreach ( $group as $rule_data ) {
				$rule = $registry->get( (string) ( $rule_data['param'] ?? '' ) );
				if ( null === $rule || ! $rule->matches( (string) ( $rule_data['operator'] ?? '==' ), (string) ( $rule_data['value'] ?? '' ), $context ) ) {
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
	 * Validate and normalise a location array from untrusted input.
	 *
	 * @param mixed $raw Raw location.
	 * @return array{0:array,1:?string} Normalised location and an error message (null when valid).
	 */
	public static function normalize( $raw ): array {
		$registry = RuleRegistry::instance();
		$out      = array();

		if ( ! is_array( $raw ) ) {
			return array( array(), null );
		}

		foreach ( $raw as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$clean = array();
			foreach ( $group as $rule_data ) {
				if ( ! is_array( $rule_data ) ) {
					continue;
				}
				$param    = isset( $rule_data['param'] ) && is_string( $rule_data['param'] ) ? $rule_data['param'] : '';
				$operator = isset( $rule_data['operator'] ) && is_string( $rule_data['operator'] ) ? $rule_data['operator'] : '==';
				$value    = isset( $rule_data['value'] ) && is_scalar( $rule_data['value'] ) ? sanitize_text_field( (string) $rule_data['value'] ) : '';

				if ( null === $registry->get( $param ) ) {
					/* translators: %s: rule parameter */
					return array( array(), sprintf( __( 'Unknown location rule "%s".', 'nsol-custom-fields' ), $param ) );
				}
				if ( ! in_array( $operator, AbstractRule::OPERATORS, true ) ) {
					return array( array(), __( 'Invalid location rule operator.', 'nsol-custom-fields' ) );
				}
				$clean[] = array( 'param' => $param, 'operator' => $operator, 'value' => $value );
			}
			if ( $clean ) {
				$out[] = $clean;
			}
		}
		return array( $out, null );
	}
}
