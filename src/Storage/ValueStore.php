<?php
/**
 * Reads and writes raw values and their field-key references in native WordPress storage.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Posts, users, terms and comments use the Metadata API; options use wp_options.
 * Every value `name` is accompanied by `_name` holding the field key (see MetaKeyResolver).
 */
final class ValueStore {

	/**
	 * Writes waiting to be flushed for one object (meta types only). While set, update() and delete() for that
	 * object are buffered and exists(), get() and keys() see the pending state.
	 *
	 * @var array{type:string,id:int,set:array<string,mixed>,del:array<string,true>}|null
	 */
	private static ?array $batch = null;

	/** Whether writes to this object can be buffered (posts, users, terms and comments). */
	public static function batchable( ObjectRef $ref ): bool {
		return in_array( $ref->type, array( ObjectRef::POST, ObjectRef::USER, ObjectRef::TERM, ObjectRef::COMMENT ), true ) && $ref->id > 0;
	}

	public static function batching(): bool {
		return null !== self::$batch;
	}

	/**
	 * Run $fn with writes to $ref buffered, then flush them together: new rows in a few multi-row INSERTs, stale rows
	 * with one DELETE, only rows whose value changed are updated. See MetaBatch for what is preserved.
	 *
	 * @param callable():mixed $fn Does the writing.
	 * @return mixed What $fn returns.
	 */
	public static function batched( ObjectRef $ref, callable $fn ) {
		if ( null !== self::$batch || ! self::batchable( $ref ) ) {
			return $fn();
		}
		self::$batch = array( 'type' => $ref->type, 'id' => $ref->id, 'set' => array(), 'del' => array() );
		try {
			return $fn();
		} finally {
			$batch       = self::$batch;
			self::$batch = null;
			self::flush( $batch );
		}
	}

	/** Whether the open batch is for this object. */
	private static function in_batch( ObjectRef $ref ): bool {
		return null !== self::$batch && self::$batch['type'] === $ref->type && self::$batch['id'] === $ref->id;
	}

	/**
	 * @param array{type:string,id:int,set:array<string,mixed>,del:array<string,true>} $batch Pending writes.
	 */
	private static function flush( array $batch ): void {
		$type     = $batch['type'];
		$id       = $batch['id'];
		$existing = get_metadata( $type, $id );
		$existing = is_array( $existing ) ? $existing : array();

		$to_delete = array_keys( array_filter( $batch['del'], static fn( $_, $key ) => isset( $existing[ $key ] ), ARRAY_FILTER_USE_BOTH ) );
		$to_insert = array();
		foreach ( $batch['set'] as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $existing[ $key ] ) ) {
				$to_insert[ $key ] = $value;
				continue;
			}
			// Same as stored: nothing to do. Different: the ordinary update (hooks, filters, every row of the key).
			if ( (string) maybe_serialize( $existing[ $key ][0] ?? '' ) !== (string) maybe_serialize( $value ) || count( $existing[ $key ] ) > 1 ) {
				update_metadata( $type, $id, $key, wp_slash( $value ) );
			}
		}
		MetaBatch::delete_many( $type, $id, $to_delete );
		MetaBatch::insert_many( $type, $id, $to_insert );
	}

	/**
	 * Whether a value exists.
	 */
	public static function exists( ObjectRef $ref, string $name ): bool {
		if ( ObjectRef::BLOCK === $ref->type ) {
			return MemoryBag::has( $ref, $name );
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			return false !== get_option( MetaKeyResolver::option_name( $name ), false );
		}
		if ( self::in_batch( $ref ) ) {
			if ( isset( self::$batch['del'][ $name ] ) ) {
				return false;
			}
			if ( array_key_exists( $name, self::$batch['set'] ) ) {
				return true;
			}
		}
		return metadata_exists( $ref->type, $ref->id, $name );
	}

	/**
	 * Raw stored value, or null when nothing is stored.
	 *
	 * @return mixed
	 */
	public static function get( ObjectRef $ref, string $name ) {
		if ( ObjectRef::BLOCK === $ref->type ) {
			return MemoryBag::get( $ref, $name );
		}
		if ( ! self::exists( $ref, $name ) ) {
			return null;
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			return get_option( MetaKeyResolver::option_name( $name ) );
		}
		if ( self::in_batch( $ref ) && array_key_exists( $name, self::$batch['set'] ) ) {
			return self::$batch['set'][ $name ];
		}
		return get_metadata( $ref->type, $ref->id, $name, true );
	}

	/**
	 * The field key stored next to a value, or null.
	 */
	public static function get_reference( ObjectRef $ref, string $name ): ?string {
		$stored = self::get( $ref, MetaKeyResolver::reference_key( $name ) );
		return is_string( $stored ) && MetaKeyResolver::is_valid_key( $stored ) ? $stored : null;
	}

	/**
	 * Write a value and, when a field key is given, its reference.
	 *
	 * @param mixed       $value     Value to store.
	 * @param string|null $field_key Field key for the reference.
	 */
	public static function update( ObjectRef $ref, string $name, $value, ?string $field_key = null ): bool {
		if ( ObjectRef::BLOCK === $ref->type ) {
			MemoryBag::set( $ref, $name, $value );
			if ( null !== $field_key ) {
				MemoryBag::set( $ref, MetaKeyResolver::reference_key( $name ), $field_key );
			}
			return true;
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			update_option( MetaKeyResolver::option_name( $name ), $value, false );
			if ( null !== $field_key ) {
				update_option( MetaKeyResolver::option_name( MetaKeyResolver::reference_key( $name ) ), $field_key, false );
			}
			return true;
		}

		if ( self::in_batch( $ref ) ) {
			self::$batch['set'][ $name ] = $value;
			unset( self::$batch['del'][ $name ] );
			if ( null !== $field_key ) {
				$reference = MetaKeyResolver::reference_key( $name );
				self::$batch['set'][ $reference ] = $field_key;
				unset( self::$batch['del'][ $reference ] );
			}
			return true;
		}

		// The Metadata API unslashes its input, so slash first to store the value exactly as given.
		$old = metadata_exists( $ref->type, $ref->id, $name ) ? get_metadata( $ref->type, $ref->id, $name, true ) : null;
		$ok  = update_metadata( $ref->type, $ref->id, $name, wp_slash( $value ) );
		if ( null !== $field_key ) {
			update_metadata( $ref->type, $ref->id, MetaKeyResolver::reference_key( $name ), wp_slash( $field_key ) );
		}
		// update_metadata returns false when nothing changed; that still counts as success.
		return $ok || $old === $value || metadata_exists( $ref->type, $ref->id, $name );
	}

	/**
	 * Remove a value and its reference.
	 */
	public static function delete( ObjectRef $ref, string $name ): bool {
		if ( ObjectRef::BLOCK === $ref->type ) {
			$had = MemoryBag::has( $ref, $name );
			MemoryBag::remove( $ref, $name );
			MemoryBag::remove( $ref, MetaKeyResolver::reference_key( $name ) );
			return $had;
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			$a = delete_option( MetaKeyResolver::option_name( $name ) );
			delete_option( MetaKeyResolver::option_name( MetaKeyResolver::reference_key( $name ) ) );
			return $a;
		}
		if ( self::in_batch( $ref ) ) {
			$had       = self::exists( $ref, $name );
			$reference = MetaKeyResolver::reference_key( $name );
			foreach ( array( $name, $reference ) as $key ) {
				self::$batch['del'][ $key ] = true;
				unset( self::$batch['set'][ $key ] );
			}
			return $had;
		}
		$a = delete_metadata( $ref->type, $ref->id, $name );
		delete_metadata( $ref->type, $ref->id, MetaKeyResolver::reference_key( $name ) );
		return $a;
	}

	/**
	 * Names of stored values that start with a prefix (used to clean up rows of repeaters and flexible content).
	 * Reference keys (`_name`) are included so they can be removed together with their values.
	 *
	 * @return string[]
	 */
	public static function keys( ObjectRef $ref, string $prefix ): array {
		$out = array();
		if ( ObjectRef::BLOCK === $ref->type ) {
			foreach ( array_keys( MemoryBag::all( $ref ) ) as $key ) {
				if ( 0 === strpos( (string) $key, $prefix ) || 0 === strpos( (string) $key, '_' . $prefix ) ) {
					$out[] = (string) $key;
				}
			}
			return $out;
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			global $wpdb;
			$like = MetaKeyResolver::OPTION_PREFIX . $prefix;
			$like2 = MetaKeyResolver::OPTION_PREFIX . '_' . $prefix;
			$rows = $wpdb->get_col(
				$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s LIMIT 20000", $wpdb->esc_like( $like ) . '%', $wpdb->esc_like( $like2 ) . '%' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
			);
			foreach ( $rows as $option_name ) {
				$out[] = substr( $option_name, strlen( MetaKeyResolver::OPTION_PREFIX ) );
			}
			return $out;
		}
		$all  = get_metadata( $ref->type, $ref->id );
		$keys = is_array( $all ) ? array_keys( $all ) : array();
		if ( self::in_batch( $ref ) ) {
			$keys = array_diff( array_merge( $keys, array_keys( self::$batch['set'] ) ), array_keys( self::$batch['del'] ) );
		}
		foreach ( $keys as $meta_key ) {
			$meta_key = (string) $meta_key;
			if ( 0 === strpos( $meta_key, $prefix ) || 0 === strpos( $meta_key, '_' . $prefix ) ) {
				$out[] = $meta_key;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * All name => field key references stored on an object.
	 *
	 * @return array<string,string>
	 */
	public static function references( ObjectRef $ref ): array {
		$out = array();
		if ( ObjectRef::BLOCK === $ref->type ) {
			foreach ( MemoryBag::all( $ref ) as $meta_key => $value ) {
				if ( MetaKeyResolver::is_reference_key( (string) $meta_key ) && is_string( $value ) && MetaKeyResolver::is_valid_key( $value ) ) {
					$out[ substr( (string) $meta_key, 1 ) ] = $value;
				}
			}
			return $out;
		}
		if ( ObjectRef::OPTION === $ref->type ) {
			global $wpdb;
			$prefix = MetaKeyResolver::option_name( '_' );
			$rows   = $wpdb->get_results(
				$wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 5000", $wpdb->esc_like( $prefix ) . '%' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
				ARRAY_A
			);
			foreach ( $rows as $row ) {
				$name = substr( $row['option_name'], strlen( $prefix ) );
				if ( '' !== $name && is_string( $row['option_value'] ) && MetaKeyResolver::is_valid_key( $row['option_value'] ) ) {
					$out[ $name ] = $row['option_value'];
				}
			}
			return $out;
		}

		$all = get_metadata( $ref->type, $ref->id );
		foreach ( is_array( $all ) ? $all : array() as $meta_key => $values ) {
			if ( ! MetaKeyResolver::is_reference_key( (string) $meta_key ) ) {
				continue;
			}
			$candidate = maybe_unserialize( $values[0] ?? '' );
			if ( is_string( $candidate ) && MetaKeyResolver::is_valid_key( $candidate ) ) {
				$out[ substr( (string) $meta_key, 1 ) ] = $candidate;
			}
		}
		return $out;
	}
}
