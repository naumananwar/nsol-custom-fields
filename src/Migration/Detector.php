<?php
/**
 * What ACF looks like on this site: the facts the migration dashboard shows. Read only.
 *
 * `status()` is cheap. `data_counts()` scans metadata tables, so it is separate, cached for a few minutes, and
 * loaded after the page.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Migration\Sources\DatabaseSource;
use Nsol\CustomFields\Migration\Sources\PhpSource;

defined( 'ABSPATH' ) || exit;

final class Detector {

	public const DATA_CACHE = 'nsol_cf_acf_data_counts';

	/** @return array<string,mixed> */
	public static function status(): array {
		return array(
			'acf'    => self::plugin(),
			'config' => self::config_counts(),
			'json'   => self::json_dirs_summary(),
			'nsol'   => array(
				'groups' => (int) count( ( new \Nsol\CustomFields\Storage\FieldGroupRepository() )->all() ),
			),
		);
	}

	/**
	 * Installation facts about ACF Free and Pro.
	 *
	 * @return array<string,mixed>
	 */
	public static function plugin(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( 1 === preg_match( '#^advanced-custom-fields[^/]*/acf\.php$#', $file ) ) {
				$installed[] = array(
					'file'    => $file,
					'name'    => $data['Name'] ?? 'Advanced Custom Fields',
					'version' => $data['Version'] ?? '',
					'pro'     => false !== stripos( (string) ( $data['Name'] ?? '' ), 'pro' ) || false !== strpos( $file, '-pro/' ),
					'active'  => is_plugin_active( $file ),
				);
			}
		}
		$running = class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' );
		$pro     = defined( 'ACF_PRO' ) || ( function_exists( 'acf_is_pro' ) && acf_is_pro() );
		return array(
			'installed' => (bool) $installed,
			'active'    => $running,
			'version'   => defined( 'ACF_VERSION' ) ? (string) ACF_VERSION : '',
			'pro'       => (bool) $pro,
			'plugins'   => $installed,
			'status'    => $running ? 'active' : ( $installed ? 'installed_inactive' : 'not_installed' ),
		);
	}

	/**
	 * Definitions stored in the database (trash excluded), and groups registered in PHP.
	 *
	 * @return array<string,mixed>
	 */
	public static function config_counts(): array {
		global $wpdb;
		$count = static function ( string $type ) use ( $wpdb ): int {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','acf-disabled','draft')", $type ) ); // phpcs:ignore WordPress.DB
		};
		$php = null;
		if ( PhpSource::available() ) {
			$php = count( PhpSource::read()['groups'] );
		}
		return array(
			'groups'        => $count( DatabaseSource::GROUP ),
			'fields'        => $count( DatabaseSource::FIELD ),
			'post_types'    => $count( DatabaseSource::POST_TYPE ),
			'taxonomies'    => $count( DatabaseSource::TAXONOMY ),
			'options_pages' => $count( DatabaseSource::OPTIONS ) + ( function_exists( 'acf_get_options_pages' ) ? count( (array) acf_get_options_pages() ) : 0 ),
			'php_groups'    => $php,
		);
	}

	/**
	 * Folders that may hold ACF local JSON, and how much is in each. A folder is addressed by `id`, never by path, so
	 * the migration can only read folders this list offers.
	 *
	 * @return array<int,array{id:string,label:string,path:string,files:int}>
	 */
	public static function json_dirs(): array {
		$candidates = array( trailingslashit( get_stylesheet_directory() ) . 'acf-json', trailingslashit( get_template_directory() ) . 'acf-json' );
		if ( function_exists( 'acf_get_setting' ) ) {
			foreach ( array( 'save_json', 'load_json' ) as $setting ) {
				foreach ( (array) acf_get_setting( $setting ) as $dir ) {
					if ( is_string( $dir ) ) {
						$candidates[] = $dir;
					}
				}
			}
		}
		/**
		 * Folders the migration may read ACF JSON from.
		 *
		 * @param string[] $candidates Absolute paths.
		 */
		$candidates = (array) apply_filters( 'nsol/migration/json_dirs', $candidates );
		$out        = array();
		foreach ( $candidates as $dir ) {
			$real = is_string( $dir ) ? realpath( $dir ) : false;
			if ( false === $real || ! is_dir( $real ) || ! is_readable( $real ) ) {
				continue;
			}
			$id = substr( md5( $real ), 0, 10 );
			if ( isset( $out[ $id ] ) ) {
				continue;
			}
			$out[ $id ] = array(
				'id'    => $id,
				'label' => 0 === strpos( $real, ABSPATH ) ? '/' . ltrim( substr( $real, strlen( ABSPATH ) ), '/' ) : $real,
				'path'  => $real,
				'files' => count( glob( $real . '/*.json' ) ?: array() ),
			);
		}
		return array_values( $out );
	}

	/**
	 * Same list without server paths beyond the label.
	 *
	 * @return array<int,array{id:string,label:string,files:int}>
	 */
	public static function json_dirs_summary(): array {
		return array_map( static fn( $d ) => array( 'id' => $d['id'], 'label' => $d['label'], 'files' => $d['files'] ), self::json_dirs() );
	}

	/**
	 * The folder with this id, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function json_dir( string $id ): ?array {
		foreach ( self::json_dirs() as $dir ) {
			if ( $dir['id'] === $id ) {
				return $dir;
			}
		}
		return null;
	}

	/**
	 * Existing ACF data per store: how many objects have values and how many reference rows describe them.
	 *
	 * @return array<string,array{objects:int,refs:int}>
	 */
	public static function data_counts( bool $refresh = false ): array {
		$cached = $refresh ? false : get_transient( self::DATA_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array();
		foreach ( array_keys( DataScanner::STORES ) as $store ) {
			$out[ $store ] = array( 'objects' => DataScanner::objects_with_data( $store ), 'refs' => DataScanner::total( $store ) );
		}
		set_transient( self::DATA_CACHE, $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}
}
