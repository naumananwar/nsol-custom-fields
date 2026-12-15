<?php
/**
 * Prevents circular clone references.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

final class CloneGuard {

	/**
	 * Check that saving $group would not create a cycle of groups cloning each other.
	 *
	 * @param array<string,mixed>            $group Group about to be saved (normalised).
	 * @param array<int,array<string,mixed>> $all   Groups already stored.
	 * @return string|null Error message, or null when safe.
	 */
	public static function check( array $group, array $all ): ?string {
		$map = array();
		foreach ( $all as $g ) {
			$map[ $g['key'] ] = $g;
		}
		$map[ $group['key'] ] = $group; // The candidate replaces its stored version.

		$owner = array();
		foreach ( $map as $g ) {
			foreach ( $g['fields'] ?? array() as $field ) {
				$owner[ $field['key'] ] = $g['key'];
			}
		}

		$path = array();
		$cycle = self::visit( $group['key'], $map, $owner, $path );
		if ( null === $cycle ) {
			return null;
		}
		$titles = array_map( static fn( $k ) => '"' . ( $map[ $k ]['title'] ?? $k ) . '"', $cycle );
		/* translators: %s: chain of field group titles */
		return sprintf( __( 'This would create a circular clone reference: %s.', 'nsol-custom-fields' ), implode( ' → ', $titles ) );
	}

	/**
	 * Depth first search following clone edges.
	 *
	 * @param string                             $key   Group key.
	 * @param array<string,array<string,mixed>>  $map   Groups by key.
	 * @param array<string,string>               $owner Field key => group key.
	 * @param string[]                           $path  Current path (by reference).
	 * @return string[]|null The cycle (group keys, first == last), or null.
	 */
	private static function visit( string $key, array $map, array $owner, array &$path ): ?array {
		if ( in_array( $key, $path, true ) ) {
			return array_merge( array_slice( $path, (int) array_search( $key, $path, true ) ), array( $key ) );
		}
		if ( ! isset( $map[ $key ] ) ) {
			return null;
		}
		$path[] = $key;
		foreach ( self::targets( $map[ $key ], $map, $owner ) as $next ) {
			$cycle = self::visit( $next, $map, $owner, $path );
			if ( null !== $cycle ) {
				return $cycle;
			}
		}
		array_pop( $path );
		return null;
	}

	/**
	 * Groups a group clones from (directly), whether it clones a whole group or a single field.
	 *
	 * @param array<string,mixed>               $group Group.
	 * @param array<string,array<string,mixed>> $map   Groups by key.
	 * @param array<string,string>              $owner Field key => group key.
	 * @return string[]
	 */
	public static function targets( array $group, array $map, array $owner ): array {
		$out = array();
		foreach ( FieldTree::flatten( $group['fields'] ?? array() ) as $field ) {
			if ( 'clone' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			foreach ( $field['clone'] ?? array() as $target ) {
				if ( isset( $map[ $target ] ) ) {
					$out[] = $target;
				} elseif ( isset( $owner[ $target ] ) ) {
					$out[] = $owner[ $target ];
				}
			}
		}
		return array_values( array_unique( $out ) );
	}
}
