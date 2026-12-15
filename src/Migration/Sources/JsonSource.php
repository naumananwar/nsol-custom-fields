<?php
/**
 * ACF JSON: a pasted or uploaded export, or the local JSON files in a theme's `acf-json` folder.
 *
 * Accepts ACF's field group export (one group or a list), ACF 6 exports that also contain post types, taxonomies
 * and options pages, and the single-item files ACF writes to its local JSON folder.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Sources;

use Nsol\CustomFields\Migration\Bundle;

defined( 'ABSPATH' ) || exit;

final class JsonSource {

	public const MAX_BYTES = 5242880;
	public const MAX_FILES = 500;
	public const MAX_DEPTH = 64;

	/**
	 * Parse JSON text.
	 *
	 * @param string $json   JSON text.
	 * @param string $origin Where it came from (shown in the report).
	 * @return array<string,mixed> Bundle (its notes say why anything was ignored).
	 */
	public static function from_string( string $json, string $origin = 'json' ): array {
		$bundle = Bundle::empty( 'json' );
		if ( strlen( $json ) > self::MAX_BYTES ) {
			$bundle['notes'][] = sprintf( '%s: larger than %d MB, not read.', $origin, self::MAX_BYTES / 1048576 );
			return $bundle;
		}
		$json = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $json ); // A byte order mark would make a valid file unreadable.
		$data = json_decode( $json, true, self::MAX_DEPTH );
		if ( ! is_array( $data ) ) {
			$bundle['notes'][] = sprintf( '%s: not valid JSON (%s).', $origin, json_last_error_msg() );
			return $bundle;
		}
		// One item, or a list of items.
		$items = self::is_item( $data ) ? array( $data ) : $data;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$kind = self::classify( $item );
			if ( null === $kind ) {
				$bundle['notes'][] = sprintf( '%s: an entry that is not a field group, post type, taxonomy or options page was ignored.', $origin );
				continue;
			}
			if ( 'groups' === $kind ) {
				$item['fields'] = self::normalise_fields( is_array( $item['fields'] ?? null ) ? $item['fields'] : array() );
			}
			$item['_origin']   = $origin;
			$bundle[ $kind ][] = $item;
		}
		return $bundle;
	}

	/**
	 * Read every `*.json` file directly inside a folder.
	 *
	 * @return array<string,mixed> Bundle.
	 */
	public static function from_directory( string $dir ): array {
		$bundle = Bundle::empty( 'json' );
		$root   = realpath( $dir );
		if ( false === $root || ! is_dir( $root ) ) {
			$bundle['notes'][] = 'The folder does not exist.';
			return $bundle;
		}
		$files = glob( $root . '/*.json' ) ?: array();
		sort( $files );
		if ( count( $files ) > self::MAX_FILES ) {
			$bundle['notes'][] = sprintf( 'More than %d files; only the first %d were read.', self::MAX_FILES, self::MAX_FILES );
			$files             = array_slice( $files, 0, self::MAX_FILES );
		}
		$parts = array();
		foreach ( $files as $file ) {
			$real = realpath( $file );
			if ( false === $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || ! is_file( $real ) || ! is_readable( $real ) ) {
				continue; // A symlink pointing outside the folder is not followed.
			}
			if ( filesize( $real ) > self::MAX_BYTES ) {
				$bundle['notes'][] = basename( $real ) . ': larger than 5 MB, not read.';
				continue;
			}
			$parts[] = self::from_string( (string) file_get_contents( $real ), basename( $real ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return Bundle::merge( array_merge( array( $bundle ), $parts ) );
	}

	/**
	 * Which list an item belongs to, or null.
	 *
	 * @param array<string,mixed> $item Decoded item.
	 */
	public static function classify( array $item ): ?string {
		if ( is_array( $item['fields'] ?? null ) || ( isset( $item['key'] ) && is_string( $item['key'] ) && 0 === strpos( $item['key'], 'group_' ) ) ) {
			return 'groups';
		}
		if ( isset( $item['post_type'] ) && is_string( $item['post_type'] ) && ( isset( $item['labels'] ) || isset( $item['key'] ) ) ) {
			return 'post_types';
		}
		if ( isset( $item['taxonomy'] ) && is_string( $item['taxonomy'] ) && isset( $item['object_type'] ) ) {
			return 'taxonomies';
		}
		if ( isset( $item['menu_slug'] ) && is_string( $item['menu_slug'] ) ) {
			return 'options_pages';
		}
		return null;
	}

	/** Whether decoded JSON is one item (an object) rather than a list of them. @param array<mixed> $data Decoded. */
	private static function is_item( array $data ): bool {
		return array_keys( $data ) !== range( 0, count( $data ) - 1 ) && null !== self::classify( $data );
	}

	/**
	 * Make flexible content layouts a list (ACF exports them keyed by layout key).
	 *
	 * @param array<int,mixed> $fields Fields.
	 * @return array<int,array<string,mixed>>
	 */
	public static function normalise_fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( is_array( $field['sub_fields'] ?? null ) ) {
				$field['sub_fields'] = self::normalise_fields( $field['sub_fields'] );
			}
			if ( is_array( $field['layouts'] ?? null ) ) {
				$layouts = array();
				foreach ( $field['layouts'] as $layout_key => $layout ) {
					if ( ! is_array( $layout ) ) {
						continue;
					}
					if ( ! isset( $layout['key'] ) && is_string( $layout_key ) ) {
						$layout['key'] = $layout_key;
					}
					$layout['sub_fields'] = self::normalise_fields( is_array( $layout['sub_fields'] ?? null ) ? $layout['sub_fields'] : array() );
					$layouts[]            = $layout;
				}
				$field['layouts'] = $layouts;
			}
			$out[] = $field;
		}
		return $out;
	}
}
