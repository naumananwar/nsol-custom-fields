<?php
/**
 * The field keys a migration recognises: those already defined here plus those about to be (or just) imported.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class KnownKeys {

	/** @var array<string,array<string,mixed>> field key => definition (from the plan) */
	private array $planned = array();

	/** @var string[] keys of clone fields, to recognise the composite keys ACF gives cloned fields */
	private array $clone_keys = array();

	/**
	 * @param array<string,array<int,array<string,mixed>>> $plan Plan items by list; items with a usable action contribute their mapped fields.
	 */
	public function __construct( array $plan = array() ) {
		foreach ( $plan as $items ) {
			foreach ( $items as $item ) {
				if ( 'group' !== ( $item['kind'] ?? '' ) || empty( $item['raw']['fields'] ) || ! in_array( $item['action'] ?? '', array( 'create', 'update', 'duplicate', 'skip' ), true ) ) {
					continue;
				}
				// A skipped group already exists in the stored definitions; a duplicate has new keys, so the original
				// keys stay recognised only through the stored group.
				if ( 'duplicate' === $item['action'] ) {
					continue;
				}
				foreach ( FieldTree::flatten( $item['raw']['fields'] ) as $field ) {
					$this->planned[ $field['key'] ] = $field;
					if ( 'clone' === $field['type'] ) {
						$this->clone_keys[] = $field['key'];
					}
				}
			}
		}
	}

	/**
	 * The definition of a key, or null when it is not recognised.
	 *
	 * @return array<string,mixed>|null
	 */
	public function field( string $key ): ?array {
		if ( isset( $this->planned[ $key ] ) ) {
			return $this->planned[ $key ];
		}
		$stored = Registry::field_by_key( $key );
		if ( null !== $stored ) {
			return $stored;
		}
		// Composite key of a cloned field: {clone key}_{original key}, which is what ACF writes as the reference.
		foreach ( $this->clone_keys as $clone ) {
			if ( 0 === strpos( $key, $clone . '_' ) ) {
				$original = substr( $key, strlen( $clone ) + 1 );
				if ( isset( $this->planned[ $original ] ) || null !== Registry::field_by_key( $original ) ) {
					return $this->planned[ $original ] ?? Registry::field_by_key( $original );
				}
			}
		}
		return null;
	}

	public function has( string $key ): bool {
		return null !== $this->field( $key );
	}

	/**
	 * Top level fields in scope (planned ones) keyed by name, for the steps that act on imported fields only.
	 * A name used by two different fields is left out: it cannot be told apart.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $plan Plan.
	 * @return array<string,array<string,mixed>> name => field
	 */
	public static function top_level_by_name( array $plan ): array {
		$by_name = array();
		$dupes   = array();
		foreach ( $plan as $items ) {
			foreach ( $items as $item ) {
				if ( 'group' !== ( $item['kind'] ?? '' ) || empty( $item['raw']['fields'] ) || ! in_array( $item['action'] ?? '', array( 'create', 'update' ), true ) ) {
					continue;
				}
				foreach ( $item['raw']['fields'] as $field ) {
					if ( isset( $by_name[ $field['name'] ] ) && $by_name[ $field['name'] ]['key'] !== $field['key'] ) {
						$dupes[ $field['name'] ] = true;
					}
					$by_name[ $field['name'] ] = $field;
				}
			}
		}
		return array_diff_key( $by_name, $dupes );
	}
}
