<?php
/**
 * What a migration run created or changed, so it can be undone.
 *
 * Only plugin-side things are ever recorded (field groups, definitions, plugin options, reference metadata the run
 * added). ACF's own data is never written, so it never appears here.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Storage\Schema;

defined( 'ABSPATH' ) || exit;

final class Ledger {

	public const GROUP_CREATED = 'group_created';
	public const GROUP_UPDATED = 'group_updated';
	public const DEF_CREATED   = 'def_created';
	public const DEF_UPDATED   = 'def_updated';
	public const OPTION_CREATED = 'option_created';
	public const OPTION_UPDATED = 'option_updated';
	public const REF_CREATED   = 'ref_created';

	/**
	 * @param string $object_type "field_group", a definition kind slug, "option", or a meta type (post, user, term, comment).
	 * @param int    $object_id   Post ID of the group / definition, or the object the metadata belongs to.
	 * @param string $meta_key    Option name or meta key (or the identifier for definitions).
	 * @param string $action      One of the constants above.
	 * @param mixed  $payload     What is needed to undo it (previous version, previous value).
	 */
	public static function record( int $run_id, string $object_type, int $object_id, string $meta_key, string $action, $payload = null ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::ledger_table(),
			array(
				'run_id'      => $run_id,
				'object_type' => substr( $object_type, 0, 20 ),
				'object_id'   => max( 0, $object_id ),
				'meta_key'    => substr( $meta_key, 0, 255 ),
				'action'      => substr( $action, 0, 20 ),
				'payload'     => null === $payload ? null : (string) wp_json_encode( $payload ),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Entries of a run, newest first (the order to undo them in).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function entries( int $run_id ): array {
		global $wpdb;
		$table = Schema::ledger_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE run_id = %d ORDER BY id DESC", $run_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map(
			static function ( $row ) {
				$row['id']        = (int) $row['id'];
				$row['object_id'] = (int) $row['object_id'];
				$row['payload']   = null === $row['payload'] ? null : json_decode( (string) $row['payload'], true );
				return $row;
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/** @return array<string,int> action => count */
	public static function summary( int $run_id ): array {
		global $wpdb;
		$table = Schema::ledger_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT action, COUNT(*) AS n FROM `{$table}` WHERE run_id = %d GROUP BY action", $run_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ $row['action'] ] = (int) $row['n'];
		}
		return $out;
	}

	public static function forget( int $run_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::ledger_table(), array( 'run_id' => $run_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
