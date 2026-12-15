<?php
/**
 * Reads, writes and deletes field values, including values nested inside groups, repeaters and flexible content.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Fields\FieldTypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Storage layout (identical to Advanced Custom Fields, so existing data is readable without conversion):
 *
 *   group          {name} = ''                      {name}_{sub}            = value
 *   repeater       {name} = row count               {name}_{i}_{sub}        = value
 *   flexible       {name} = ['layout', 'layout']    {name}_{i}_{sub}        = value
 *
 * Every stored value `x` has `_x` holding the field key. Nesting simply repeats the pattern with the parent's
 * meta name as the prefix, for example `slides_2_buttons_0_label`.
 *
 * The "logical" value seen by callers:
 *   group     [name => value, ...]
 *   repeater  [[name => value, ...], ...]
 *   flexible  [['acf_fc_layout' => 'layout', name => value, ...], ...]
 */
final class FieldValueIO {

	public const LAYOUT_KEY = 'acf_fc_layout';

	/** Safety limit for rows read or written per field (filterable with `nsol/max_rows`). */
	public const MAX_ROWS = 5000;

	private static function max_rows(): int {
		$max = (int) apply_filters( 'nsol/max_rows', self::MAX_ROWS );
		return $max > 0 ? $max : self::MAX_ROWS;
	}

	private static function kind( array $field ): string {
		$type = FieldTypeRegistry::instance()->get( (string) ( $field['type'] ?? '' ) );
		return null === $type ? 'single' : $type->storage_kind();
	}

	private static function stores( array $field ): bool {
		$type = FieldTypeRegistry::instance()->get( (string) ( $field['type'] ?? '' ) );
		return null === $type || $type->stores_value();
	}

	/**
	 * @param array<int,array<string,mixed>> $subs Sub fields.
	 * @return array<int,array<string,mixed>> Only those that hold a value.
	 */
	private static function storing( array $subs ): array {
		return array_values( array_filter( $subs, array( self::class, 'stores' ) ) );
	}

	/**
	 * Read the logical value of a field. Null when nothing is stored.
	 *
	 * @param ObjectRef           $ref    Object.
	 * @param array<string,mixed> $field  Field definition.
	 * @param string              $prefix Parent meta prefix ("" at the top level, e.g. "slides_2_" inside a row).
	 * @return mixed
	 */
	public static function read( ObjectRef $ref, array $field, string $prefix = '' ) {
		$meta = $prefix . $field['name'];

		switch ( self::kind( $field ) ) {
			case 'group':
				$any = ValueStore::exists( $ref, $meta );
				$out = array();
				foreach ( self::storing( $field['sub_fields'] ?? array() ) as $sub ) {
					$value = self::read( $ref, $sub, $meta . '_' );
					$any   = $any || null !== $value;
					$out[ $sub['name'] ] = $value;
				}
				return $any ? $out : null;

			case 'repeater':
				$count = ValueStore::get( $ref, $meta );
				if ( null === $count ) {
					return null;
				}
				$rows = array();
				$n    = min( max( 0, (int) $count ), self::max_rows() );
				for ( $i = 0; $i < $n; $i++ ) {
					$row = array();
					foreach ( self::storing( $field['sub_fields'] ?? array() ) as $sub ) {
						$row[ $sub['name'] ] = self::read( $ref, $sub, $meta . '_' . $i . '_' );
					}
					$rows[] = $row;
				}
				return $rows;

			case 'flexible':
				$layouts = ValueStore::get( $ref, $meta );
				if ( null === $layouts ) {
					return null;
				}
				$rows = array();
				foreach ( array_slice( is_array( $layouts ) ? array_values( $layouts ) : array(), 0, self::max_rows() ) as $i => $layout_name ) {
					$layout = FieldTree::layout_by_name( $field, (string) $layout_name );
					if ( null === $layout ) {
						continue; // The layout was removed from the field definition; its rows cannot be interpreted.
					}
					$row = array( self::LAYOUT_KEY => (string) $layout_name );
					foreach ( self::storing( $layout['sub_fields'] ?? array() ) as $sub ) {
						$row[ $sub['name'] ] = self::read( $ref, $sub, $meta . '_' . $i . '_' );
					}
					$rows[] = $row;
				}
				return $rows;

			default:
				return ValueStore::get( $ref, $meta );
		}
	}

	/**
	 * Write a logical value. Groups merge (only the names provided are written); repeaters and flexible content
	 * are replaced, and rows that no longer exist are removed together with their nested values.
	 *
	 * @param ObjectRef           $ref    Object.
	 * @param array<string,mixed> $field  Field definition.
	 * @param mixed               $value  Logical value.
	 * @param string              $prefix Parent meta prefix.
	 * @return string[] Meta names written (used by parents to find stale rows).
	 */
	public static function write( ObjectRef $ref, array $field, $value, string $prefix = '' ): array {
		// A whole field (all its rows) is written as one batch: see ValueStore::batched().
		if ( ! ValueStore::batching() && ValueStore::batchable( $ref ) ) {
			return ValueStore::batched( $ref, static fn() => self::write( $ref, $field, $value, $prefix ) );
		}
		$meta    = $prefix . $field['name'];
		$written = array( $meta );

		switch ( self::kind( $field ) ) {
			case 'group':
				$value = is_array( $value ) ? $value : array();
				ValueStore::update( $ref, $meta, '', $field['key'] );
				foreach ( self::storing( $field['sub_fields'] ?? array() ) as $sub ) {
					if ( array_key_exists( $sub['name'], $value ) ) {
						$written = array_merge( $written, self::write( $ref, $sub, $value[ $sub['name'] ], $meta . '_' ) );
					}
				}
				return $written;

			case 'repeater':
				$rows = is_array( $value ) ? array_slice( array_values( $value ), 0, self::max_rows() ) : array();
				ValueStore::update( $ref, $meta, count( $rows ), $field['key'] );
				foreach ( $rows as $i => $row ) {
					$row = is_array( $row ) ? $row : array();
					foreach ( self::storing( $field['sub_fields'] ?? array() ) as $sub ) {
						if ( array_key_exists( $sub['name'], $row ) ) {
							$written = array_merge( $written, self::write( $ref, $sub, $row[ $sub['name'] ], $meta . '_' . $i . '_' ) );
						}
					}
				}
				self::remove_stale_rows( $ref, $meta, $written );
				return $written;

			case 'flexible':
				$names = array();
				$items = array();
				foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
					$layout = is_array( $row ) ? FieldTree::layout_by_name( $field, (string) ( $row[ self::LAYOUT_KEY ] ?? '' ) ) : null;
					if ( null === $layout || count( $names ) >= self::max_rows() ) {
						continue;
					}
					$names[] = $layout['name'];
					$items[] = array( $layout, $row );
				}
				ValueStore::update( $ref, $meta, $names, $field['key'] );
				foreach ( $items as $i => $item ) {
					list( $layout, $row ) = $item;
					foreach ( self::storing( $layout['sub_fields'] ?? array() ) as $sub ) {
						if ( array_key_exists( $sub['name'], $row ) ) {
							$written = array_merge( $written, self::write( $ref, $sub, $row[ $sub['name'] ], $meta . '_' . $i . '_' ) );
						}
					}
				}
				self::remove_stale_rows( $ref, $meta, $written );
				return $written;

			default:
				ValueStore::update( $ref, $meta, $value, $field['key'] );
				return $written;
		}
	}

	/**
	 * Delete a field's value, including all nested rows.
	 *
	 * @param ObjectRef           $ref    Object.
	 * @param array<string,mixed> $field  Field definition.
	 * @param string              $prefix Parent meta prefix.
	 */
	public static function delete( ObjectRef $ref, array $field, string $prefix = '' ): void {
		if ( ! ValueStore::batching() && ValueStore::batchable( $ref ) ) {
			ValueStore::batched( $ref, static fn() => self::delete( $ref, $field, $prefix ) );
			return;
		}
		$meta = $prefix . $field['name'];
		switch ( self::kind( $field ) ) {
			case 'group':
				foreach ( self::storing( $field['sub_fields'] ?? array() ) as $sub ) {
					self::delete( $ref, $sub, $meta . '_' );
				}
				break;
			case 'repeater':
			case 'flexible':
				self::remove_stale_rows( $ref, $meta, array() );
				break;
		}
		ValueStore::delete( $ref, $meta );
	}

	/**
	 * Remove every `{meta}_{n}_...` value (and its reference) that is not in $keep.
	 *
	 * @param string[] $keep Meta names that were just written.
	 */
	private static function remove_stale_rows( ObjectRef $ref, string $meta, array $keep ): void {
		$keep    = array_flip( $keep );
		$pattern = '/^' . preg_quote( $meta, '/' ) . '_\d+_/';
		$seen    = array();
		foreach ( ValueStore::keys( $ref, $meta . '_' ) as $key ) {
			$name = ( '_' === $key[0] ) ? substr( $key, 1 ) : $key;
			if ( isset( $seen[ $name ] ) || ! preg_match( $pattern, $name ) || isset( $keep[ $name ] ) ) {
				continue;
			}
			$seen[ $name ] = true;
			ValueStore::delete( $ref, $name );
		}
	}
}
