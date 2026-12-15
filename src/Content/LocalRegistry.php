<?php
/**
 * Definitions registered from PHP code (themes, plugins, block.json files).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Code registrations are never written to the database. They are read-only in the admin and win over a stored
 * definition with the same identifier.
 */
final class LocalRegistry {

	/** @var array<string,array<string,array<string,mixed>>> kind slug => identifier => definition */
	private static array $items = array();

	/**
	 * Register a definition from code. Returns the normalised definition or an error.
	 *
	 * @param string              $kind_slug post-types, taxonomies, options-pages or blocks.
	 * @param array<string,mixed> $config    Definition settings (same names as the admin form).
	 * @param string              $source    "local" (PHP) or "json" (block.json).
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function add( string $kind_slug, array $config, string $source = 'local' ) {
		$kind = KindRegistry::get( $kind_slug );
		if ( null === $kind ) {
			return new \WP_Error( 'nsol_unknown_kind', __( 'Unknown definition type.', 'nsol-custom-fields' ) );
		}

		// Code can attach behaviour that cannot be stored (a render callback); keep it aside from the normalised data.
		$callback = isset( $config['render_callback'] ) && is_callable( $config['render_callback'] ) ? $config['render_callback'] : null;
		unset( $config['render_callback'] );

		$def = $kind->normalize( $config, array( 'is_new' => true, 'local' => true ) );
		if ( is_wp_error( $def ) ) {
			return $def;
		}
		$def['id']     = 0;
		$def['active'] = ! array_key_exists( 'active', $config ) || (bool) $config['active'];
		$def['source'] = $source;
		$def['title']  = $def['title'] ?? $kind->title_of( $def );
		if ( null !== $callback ) {
			$def['render_callback'] = $callback;
		}
		self::$items[ $kind_slug ][ $def[ $kind->identifier() ] ] = $def;
		return $def;
	}

	/**
	 * @return array<string,array<string,mixed>> identifier => definition
	 */
	public static function all( string $kind_slug ): array {
		return self::$items[ $kind_slug ] ?? array();
	}

	public static function get( string $kind_slug, string $identifier ): ?array {
		return self::$items[ $kind_slug ][ $identifier ] ?? null;
	}

	/** Forget everything (tests). */
	public static function reset(): void {
		self::$items = array();
	}
}
