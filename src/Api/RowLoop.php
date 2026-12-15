<?php
/**
 * Row loops for repeater and flexible content fields (`nsol_have_rows()` and friends).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

defined( 'ABSPATH' ) || exit;

/**
 * A stack of loops. `have_rows()` starts a loop (or continues the one on top of the stack), `the_row()` advances it,
 * and a loop that runs out is removed so the same selector can be looped again. Inside a row, `have_rows( 'name' )`
 * with no explicit object loops the sub field of the current row (nested repeaters and flexible layouts).
 *
 * The state is pure PHP: values come in through a callable, so the logic is unit tested without WordPress.
 */
final class RowLoop {

	public const LAYOUT_KEY = 'acf_fc_layout';

	/** @var array<int,array{selector:string,ref:string,nested:bool,rows:array<int,mixed>,index:int,row:mixed,field:?array}> */
	private static array $stack = array();

	/**
	 * Start or continue a loop.
	 *
	 * @param string   $selector     Field name.
	 * @param string   $ref_id       Identity of the object being read ("post_5", "option", or "" for the current one).
	 * @param callable $fetch        Returns the field's rows for a top level loop.
	 * @param bool     $implicit_ref True when the caller gave no object (so a sub field of the current row applies).
	 * @param callable|null $field    Returns the field definition for a top level loop (used to find sub field types).
	 * @return bool Whether there is a row to read with the_row().
	 */
	public static function have_rows( string $selector, string $ref_id, callable $fetch, bool $implicit_ref, ?callable $field = null ): bool {
		$top = self::top();
		if ( null !== $top && $top['selector'] === $selector && ( $top['nested'] ? $implicit_ref : $top['ref'] === $ref_id ) ) {
			if ( $top['index'] + 1 < count( $top['rows'] ) ) {
				return true;
			}
			array_pop( self::$stack ); // Finished: the loop can be started again.
			return false;
		}

		$nested = false;
		if ( null !== $top && $implicit_ref && $top['index'] >= 0 && is_array( $top['row'] ) && array_key_exists( $selector, $top['row'] ) ) {
			$rows   = $top['row'][ $selector ];
			$nested = true;
			$def    = self::child_def( $top, $selector );
		} else {
			$rows = $fetch();
			$def  = null !== $field ? $field() : null;
		}
		if ( ! is_array( $rows ) || array() === $rows ) {
			return false;
		}
		self::$stack[] = array(
			'selector' => $selector,
			'ref'      => $ref_id,
			'nested'   => $nested,
			'rows'     => array_values( $rows ),
			'index'    => -1,
			'row'      => null,
			'field'    => is_array( $def ) ? $def : null,
		);
		return true;
	}

	/**
	 * Move to the next row of the current loop.
	 *
	 * @return array<string,mixed>|false The row, or false when there is no loop or no more rows.
	 */
	public static function the_row() {
		$i = count( self::$stack ) - 1;
		if ( $i < 0 ) {
			return false;
		}
		++self::$stack[ $i ]['index'];
		$row = self::$stack[ $i ]['rows'][ self::$stack[ $i ]['index'] ] ?? false;
		self::$stack[ $i ]['row'] = is_array( $row ) ? $row : false;
		return self::$stack[ $i ]['row'];
	}

	/**
	 * A sub field of the current row, or null outside a loop.
	 *
	 * @return mixed
	 */
	public static function sub_field( string $name ) {
		$top = self::top();
		if ( null === $top || ! is_array( $top['row'] ) ) {
			return null;
		}
		return $top['row'][ $name ] ?? null;
	}

	/**
	 * Definition of a sub field of the current row (looked up in the layout of the row for flexible content), or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function sub_field_def( string $name ): ?array {
		$top = self::top();
		return null === $top ? null : self::child_def( $top, $name );
	}

	/** The whole current row, or false. @return array<string,mixed>|false */
	public static function row() {
		$top = self::top();
		return ( null !== $top && is_array( $top['row'] ) ) ? $top['row'] : false;
	}

	/** 1-based number of the current row, or 0 outside a loop. */
	public static function index(): int {
		$top = self::top();
		return null === $top ? 0 : $top['index'] + 1;
	}

	/** Layout name of the current row of a flexible content field, or false. @return string|false */
	public static function layout() {
		$row = self::row();
		return ( false !== $row && isset( $row[ self::LAYOUT_KEY ] ) ) ? (string) $row[ self::LAYOUT_KEY ] : false;
	}

	/** How many loops are open (nesting depth). */
	public static function depth(): int {
		return count( self::$stack );
	}

	/** Forget every loop (after a `break`, or in tests). */
	public static function reset(): void {
		self::$stack = array();
	}

	/**
	 * @param array<string,mixed> $frame A loop frame.
	 * @return array<string,mixed>|null
	 */
	private static function child_def( array $frame, string $name ): ?array {
		$field = $frame['field'] ?? null;
		if ( ! is_array( $field ) ) {
			return null;
		}
		$subs = $field['sub_fields'] ?? array();
		if ( isset( $field['layouts'] ) && is_array( $frame['row'] ) ) {
			$layout_name = (string) ( $frame['row'][ self::LAYOUT_KEY ] ?? '' );
			foreach ( $field['layouts'] as $layout ) {
				if ( ( $layout['name'] ?? null ) === $layout_name ) {
					$subs = $layout['sub_fields'] ?? array();
					break;
				}
			}
		}
		foreach ( $subs as $sub ) {
			if ( ( $sub['name'] ?? null ) === $name ) {
				return $sub;
			}
		}
		return null;
	}

	/**
	 * @return array{selector:string,ref:string,nested:bool,rows:array<int,mixed>,index:int,row:mixed,field:?array}|null
	 */
	private static function top(): ?array {
		return self::$stack ? self::$stack[ count( self::$stack ) - 1 ] : null;
	}
}
