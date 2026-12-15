<?php
/**
 * Object-cache wrapper with cheap group-wide invalidation.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Keys carry a revision number; bumping the revision invalidates everything at once,
 * which works with persistent object caches that cannot flush a single group.
 */
final class Cache {

	private const GROUP        = 'nsol_cf';
	private const REVISION_KEY = 'nsol_cf_revision';

	/**
	 * Current revision.
	 */
	public static function revision(): int {
		$rev = wp_cache_get( self::REVISION_KEY, self::GROUP );
		if ( false === $rev ) {
			$rev = (int) get_option( self::REVISION_KEY, 1 );
			wp_cache_set( self::REVISION_KEY, $rev, self::GROUP );
		}
		return (int) $rev;
	}

	/**
	 * Invalidate every cached entry.
	 */
	public static function flush(): void {
		$rev = self::revision() + 1;
		// Autoloaded: a few bytes, read on every request, so it should cost no query of its own.
		update_option( self::REVISION_KEY, $rev, true );
		wp_cache_set( self::REVISION_KEY, $rev, self::GROUP );
	}

	/**
	 * Fetch a value, computing and storing it when missing.
	 *
	 * With `$persist`, a site that has no persistent object cache still keeps the value between requests, in one
	 * option that is never autoloaded and that records the revision it was built for (so any flush makes it stale).
	 * Use it for configuration that is expensive to rebuild from the database on every request. Sites with a
	 * persistent object cache rely on that and do not write the option.
	 *
	 * @param string   $key      Cache key.
	 * @param callable $callback Produces the value on a miss.
	 * @param int      $ttl      Seconds; 0 means no expiry.
	 * @param bool     $persist  Keep the value between requests even without a persistent object cache.
	 * @return mixed
	 */
	public static function remember( string $key, callable $callback, int $ttl = 0, bool $persist = false ) {
		$rev   = self::revision();
		$full  = $key . ':' . $rev;
		$found = false;
		$value = wp_cache_get( $full, self::GROUP, false, $found );
		if ( $found ) {
			return $value;
		}

		$use_option = $persist && ! wp_using_ext_object_cache();
		if ( $use_option ) {
			$stored = get_option( self::option_name( $key ), false );
			if ( is_array( $stored ) && ( $stored['rev'] ?? null ) === $rev && ( $stored['ver'] ?? null ) === self::version() && array_key_exists( 'value', $stored ) ) {
				wp_cache_set( $full, $stored['value'], self::GROUP, $ttl );
				return $stored['value'];
			}
		}

		$value = $callback();
		wp_cache_set( $full, $value, self::GROUP, $ttl );
		if ( $use_option ) {
			update_option( self::option_name( $key ), array( 'rev' => $rev, 'ver' => self::version(), 'value' => $value ), false );
		}
		return $value;
	}

	/** The plugin version a persisted value was built by (a different version rebuilds it: the data's shape may have changed). */
	private static function version(): string {
		return defined( 'NSOL_CF_VERSION' ) ? (string) NSOL_CF_VERSION : '';
	}

	/** Name of the option that holds a persisted value (kept short and safe: option names are limited to 191 characters). */
	public static function option_name( string $key ): string {
		return 'nsol_cf_pc_' . substr( preg_replace( '/[^a-z0-9_]/', '_', strtolower( $key ) ), 0, 100 );
	}

	/** Remove every persisted value (uninstall). */
	public static function purge_persisted(): void {
		global $wpdb;
		$like  = $wpdb->esc_like( 'nsol_cf_pc_' ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// delete_option() so WordPress' own option caches forget them too.
		foreach ( $names as $name ) {
			delete_option( (string) $name );
		}
	}
}
