<?php
/**
 * Uninstall handling.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields;

use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Core\Settings;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Removes plugin *configuration* only when "Delete data on uninstall" is enabled in Settings.
 * Field values stored in post/user/term/comment meta and options pages are user content and are
 * never deleted by uninstalling.
 */
final class Uninstaller {

	public static function run(): void {
		if ( is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				try {
					self::remove_site();
				} finally {
					restore_current_blog();
				}
			}
			return;
		}
		self::remove_site();
	}

	/**
	 * Clean up the current site.
	 */
	public static function remove_site(): void {
		if ( ! Settings::get( 'delete_data_on_uninstall', false ) ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'        => PostTypes::internal(),
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft', 'inherit' ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}

		Schema::drop();

		foreach ( array( Settings::OPTION, Logger::OPTION, Activator::VERSION_OPTION, 'nsol_cf_revision' ) as $option ) {
			delete_option( $option );
		}
		\Nsol\CustomFields\Core\Cache::purge_persisted();
	}
}
