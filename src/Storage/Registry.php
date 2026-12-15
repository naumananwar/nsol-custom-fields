<?php
/**
 * Read access to all field groups and fields: stored groups plus groups registered in code.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Location\Matcher;

defined( 'ABSPATH' ) || exit;

/**
 * What this class returns is the *runtime* view: clone fields are already replaced by the fields they reuse
 * (see CloneResolver). The builder and the repository work with the stored definition instead.
 */
final class Registry {

	/** @var array<string,array<string,mixed>> Groups registered in code, keyed by group key. */
	private static array $local = array();

	/** @var array{rev:int,count:int,groups:array,by_key:array,by_name:array,top_keys:array}|null */
	private static ?array $index = null;

	/**
	 * Register a field group from code. Returns the normalised group or an error.
	 *
	 * @param array<string,mixed> $raw Group config (same shape as stored groups).
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function register_local( array $raw ) {
		$group = ( new GroupNormalizer() )->normalize( $raw );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		$group['id']     = 0;
		$group['source'] = 'local';
		self::$local[ $group['key'] ] = $group;
		self::$index     = null;
		return $group;
	}

	/** Forget local registrations (tests). */
	public static function reset(): void {
		self::$local = array();
		self::$index = null;
	}

	/**
	 * Active groups ordered by menu_order then title. Local groups override stored groups with the same key.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function groups(): array {
		return array_values( array_filter( self::index()['groups'], static fn( $g ) => ! empty( $g['active'] ) ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function group_by_key( string $key ): ?array {
		foreach ( self::index()['groups'] as $group ) {
			if ( $group['key'] === $key ) {
				return $group;
			}
		}
		return null;
	}

	/**
	 * Any field (at any depth, in active or inactive groups) by its key. Cloned copies are found by their composite key.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function field_by_key( string $key ): ?array {
		return self::index()['by_key'][ $key ] ?? null;
	}

	/**
	 * Whether a field key belongs to a top level field (not a sub field of a container).
	 */
	public static function is_top_level_key( string $key ): bool {
		return isset( self::index()['top_keys'][ $key ] );
	}

	/**
	 * A top level field by name. Fields of active groups win over inactive ones.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function field_by_name( string $name ): ?array {
		return self::index()['by_name'][ $name ] ?? null;
	}

	/**
	 * Active groups whose location matches a screen context.
	 *
	 * @param array<string,mixed> $context Screen context.
	 * @return array<int,array<string,mixed>>
	 */
	public static function groups_for_context( array $context ): array {
		return array_values( array_filter( self::groups(), static fn( $g ) => Matcher::matches( $g['location'], $context ) ) );
	}

	/**
	 * @return array{rev:int,count:int,groups:array,by_key:array,by_name:array,top_keys:array}
	 */
	private static function index(): array {
		$rev = Cache::revision();
		if ( null !== self::$index && self::$index['rev'] === $rev ) {
			return self::$index;
		}

		$raw = array();
		foreach ( ( new FieldGroupRepository() )->all() as $group ) {
			$raw[ $group['key'] ] = $group;
		}
		foreach ( self::$local as $key => $group ) {
			$raw[ $key ] = $group;
		}

		// Clones refer to other groups by key, so expansion needs the complete, unexpanded set.
		$groups = array();
		foreach ( $raw as $key => $group ) {
			$groups[] = CloneResolver::expand_group( $group, $raw );
		}
		usort(
			$groups,
			static fn( $a, $b ) => array( $a['menu_order'], $a['title'] ) <=> array( $b['menu_order'], $b['title'] )
		);

		$by_key   = array();
		$by_name  = array();
		$top_keys = array();
		// Inactive groups first so active ones overwrite them in the name index.
		$ordered = array_merge(
			array_filter( $groups, static fn( $g ) => empty( $g['active'] ) ),
			array_reverse( array_filter( $groups, static fn( $g ) => ! empty( $g['active'] ) ) )
		);
		foreach ( $ordered as $group ) {
			foreach ( $group['fields'] as $field ) {
				$by_name[ $field['name'] ]  = $field;
				$top_keys[ $field['key'] ] = true;
			}
			foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
				$by_key[ $field['key'] ] = $field;
			}
		}

		self::$index = array(
			'rev'      => $rev,
			'count'    => count( $groups ),
			'groups'   => $groups,
			'by_key'   => $by_key,
			'by_name'  => $by_name,
			'top_keys' => $top_keys,
		);
		return self::$index;
	}
}
