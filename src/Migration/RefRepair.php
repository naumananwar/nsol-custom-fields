<?php
/**
 * Adds the missing `_name` reference row for values that have a definition but lost (or never had) their reference.
 *
 * Opt in, and limited to the fields of this run. It only ever ADDS a row: it never changes a value or an existing
 * reference, and every row it adds is recorded so a rollback can remove exactly those rows.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

defined( 'ABSPATH' ) || exit;

final class RefRepair {

	public const MAX_NAMES = 1500;

	public const STORES = array( 'posts', 'users', 'terms', 'comments' );

	/**
	 * @param array<string,array<string,mixed>> $by_name Top level fields by name.
	 */
	public static function total( string $store, array $by_name ): int {
		global $wpdb;
		if ( ! $by_name ) {
			return 0;
		}
		return (int) $wpdb->get_var( self::sql( $store, array_keys( $by_name ), 0, 0, true ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * @param array<string,array<string,mixed>> $by_name Top level fields by name.
	 * @return array{rows:int,last_id:int,done:bool,repaired:int}
	 */
	public static function batch( string $store, array $by_name, int $after_id, int $limit, int $run_id, bool $dry ): array {
		global $wpdb;
		if ( ! $by_name ) {
			return array( 'rows' => 0, 'last_id' => $after_id, 'done' => true, 'repaired' => 0 );
		}
		$s    = DataScanner::STORES[ $store ];
		$rows = $wpdb->get_results( self::sql( $store, array_keys( $by_name ), $after_id, $limit, false ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$rows = is_array( $rows ) ? $rows : array();
		$last = $after_id;
		$done = 0;
		foreach ( $rows as $row ) {
			$last = max( $last, (int) $row['row_id'] );
			$name = (string) $row['meta_key'];
			if ( ! isset( $by_name[ $name ] ) ) {
				continue;
			}
			$object = (int) $row[ $s['object'] ];
			$key    = (string) $by_name[ $name ]['key'];
			if ( $dry ) {
				++$done;
				continue;
			}
			if ( false !== add_metadata( $s['type'], $object, '_' . $name, $key, true ) ) {
				Ledger::record( $run_id, $s['type'], $object, '_' . $name, Ledger::REF_CREATED, array( 'key' => $key ) );
				++$done;
			}
		}
		return array( 'rows' => count( $rows ), 'last_id' => $last, 'done' => count( $rows ) < $limit, 'repaired' => $done );
	}

	/**
	 * @param string[] $names Field names.
	 */
	private static function sql( string $store, array $names, int $after_id, int $limit, bool $count ): string {
		global $wpdb;
		$s     = DataScanner::STORES[ $store ];
		$table = $wpdb->{$s['table']};
		$names = array_slice( array_values( $names ), 0, self::MAX_NAMES );
		$in    = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		$sel   = $count ? 'COUNT(*)' : "m.{$s['id']} AS row_id, m.{$s['object']}, m.meta_key";
		$sql   = "SELECT {$sel} FROM {$table} m LEFT JOIN {$table} r ON r.{$s['object']} = m.{$s['object']} AND r.meta_key = CONCAT('_', m.meta_key) WHERE m.{$s['id']} > %d AND r.{$s['id']} IS NULL AND m.meta_key IN ({$in})";
		$sql   = $wpdb->prepare( $sql, array_merge( array( $after_id ), $names ) ); // phpcs:ignore WordPress.DB
		return $count ? $sql : $sql . $wpdb->prepare( " ORDER BY m.{$s['id']} ASC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB
	}
}
