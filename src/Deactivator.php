<?php
/**
 * Deactivation handling. Never deletes data.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields;

use Nsol\CustomFields\Core\Cache;

defined( 'ABSPATH' ) || exit;

final class Deactivator {

	/**
	 * Plugin deactivation hook: invalidates caches only. All configuration and values are kept.
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				try {
					Cache::flush();
				} finally {
					restore_current_blog();
				}
			}
			return;
		}
		Cache::flush();
	}
}
