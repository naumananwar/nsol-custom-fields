<?php
/**
 * Reads existing ACF data (read only), in batches: which stored values have a definition, and whether what they
 * point at still exists.
 *
 * ACF stores a value as `name` and describes it with `_name` = the field key, in post, user, term and comment meta
 * and in wp_options. Because this plugin stores values the same way, nothing needs converting: this class checks that
 * the definitions now cover the data and that the data is sound.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

defined( 'ABSPATH' ) || exit;

final class DataScanner {

	/** store => table, id column, object column, WordPress meta type. */
	public const STORES = array(
		'posts'    => array( 'table' => 'postmeta', 'id' => 'meta_id', 'object' => 'post_id', 'type' => 'post' ),
		'users'    => array( 'table' => 'usermeta', 'id' => 'umeta_id', 'object' => 'user_id', 'type' => 'user' ),
		'terms'    => array( 'table' => 'termmeta', 'id' => 'meta_id', 'object' => 'term_id', 'type' => 'term' ),
		'comments' => array( 'table' => 'commentmeta', 'id' => 'meta_id', 'object' => 'comment_id', 'type' => 'comment' ),
		'options'  => array( 'table' => 'options', 'id' => 'option_id', 'object' => '', 'type' => 'option' ),
	);

	/** Most examples of a problem kept in the report. */
	public const SAMPLE_LIMIT = 25;

	/**
	 * Number of reference rows in a store (the progress total).
	 */
	public static function total( string $store ): int {
		global $wpdb;
		return (int) $wpdb->get_var( self::query( $store, 0, 0, true ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Number of different objects that have ACF data (distinct posts, users, terms or comments; 1 or 0 for options).
	 */
	public static function objects_with_data( string $store ): int {
		global $wpdb;
		$s = self::STORES[ $store ];
		if ( 'options' === $store ) {
			return self::total( 'options' ) > 0 ? 1 : 0;
		}
		return (int) $wpdb->get_var( str_replace( 'COUNT(*)', 'COUNT(DISTINCT ' . $s['object'] . ')', self::query( $store, 0, 0, true ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Scan the next batch.
	 *
	 * @param array<string,mixed> $acc Totals so far (same shape as the return value's `acc`).
	 * @return array{rows:int,last_id:int,done:bool,acc:array<string,mixed>}
	 */
	public static function batch( string $store, int $after_id, int $limit, KnownKeys $known, array $acc = array() ): array {
		global $wpdb;
		$s    = self::STORES[ $store ];
		$rows = $wpdb->get_results( self::query( $store, $after_id, $limit, false ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$rows = is_array( $rows ) ? $rows : array();
		$acc  = $acc + array( 'refs' => 0, 'recognized' => 0, 'unrecognized' => 0, 'unknown_keys' => array(), 'warnings' => array(), 'warning_count' => 0 );

		$by_object = array();
		foreach ( $rows as $row ) {
			if ( 1 === preg_match( '/^field_[A-Za-z0-9_]+$/', (string) $row['ref_value'] ) && 'options' !== $store ) {
				$by_object[ (int) $row[ $s['object'] ] ][] = $row;
			}
		}
		if ( 'options' !== $store && $by_object ) {
			update_meta_cache( $s['type'], array_keys( $by_object ) ); // One query for the whole batch instead of one per value.
		}

		$last = $after_id;
		foreach ( $rows as $row ) {
			$last = max( $last, (int) $row['row_id'] );
			$key  = (string) $row['ref_value'];
			if ( 1 !== preg_match( '/^field_[A-Za-z0-9_]+$/', $key ) ) {
				continue;
			}
			++$acc['refs'];
			$field = $known->field( $key );
			if ( null === $field ) {
				++$acc['unrecognized'];
				if ( isset( $acc['unknown_keys'][ $key ] ) || count( $acc['unknown_keys'] ) < self::SAMPLE_LIMIT ) {
					$acc['unknown_keys'][ $key ] = ( $acc['unknown_keys'][ $key ] ?? 0 ) + 1;
				}
				continue;
			}
			++$acc['recognized'];
			$name    = 'options' === $store ? substr( (string) $row['ref_name'], strlen( '_' . OptionsCopier::ACF_PREFIX ) ) : substr( (string) $row['ref_name'], 1 );
			$problem = self::check( $store, (int) ( $row[ $s['object'] ] ?? 0 ), $name, $field );
			if ( null !== $problem ) {
				++$acc['warning_count'];
				if ( count( $acc['warnings'] ) < self::SAMPLE_LIMIT ) {
					$acc['warnings'][] = array( 'store' => $store, 'object' => (int) ( $row[ $s['object'] ] ?? 0 ), 'field' => $name, 'problem' => $problem );
				}
			}
		}
		return array( 'rows' => count( $rows ), 'last_id' => $last, 'done' => count( $rows ) < $limit, 'acc' => $acc );
	}

	/**
	 * SQL for the reference rows of a store: single-underscore keys whose value looks like a field key.
	 */
	private static function query( string $store, int $after_id, int $limit, bool $count ): string {
		global $wpdb;
		$s     = self::STORES[ $store ];
		$value = $wpdb->esc_like( 'field_' ) . '%';
		if ( 'options' === $store ) {
			$sel = $count ? 'COUNT(*)' : 'option_id AS row_id, option_name AS ref_name, option_value AS ref_value';
			$sql = $wpdb->prepare( "SELECT {$sel} FROM {$wpdb->options} WHERE option_id > %d AND option_name LIKE %s AND option_value LIKE %s", $after_id, $wpdb->esc_like( '_' . OptionsCopier::ACF_PREFIX ) . '%', $value ); // phpcs:ignore WordPress.DB
			return $count ? $sql : $sql . $wpdb->prepare( ' ORDER BY option_id ASC LIMIT %d', $limit );
		}
		$table = $wpdb->{$s['table']};
		$sel   = $count ? 'COUNT(*)' : "{$s['id']} AS row_id, {$s['object']}, meta_key AS ref_name, meta_value AS ref_value";
		$sql   = $wpdb->prepare( "SELECT {$sel} FROM {$table} WHERE {$s['id']} > %d AND meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_value LIKE %s", $after_id, $wpdb->esc_like( '_' ) . '%', $wpdb->esc_like( '__' ) . '%', $value ); // phpcs:ignore WordPress.DB
		return $count ? $sql : $sql . $wpdb->prepare( " ORDER BY {$s['id']} ASC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Whether the stored value of a recognised field points at things that exist. Returns a description of the
	 * problem, or null.
	 *
	 * @param array<string,mixed> $field Definition.
	 */
	private static function check( string $store, int $object_id, string $name, array $field ): ?string {
		$type = (string) ( $field['type'] ?? '' );
		if ( ! in_array( $type, array( 'image', 'file', 'gallery', 'relationship', 'post_object', 'page_link', 'user', 'taxonomy', 'flexible_content', 'repeater' ), true ) ) {
			return null;
		}
		$value = 'options' === $store ? get_option( OptionsCopier::ACF_PREFIX . $name, null ) : get_metadata( self::STORES[ $store ]['type'], $object_id, $name, true );
		if ( null === $value || '' === $value || false === $value ) {
			return null;
		}
		$ids = static fn( $v ): array => array_values( array_filter( array_map( 'intval', array_filter( is_array( $v ) ? $v : array( $v ), static fn( $x ) => is_scalar( $x ) && ctype_digit( (string) $x ) ) ) ) );

		switch ( $type ) {
			case 'image':
			case 'file':
			case 'gallery':
				foreach ( $ids( $value ) as $id ) {
					if ( 'attachment' !== get_post_type( $id ) ) {
						return sprintf( 'The attachment %d no longer exists.', $id );
					}
				}
				return null;
			case 'relationship':
			case 'post_object':
			case 'page_link':
				foreach ( $ids( $value ) as $id ) {
					if ( null === get_post_status( $id ) || false === get_post_status( $id ) ) {
						return sprintf( 'The post %d no longer exists.', $id );
					}
				}
				return null;
			case 'user':
				foreach ( $ids( $value ) as $id ) {
					if ( false === get_userdata( $id ) ) {
						return sprintf( 'The user %d no longer exists.', $id );
					}
				}
				return null;
			case 'taxonomy':
				foreach ( $ids( $value ) as $id ) {
					if ( ! term_exists( $id ) ) {
						return sprintf( 'The term %d no longer exists.', $id );
					}
				}
				return null;
			case 'repeater':
				return ( is_scalar( $value ) && ctype_digit( (string) $value ) ) ? null : 'The row count is not a number.';
			case 'flexible_content':
				$names = array_map( static fn( $l ) => $l['name'] ?? '', is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() );
				foreach ( is_array( $value ) ? $value : array() as $layout ) {
					if ( ! in_array( (string) $layout, $names, true ) ) {
						return sprintf( 'The layout "%s" is not defined.', is_scalar( $layout ) ? (string) $layout : '?' );
					}
				}
				return null;
		}
		return null;
	}
}
