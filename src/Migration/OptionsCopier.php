<?php
/**
 * Copies ACF options page values (wp_options rows `options_{name}` and their `_options_{name}` references) to this
 * plugin's own options (`nsol_opt_{name}`), understanding repeaters, flexible content and groups: a field's rows are
 * found through their reference rows, so a field named "title" never takes the values of "title_colour".
 *
 * ACF's own rows are only read. Every row written here is recorded in the ledger.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

final class OptionsCopier {

	/** ACF's options values live under this prefix (the default "options" post ID). */
	public const ACF_PREFIX = 'options_';

	/**
	 * Option names (without ACF's prefix) that belong to a field, with the field key each one points at.
	 *
	 * @param array<string,mixed> $field Top level field definition.
	 * @return array<string,string> name => reference key
	 */
	public static function rows_of( array $field ): array {
		global $wpdb;
		$tree_keys = array( $field['key'] => true );
		foreach ( FieldTree::flatten( array( $field ) ) as $f ) {
			$tree_keys[ $f['key'] ] = true;
		}
		$name = (string) $field['name'];
		$like = $wpdb->esc_like( '_' . self::ACF_PREFIX . $name ) . '%';
		$refs = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( is_array( $refs ) ? $refs : array() as $row ) {
			$option = substr( $row['option_name'], strlen( '_' . self::ACF_PREFIX ) );
			if ( $option !== $name && 0 !== strpos( $option, $name . '_' ) ) {
				continue; // A different field whose name merely starts with this one.
			}
			$key = (string) $row['option_value'];
			if ( isset( $tree_keys[ $key ] ) || self::composite_in_tree( $key, $tree_keys ) ) {
				$out[ $option ] = $key;
			}
		}
		return $out;
	}

	/**
	 * Copy one field's values.
	 *
	 * @param array<string,mixed> $field    Top level field definition.
	 * @param string              $conflict skip, update or duplicate (a value cannot be duplicated: it is skipped).
	 * @param bool                $dry      True: count only.
	 * @return array{status:string,copied:int,skipped:int,rows:int}
	 */
	public static function copy_field( array $field, string $conflict, int $run_id, bool $dry ): array {
		$rows = self::rows_of( $field );
		if ( ! $rows ) {
			return array( 'status' => 'none', 'copied' => 0, 'skipped' => 0, 'rows' => 0 );
		}
		// The top level value decides the conflict for the whole field: its rows are copied or left together.
		$top_dest = MetaKeyResolver::option_name( $field['name'] );
		$exists   = false !== get_option( $top_dest, false );
		if ( $exists && 'update' !== $conflict ) {
			return array( 'status' => 'skipped', 'copied' => 0, 'skipped' => count( $rows ), 'rows' => count( $rows ) );
		}
		if ( $dry ) {
			return array( 'status' => 'would_copy', 'copied' => count( $rows ), 'skipped' => 0, 'rows' => count( $rows ) );
		}
		$copied = 0;
		foreach ( $rows as $name => $key ) {
			$value = get_option( self::ACF_PREFIX . $name, null );
			if ( null === $value ) {
				continue; // The reference exists but the value row does not: nothing to copy.
			}
			self::write( MetaKeyResolver::option_name( $name ), $value, $run_id );
			self::write( MetaKeyResolver::option_name( MetaKeyResolver::reference_key( $name ) ), $key, $run_id );
			++$copied;
		}
		return array( 'status' => $exists ? 'updated' : 'copied', 'copied' => $copied, 'skipped' => count( $rows ) - $copied, 'rows' => count( $rows ) );
	}

	/**
	 * Write one option and record how to undo it.
	 *
	 * @param mixed $value Value.
	 */
	private static function write( string $option, $value, int $run_id ): void {
		$old = get_option( $option, null );
		if ( null === $old ) {
			update_option( $option, $value, false );
			Ledger::record( $run_id, 'option', 0, $option, Ledger::OPTION_CREATED );
		} elseif ( $old !== $value ) {
			update_option( $option, $value, false );
			Ledger::record( $run_id, 'option', 0, $option, Ledger::OPTION_UPDATED, array( 'old' => $old ) );
		}
	}

	/**
	 * @param array<string,true> $tree_keys Keys of the field and its descendants.
	 */
	private static function composite_in_tree( string $key, array $tree_keys ): bool {
		foreach ( $tree_keys as $clone => $_ ) {
			if ( 0 === strpos( $key, $clone . '_' ) ) {
				return true;
			}
		}
		return false;
	}
}
