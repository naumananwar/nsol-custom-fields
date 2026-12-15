<?php
/**
 * Helpers for field definitions that contain other fields (group, repeater, flexible content).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * A container holds its children either in `sub_fields` (group, repeater) or, for flexible content,
 * in `layouts[n].sub_fields`. Everything that walks field definitions goes through here so layouts are
 * never forgotten. Pure.
 */
final class FieldTree {

	/**
	 * The lists of child fields a field owns.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public static function child_lists( array $field ): array {
		$lists = array();
		if ( isset( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
			$lists[] = $field['sub_fields'];
		}
		foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $layout ) {
			$lists[] = is_array( $layout['sub_fields'] ?? null ) ? $layout['sub_fields'] : array();
		}
		return $lists;
	}

	/**
	 * Apply a transformation to every child list of a field (returns the new field).
	 *
	 * @param array<string,mixed>                                                      $field Field.
	 * @param callable(array<int,array<string,mixed>>):array<int,array<string,mixed>> $fn    Receives and returns a list.
	 * @return array<string,mixed>
	 */
	public static function map_lists( array $field, callable $fn ): array {
		if ( isset( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
			$field['sub_fields'] = $fn( $field['sub_fields'] );
		}
		if ( isset( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
			foreach ( $field['layouts'] as $i => $layout ) {
				$field['layouts'][ $i ]['sub_fields'] = $fn( is_array( $layout['sub_fields'] ?? null ) ? $layout['sub_fields'] : array() );
			}
		}
		return $field;
	}

	/**
	 * Every field in a list, including all descendants, depth first.
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<int,array<string,mixed>>
	 */
	public static function flatten( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$out[] = $field;
			foreach ( self::child_lists( $field ) as $list ) {
				$out = array_merge( $out, self::flatten( $list ) );
			}
		}
		return $out;
	}

	/**
	 * Replace field keys throughout a tree (including conditional logic rules that point at renamed fields).
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @param array<string,string>           $map    Old key => new key.
	 * @return array<int,array<string,mixed>>
	 */
	public static function remap_keys( array $fields, array $map ): array {
		foreach ( $fields as $i => $field ) {
			$field['key'] = $map[ $field['key'] ] ?? $field['key'];
			if ( ! empty( $field['conditional_logic'] ) ) {
				foreach ( $field['conditional_logic'] as $g => $rules ) {
					foreach ( $rules as $r => $rule ) {
						$field['conditional_logic'][ $g ][ $r ]['field'] = $map[ $rule['field'] ] ?? $rule['field'];
					}
				}
			}
			unset( $field['id'] );
			$fields[ $i ] = self::map_lists( $field, static fn( array $list ) => self::remap_keys( $list, $map ) );
		}
		return $fields;
	}

	/**
	 * Find a layout of a flexible content field by name.
	 *
	 * @param array<string,mixed> $field Flexible content field.
	 * @return array<string,mixed>|null
	 */
	public static function layout_by_name( array $field, string $name ): ?array {
		foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $layout ) {
			if ( ( $layout['name'] ?? null ) === $name ) {
				return $layout;
			}
		}
		return null;
	}
}
