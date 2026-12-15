<?php
/**
 * Writes many meta rows for one object in a few statements instead of two queries per row.
 *
 * A repeater with 300 rows of 4 values is about 2,400 meta rows plus as many reference rows. Through
 * `update_metadata()` that is two queries per row (look for the row, then insert it). Here the new rows go in with
 * multi-row INSERTs and stale rows come out with one DELETE per chunk.
 *
 * It does what WordPress does for every row, so other plugins see nothing different: the values are unslashed and
 * run through `sanitize_meta()`, `add_{type}_meta` / `added_{type}_meta` and `delete_{type}_meta` /
 * `deleted_{type}_meta` fire for every row with the same arguments, the legacy post meta actions fire for posts, and
 * the meta cache is cleared. When anything could make a bulk write behave differently (a plugin short-circuits the
 * `add_{type}_metadata` / `delete_{type}_metadata` filters, too few rows to matter, or `nsol/bulk_meta_writes`
 * returns false) the rows are written one at a time with core's own functions.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

final class MetaBatch {

	/** Fewer rows than this are written the ordinary way (a bulk statement would not pay off). */
	public const MIN_ROWS = 30;

	/** Rows per statement (keeps statements well under max_allowed_packet). */
	public const CHUNK = 400;

	/**
	 * Whether the bulk path may be used for this meta type and number of rows.
	 */
	public static function use_bulk( string $type, string $kind, int $rows ): bool {
		if ( $rows < self::MIN_ROWS ) {
			return false;
		}
		// A plugin that answers the "add" / "delete" filter replaces the write itself; honour that row by row.
		if ( has_filter( "{$kind}_{$type}_metadata" ) ) {
			return false;
		}
		/**
		 * Allow or forbid writing many meta rows in one statement. Default true.
		 *
		 * @param bool   $allow Whether bulk writes are allowed.
		 * @param string $type  Meta type: post, user, term or comment.
		 */
		return (bool) apply_filters( 'nsol/bulk_meta_writes', true, $type );
	}

	/**
	 * Insert rows that are known not to exist yet.
	 *
	 * @param array<string,mixed> $rows meta key => value (as given by the caller, not slashed).
	 * @return int Rows written.
	 */
	public static function insert_many( string $type, int $object_id, array $rows ): int {
		global $wpdb;
		if ( ! $rows ) {
			return 0;
		}
		$table = _get_meta_table( $type );
		if ( ! $table || $object_id <= 0 ) {
			return 0;
		}
		if ( ! self::use_bulk( $type, 'add', count( $rows ) ) ) {
			$n = 0;
			foreach ( $rows as $key => $value ) {
				if ( false !== add_metadata( $type, $object_id, (string) $key, wp_slash( $value ) ) ) {
					++$n;
				}
			}
			return $n;
		}

		$column  = sanitize_key( $type . '_id' );
		$subtype = get_object_subtype( $type, $object_id );
		$prepared = array();
		foreach ( $rows as $key => $value ) {
			$key   = (string) $key;
			$value = sanitize_meta( $key, $value, $type, $subtype );
			$prepared[ $key ] = $value;
			/** This action is documented in wp-includes/meta.php */
			do_action( "add_{$type}_meta", $object_id, $key, $value );
		}

		$written = 0;
		foreach ( array_chunk( $prepared, self::CHUNK, true ) as $chunk ) {
			$placeholders = array();
			$args         = array();
			foreach ( $chunk as $key => $value ) {
				$placeholders[] = '(%d, %s, %s)';
				$args[]         = $object_id;
				$args[]         = (string) $key;
				$args[]         = (string) maybe_serialize( $value );
			}
			$sql = "INSERT INTO `{$table}` (`{$column}`, `meta_key`, `meta_value`) VALUES " . implode( ', ', $placeholders );
			$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- table and column come from core; values are prepared.
			$first = (int) $wpdb->insert_id;
			if ( $first <= 0 ) {
				continue;
			}
			// The ids WordPress would have returned for each row, so the "added" action carries them.
			$id_column = 'user' === $type ? 'umeta_id' : 'meta_id';
			$keys      = array_map( 'strval', array_keys( $chunk ) );
			$in        = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			$found     = $wpdb->get_results( $wpdb->prepare( "SELECT `{$id_column}` AS id, `meta_key` FROM `{$table}` WHERE `{$column}` = %d AND `{$id_column}` >= %d AND `meta_key` IN ({$in})", array_merge( array( $object_id, $first ), $keys ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$ids       = array();
			foreach ( is_array( $found ) ? $found : array() as $row ) {
				$ids[ $row['meta_key'] ] = (int) $row['id'];
			}
			wp_cache_delete( $object_id, $type . '_meta' );
			foreach ( $chunk as $key => $value ) {
				++$written;
				/** This action is documented in wp-includes/meta.php */
				do_action( "added_{$type}_meta", $ids[ (string) $key ] ?? 0, $object_id, (string) $key, $value );
			}
		}
		return $written;
	}

	/**
	 * Delete rows (every row of each key) for one object.
	 *
	 * @param string[] $keys Meta keys.
	 * @return int Keys deleted.
	 */
	public static function delete_many( string $type, int $object_id, array $keys ): int {
		global $wpdb;
		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );
		if ( ! $keys ) {
			return 0;
		}
		$table = _get_meta_table( $type );
		if ( ! $table || $object_id <= 0 ) {
			return 0;
		}
		if ( ! self::use_bulk( $type, 'delete', count( $keys ) ) ) {
			$n = 0;
			foreach ( $keys as $key ) {
				if ( delete_metadata( $type, $object_id, $key ) ) {
					++$n;
				}
			}
			return $n;
		}

		$column    = sanitize_key( $type . '_id' );
		$id_column = 'user' === $type ? 'umeta_id' : 'meta_id';
		$deleted   = 0;
		foreach ( array_chunk( $keys, self::CHUNK ) as $chunk ) {
			$in   = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `{$id_column}` AS id, `meta_key` FROM `{$table}` WHERE `{$column}` = %d AND `meta_key` IN ({$in})", array_merge( array( $object_id ), $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$by_key = array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$by_key[ $row['meta_key'] ][] = (int) $row['id'];
			}
			if ( ! $by_key ) {
				continue;
			}
			foreach ( $by_key as $key => $ids ) {
				/** This action is documented in wp-includes/meta.php */
				do_action( "delete_{$type}_meta", $ids, $object_id, $key, '' );
				if ( 'post' === $type ) {
					/** This action is documented in wp-includes/meta.php */
					do_action( 'delete_postmeta', $ids );
				}
			}
			$all_ids = array_merge( ...array_values( $by_key ) );
			$wpdb->query( "DELETE FROM `{$table}` WHERE `{$id_column}` IN (" . implode( ',', array_map( 'intval', $all_ids ) ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- ids are integers.
			wp_cache_delete_multiple( array( $object_id ), $type . '_meta' );
			foreach ( $by_key as $key => $ids ) {
				++$deleted;
				/** This action is documented in wp-includes/meta.php */
				do_action( "deleted_{$type}_meta", $ids, $object_id, $key, '' );
				if ( 'post' === $type ) {
					/** This action is documented in wp-includes/meta.php */
					do_action( 'deleted_postmeta', $ids );
				}
			}
		}
		return $deleted;
	}
}
