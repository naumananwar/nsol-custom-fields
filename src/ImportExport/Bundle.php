<?php
/**
 * The native export file: building it from this site's configuration and reading one back safely.
 *
 * Format (version 1), one JSON object:
 *
 *   {
 *     "nsol_custom_fields": { "format": 1, "plugin_version": "…", "exported_at": "2025-01-01T10:00:00+00:00" },
 *     "field_groups":  [ { "key": "group_…", "title": "…", "fields": [ … ], … } ],
 *     "fields":        [ { "group": "group_…", "field": { "key": "field_…", … } } ],
 *     "post_types":    [ { "key": "book", … } ],
 *     "taxonomies":    [ { "key": "genre", … } ],
 *     "options_pages": [ { "slug": "site-settings", … } ],
 *     "blocks":        [ { "name": "hero", … } ]
 *   }
 *
 * Every section is optional. Database ids are never exported, keys and names are (they are what saved values are
 * attached to). Values are not exported: this file is configuration only. A file with a higher `format` than this
 * plugin understands is refused rather than half-read.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\ImportExport;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;

defined( 'ABSPATH' ) || exit;

final class Bundle {

	public const FORMAT    = 1;
	public const ROOT      = 'nsol_custom_fields';
	public const MAX_BYTES = 5242880;

	/** Items allowed per section when reading a file (a limit on what one import can do, not on the site). */
	public const MAX_ITEMS = 1000;

	/** Section name => definition kind slug. */
	public const DEFINITION_SECTIONS = array(
		'post_types'    => 'post-types',
		'taxonomies'    => 'taxonomies',
		'options_pages' => 'options-pages',
		'blocks'        => 'blocks',
	);

	/** @return string[] */
	public static function sections(): array {
		return array_merge( array( 'field_groups', 'fields' ), array_keys( self::DEFINITION_SECTIONS ) );
	}

	/**
	 * Build an export.
	 *
	 * @param array<string,mixed> $selection Section => list of keys / identifiers, or `true` for all of the section
	 *                                       (`fields`: a list of field keys). Omitted sections are not exported;
	 *                                       an empty selection exports everything except individual fields.
	 * @return array<string,mixed>
	 */
	public static function export( array $selection = array() ): array {
		if ( ! $selection ) {
			$selection = array_fill_keys( array_diff( self::sections(), array( 'fields' ) ), true );
		}
		$bundle = array(
			self::ROOT => array(
				'format'         => self::FORMAT,
				'plugin_version' => defined( 'NSOL_CF_VERSION' ) ? NSOL_CF_VERSION : '',
				'exported_at'    => gmdate( 'c' ),
			),
		);

		$groups = ( new FieldGroupRepository() )->all();
		if ( ! empty( $selection['field_groups'] ) ) {
			$wanted = true === $selection['field_groups'] ? null : array_map( 'strval', (array) $selection['field_groups'] );
			foreach ( $groups as $group ) {
				if ( null !== $wanted && ! in_array( $group['key'], $wanted, true ) ) {
					continue;
				}
				$bundle['field_groups'][] = self::clean_group( $group );
			}
		}

		if ( ! empty( $selection['fields'] ) && is_array( $selection['fields'] ) ) {
			$wanted = array_map( 'strval', $selection['fields'] );
			foreach ( $groups as $group ) {
				foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
					if ( in_array( $field['key'], $wanted, true ) ) {
						$bundle['fields'][] = array( 'group' => $group['key'], 'field' => self::clean_fields( array( $field ) )[0] );
					}
				}
			}
		}

		foreach ( self::DEFINITION_SECTIONS as $section => $slug ) {
			if ( empty( $selection[ $section ] ) ) {
				continue;
			}
			$kind   = KindRegistry::get( $slug );
			$wanted = true === $selection[ $section ] ? null : array_map( 'strval', (array) $selection[ $section ] );
			if ( null === $kind ) {
				continue;
			}
			foreach ( ( new DefinitionRepository( $kind ) )->all() as $def ) {
				if ( null !== $wanted && ! in_array( (string) $def[ $kind->identifier() ], $wanted, true ) ) {
					continue;
				}
				unset( $def['id'] );
				$bundle[ $section ][] = $def;
			}
		}

		/**
		 * Filter an export before it is returned (add your own sections, remove items).
		 *
		 * @param array<string,mixed> $bundle    The export.
		 * @param array<string,mixed> $selection What was asked for.
		 */
		return (array) apply_filters( 'nsol/export_bundle', $bundle, $selection );
	}

	/** JSON for a bundle (pretty printed: these files are meant to be read and kept in version control). */
	public static function to_json( array $bundle ): string {
		return (string) wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Read an export file.
	 *
	 * @param string $json File contents.
	 * @return array{bundle:array<string,mixed>,notes:string[]}|\WP_Error
	 */
	public static function parse( string $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'nsol_import_too_big', __( 'The file is larger than 5 MB.', 'nsol-custom-fields' ) );
		}
		$json = preg_replace( '/^\xEF\xBB\xBF/', '', $json ); // A byte order mark from a text editor.
		$data = json_decode( (string) $json, true, 64 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new \WP_Error( 'nsol_import_not_json', __( 'The file is not valid JSON.', 'nsol-custom-fields' ) );
		}
		$meta = $data[ self::ROOT ] ?? null;
		if ( ! is_array( $meta ) || ! isset( $meta['format'] ) ) {
			$looks_like_acf = array_is_list( $data ) && isset( $data[0]['key'] ) && is_string( $data[0]['key'] ) && 0 === strpos( $data[0]['key'], 'group_' )
				|| isset( $data['key'] ) && is_string( $data['key'] ) && 0 === strpos( $data['key'], 'group_' );
			return new \WP_Error(
				'nsol_import_not_ours',
				$looks_like_acf
					? __( 'This looks like an Advanced Custom Fields export. Use Import / Migration to bring it in.', 'nsol-custom-fields' )
					: __( 'This is not a Nsol Custom Fields export file.', 'nsol-custom-fields' )
			);
		}
		if ( ! is_int( $meta['format'] ) || $meta['format'] < 1 ) {
			return new \WP_Error( 'nsol_import_bad_format', __( 'The file has an invalid format version.', 'nsol-custom-fields' ) );
		}
		if ( $meta['format'] > self::FORMAT ) {
			return new \WP_Error(
				'nsol_import_newer',
				/* translators: 1: file format version, 2: supported version */
				sprintf( __( 'The file uses export format %1$d, but this version of the plugin reads format %2$d and older. Update the plugin on this site and try again.', 'nsol-custom-fields' ), $meta['format'], self::FORMAT )
			);
		}

		$bundle = array( self::ROOT => array( 'format' => (int) $meta['format'], 'plugin_version' => is_string( $meta['plugin_version'] ?? null ) ? $meta['plugin_version'] : '', 'exported_at' => is_string( $meta['exported_at'] ?? null ) ? $meta['exported_at'] : '' ) );
		$notes  = array();
		foreach ( self::sections() as $section ) {
			if ( ! isset( $data[ $section ] ) ) {
				continue;
			}
			if ( ! is_array( $data[ $section ] ) || ! array_is_list( $data[ $section ] ) ) {
				/* translators: %s: section name */
				return new \WP_Error( 'nsol_import_bad_section', sprintf( __( 'The "%s" section must be a list.', 'nsol-custom-fields' ), $section ) );
			}
			if ( count( $data[ $section ] ) > self::MAX_ITEMS ) {
				/* translators: 1: section name, 2: limit */
				return new \WP_Error( 'nsol_import_too_many', sprintf( __( 'The "%1$s" section has more than %2$d items.', 'nsol-custom-fields' ), $section, self::MAX_ITEMS ) );
			}
			foreach ( $data[ $section ] as $i => $item ) {
				if ( ! is_array( $item ) ) {
					/* translators: 1: section name, 2: item number */
					return new \WP_Error( 'nsol_import_bad_item', sprintf( __( 'Item %2$d of "%1$s" is not an object.', 'nsol-custom-fields' ), $section, $i + 1 ) );
				}
			}
			$bundle[ $section ] = $data[ $section ];
		}
		foreach ( array_diff( array_keys( $data ), array_merge( array( self::ROOT ), self::sections() ) ) as $unknown ) {
			/* translators: %s: key in the file */
			$notes[] = sprintf( __( 'Ignored "%s" (not part of this plugin\'s export format).', 'nsol-custom-fields' ), (string) $unknown );
		}
		if ( count( $bundle ) < 2 ) {
			return new \WP_Error( 'nsol_import_empty', __( 'The file does not contain anything to import.', 'nsol-custom-fields' ) );
		}
		return array( 'bundle' => $bundle, 'notes' => $notes );
	}

	/**
	 * A group without database ids.
	 *
	 * @param array<string,mixed> $group Group as stored.
	 * @return array<string,mixed>
	 */
	public static function clean_group( array $group ): array {
		unset( $group['id'], $group['modified'] );
		$group['fields'] = self::clean_fields( $group['fields'] ?? array() );
		return $group;
	}

	/**
	 * Remove database ids from a field tree. (Only field nodes: a field's wrapper has an "id" that is CSS, not a record.)
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<int,array<string,mixed>>
	 */
	public static function clean_fields( array $fields ): array {
		foreach ( $fields as $i => $field ) {
			unset( $field['id'] );
			$fields[ $i ] = FieldTree::map_lists( $field, array( self::class, 'clean_fields' ) );
		}
		return $fields;
	}
}
