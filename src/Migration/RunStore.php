<?php
/**
 * Migration runs: one row per run in {prefix}nsol_cf_migration_runs.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Storage\Schema;

defined( 'ABSPATH' ) || exit;

final class RunStore {

	public const PENDING     = 'pending';
	public const RUNNING     = 'running';
	public const COMPLETE    = 'complete';
	public const FAILED      = 'failed';
	public const CANCELLED   = 'cancelled';
	public const ROLLED_BACK = 'rolled_back';

	/** Statuses that can still be continued. */
	public const RESUMABLE = array( self::PENDING, self::RUNNING, self::FAILED );

	/**
	 * Create a run.
	 *
	 * @param array<string,mixed> $options Options, including the normalised bundle ("bundle") and plan.
	 */
	public static function create( string $source, string $mode, array $options ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::runs_table(),
			array(
				'source'       => substr( $source, 0, 32 ),
				'mode'         => 'dry' === $mode ? 'dry' : 'live',
				'status'       => self::PENDING,
				'options'      => (string) wp_json_encode( $options ),
				'cursor_state' => (string) wp_json_encode( array( 'phase' => 0, 'offset' => 0, 'last_id' => 0 ) ),
				'counts'       => (string) wp_json_encode( array() ),
				'report'       => '',
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @return array<string,mixed>|null Decoded run, or null.
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = Schema::runs_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Newest first, without the heavy options and report columns.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function history( int $limit = 50 ): array {
		global $wpdb;
		$table = Schema::runs_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, mode, status, counts, created_at, updated_at FROM `{$table}` ORDER BY id DESC LIMIT %d", max( 1, min( 200, $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map(
			static fn( $row ) => array(
				'id'         => (int) $row['id'],
				'source'     => $row['source'],
				'mode'       => $row['mode'],
				'status'     => $row['status'],
				'counts'     => json_decode( (string) $row['counts'], true ) ?: array(),
				'created_at' => $row['created_at'],
				'updated_at' => $row['updated_at'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Change columns of a run. Arrays are stored as JSON.
	 *
	 * @param array<string,mixed> $changes status, options, cursor_state, counts, report.
	 */
	public static function update( int $id, array $changes ): void {
		global $wpdb;
		$data = array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		foreach ( array( 'status', 'mode', 'source' ) as $col ) {
			if ( isset( $changes[ $col ] ) ) {
				$data[ $col ] = (string) $changes[ $col ];
			}
		}
		foreach ( array( 'options', 'cursor_state', 'counts', 'report' ) as $col ) {
			if ( array_key_exists( $col, $changes ) ) {
				$data[ $col ] = (string) wp_json_encode( $changes[ $col ] );
			}
		}
		$wpdb->update( Schema::runs_table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::runs_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Ledger::forget( $id );
	}

	/**
	 * @param array<string,mixed> $row Raw row.
	 * @return array<string,mixed>
	 */
	private static function decode( array $row ): array {
		return array(
			'id'           => (int) $row['id'],
			'source'       => $row['source'],
			'mode'         => $row['mode'],
			'status'       => $row['status'],
			'options'      => json_decode( (string) $row['options'], true ) ?: array(),
			'cursor_state' => json_decode( (string) $row['cursor_state'], true ) ?: array(),
			'counts'       => json_decode( (string) $row['counts'], true ) ?: array(),
			'report'       => json_decode( (string) $row['report'], true ) ?: array(),
			'created_at'   => $row['created_at'],
			'updated_at'   => $row['updated_at'],
		);
	}
}
