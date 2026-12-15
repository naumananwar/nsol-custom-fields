<?php
/**
 * Activation handling.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields;

use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Settings;
use Nsol\CustomFields\Storage\Schema;

defined( 'ABSPATH' ) || exit;

final class Activator {

	public const VERSION_OPTION = 'nsol_cf_version';

	/**
	 * Plugin activation hook. Handles network-wide activation on multisite.
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				try {
					self::install_site();
				} finally {
					restore_current_blog();
				}
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install everything for the current site. Idempotent.
	 */
	public static function install_site(): void {
		Schema::install();
		Settings::install();
		update_option( self::VERSION_OPTION, NSOL_CF_VERSION, false );
		Cache::flush();
	}

	/**
	 * A new site was created: install if the plugin is network-activated.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function on_new_site( \WP_Site $site ): void {
		if ( ! is_plugin_active_for_network( NSOL_CF_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		try {
			self::install_site();
		} finally {
			restore_current_blog();
		}
	}
}
