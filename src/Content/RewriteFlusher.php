<?php
/**
 * Flushes rewrite rules once, after post types or taxonomies changed.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrite rules are only rebuilt on the next request, after every post type and taxonomy has been registered with
 * its new settings (flushing in the same request would use the old registrations).
 */
final class RewriteFlusher {

	public const OPTION = 'nsol_cf_flush_rewrite';

	public static function schedule(): void {
		update_option( self::OPTION, 1, false );
	}

	/** Hooked late on `init`. */
	public static function maybe_flush(): void {
		if ( get_option( self::OPTION ) ) {
			delete_option( self::OPTION );
			flush_rewrite_rules( false );
		}
	}
}
