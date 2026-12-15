<?php
/**
 * Expands clone fields into the fields they reuse.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: takes arrays, returns arrays.
 *
 * - seamless: the cloned fields take the clone's place at the same level (names optionally prefixed).
 * - group:    one group field named after the clone, containing the cloned fields.
 *
 * Copies get composite keys (`{clone key}_{original key}`, as ACF does) so a field cloned into two places never
 * shares a key, and the `_name` reference stored next to each value points at the copy that wrote it.
 * Conditional logic between cloned fields is re-pointed at the copies. Clones inside cloned groups are expanded too;
 * circular references and excessive depth are skipped.
 */
final class CloneResolver {

	public const MAX_DEPTH = 6;

	/**
	 * Expand a group's fields.
	 *
	 * @param array<string,mixed>                      $group     Group with unexpanded fields.
	 * @param array<string,array<string,mixed>>        $groups    All groups keyed by group key (unexpanded).
	 * @return array<string,mixed> The group with clones replaced.
	 */
	public static function expand_group( array $group, array $groups ): array {
		$owners = array();
		foreach ( $groups as $g ) {
			foreach ( $g['fields'] ?? array() as $field ) {
				$owners[ $field['key'] ] = $g['key'];
			}
		}
		$ctx            = array( 'groups' => $groups, 'owners' => $owners );
		$group['fields'] = self::expand_fields( $group['fields'] ?? array(), $ctx, 0, array( $group['key'] => true ) );
		return $group;
	}

	/**
	 * @param array<int,array<string,mixed>> $fields   Fields at one level.
	 * @param array<string,mixed>            $ctx      Lookup tables.
	 * @param int                            $depth    Current depth.
	 * @param array<string,bool>             $visiting Group keys currently being expanded (cycle protection).
	 * @return array<int,array<string,mixed>>
	 */
	private static function expand_fields( array $fields, array $ctx, int $depth, array $visiting ): array {
		$out   = array();
		$names = array();

		foreach ( $fields as $field ) {
			if ( 'clone' !== ( $field['type'] ?? '' ) ) {
				$field = FieldTree::map_lists(
					$field,
					static fn( array $list ) => self::expand_fields( $list, $ctx, $depth, $visiting )
				);
				$names[ $field['name'] ] = true;
				$out[]                   = $field;
				continue;
			}

			$copies = self::copies( $field, $ctx, $depth, $visiting );
			if ( ! $copies ) {
				continue; // Nothing resolvable: the clone disappears rather than breaking the screen.
			}

			if ( 'group' === ( $field['display'] ?? 'seamless' ) ) {
				$out[] = array(
					'key'               => $field['key'],
					'label'             => $field['label'],
					'name'              => $field['name'],
					'type'              => 'group',
					'instructions'      => $field['instructions'] ?? '',
					'required'          => false,
					'wrapper'           => $field['wrapper'] ?? array( 'width' => '', 'class' => '', 'id' => '' ),
					'conditional_logic' => $field['conditional_logic'] ?? array(),
					'layout'            => $field['layout'] ?? 'block',
					'sub_fields'        => self::dedupe( $copies ),
				);
				$names[ $field['name'] ] = true;
				continue;
			}

			foreach ( $copies as $copy ) {
				if ( ! empty( $field['prefix_name'] ) ) {
					$copy['name'] = $field['name'] . '_' . $copy['name'];
				}
				if ( ! empty( $field['prefix_label'] ) ) {
					$copy['label'] = $field['label'] . ' ' . $copy['label'];
				}
				if ( isset( $names[ $copy['name'] ] ) ) {
					continue; // Same name twice at one level would overwrite itself; the first wins.
				}
				$names[ $copy['name'] ] = true;
				$out[]                  = $copy;
			}
		}
		return $out;
	}

	/**
	 * The re-keyed, fully expanded copies a clone field stands for.
	 *
	 * @param array<string,mixed> $clone    Clone field.
	 * @param array<string,mixed> $ctx      Lookup tables.
	 * @param int                 $depth    Depth.
	 * @param array<string,bool>  $visiting Groups being expanded.
	 * @return array<int,array<string,mixed>>
	 */
	private static function copies( array $clone, array $ctx, int $depth, array $visiting ): array {
		if ( $depth >= self::MAX_DEPTH ) {
			return array();
		}
		$sources = array();
		foreach ( $clone['clone'] ?? array() as $target ) {
			if ( isset( $ctx['groups'][ $target ] ) ) {
				if ( isset( $visiting[ $target ] ) ) {
					continue;
				}
				$sources = array_merge(
					$sources,
					self::expand_fields( $ctx['groups'][ $target ]['fields'] ?? array(), $ctx, $depth + 1, $visiting + array( $target => true ) )
				);
			} elseif ( isset( $ctx['owners'][ $target ] ) && ! isset( $visiting[ $ctx['owners'][ $target ] ] ) ) {
				$owner = $ctx['groups'][ $ctx['owners'][ $target ] ];
				foreach ( $owner['fields'] ?? array() as $candidate ) {
					if ( $candidate['key'] === $target ) {
						$sources = array_merge(
							$sources,
							self::expand_fields( array( $candidate ), $ctx, $depth + 1, $visiting + array( $owner['key'] => true ) )
						);
					}
				}
			}
		}
		return self::rekey( $sources, $clone['key'] );
	}

	/**
	 * Give copies composite keys and re-point conditional logic at them.
	 *
	 * @param array<int,array<string,mixed>> $fields     Copies.
	 * @param string                         $clone_key  Key of the clone field.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rekey( array $fields, string $clone_key ): array {
		$map = array();
		foreach ( FieldTree::flatten( $fields ) as $field ) {
			$map[ $field['key'] ] = self::composite( $clone_key, $field['key'] );
		}
		return FieldTree::remap_keys( $fields, $map );
	}

	/**
	 * Composite key for a copied field: the clone's key, an underscore, then the original key as it is. This is the
	 * key ACF gives cloned fields (and writes as their `_name` reference), so values saved by ACF resolve here.
	 */
	public static function composite( string $clone_key, string $key ): string {
		return $clone_key . '_' . $key;
	}

	/**
	 * Drop later fields that repeat an earlier name at the same level.
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<int,array<string,mixed>>
	 */
	private static function dedupe( array $fields ): array {
		$seen = array();
		$out  = array();
		foreach ( $fields as $field ) {
			if ( ! isset( $seen[ $field['name'] ] ) ) {
				$seen[ $field['name'] ] = true;
				$out[]                  = $field;
			}
		}
		return $out;
	}
}
