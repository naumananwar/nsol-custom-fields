<?php
/**
 * Custom database tables (migration history and rollback ledger).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Two tables only; everything else uses native WordPress storage.
 *
 * {prefix}nsol_cf_migration_runs   one row per migration run: source, mode, status, resume cursor, counts, report.
 * {prefix}nsol_cf_migration_ledger one row per object the migration created or changed, used for rollback; `payload`
 *                                  holds what is needed to undo it (the previous version of a changed definition or option).
 */
final class Schema {

	public const DB_VERSION        = '2';
	public const DB_VERSION_OPTION = 'nsol_cf_db_version';

	public static function runs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsol_cf_migration_runs';
	}

	public static function ledger_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsol_cf_migration_ledger';
	}

	/**
	 * Names of all plugin tables for the current site.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return array( self::runs_table(), self::ledger_table() );
	}

	/**
	 * Create or update the tables for the current site.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$runs    = self::runs_table();
		$ledger  = self::ledger_table();

		dbDelta(
			"CREATE TABLE {$runs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(32) NOT NULL DEFAULT '',
				mode varchar(16) NOT NULL DEFAULT 'live',
				status varchar(20) NOT NULL DEFAULT 'pending',
				options longtext NULL,
				cursor_state longtext NULL,
				counts longtext NULL,
				report longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$ledger} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				run_id bigint(20) unsigned NOT NULL,
				object_type varchar(20) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				meta_key varchar(255) NOT NULL DEFAULT '',
				action varchar(20) NOT NULL DEFAULT '',
				payload longtext NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY run_id (run_id)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Whether the stored schema is older than this code expects.
	 */
	public static function needs_upgrade(): bool {
		return get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION;
	}

	/**
	 * Drop the tables for the current site (uninstall only).
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are built from $wpdb->prefix.
		}
		delete_option( self::DB_VERSION_OPTION );
	}
}
