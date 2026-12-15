<?php
/**
 * Scripts and styles for fields on edit screens.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Core\Settings;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\FieldTree;

defined( 'ABSPATH' ) || exit;

final class FieldAssets {

	/**
	 * Asset groups needed by every field (at any depth) of the given groups.
	 *
	 * @param array<int,array<string,mixed>> $groups Field groups.
	 * @return string[]
	 */
	public static function needs_for_groups( array $groups ): array {
		$types = FieldTypeRegistry::instance();
		$needs = array();
		foreach ( $groups as $group ) {
			foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
				$type = $types->get( $field['type'] );
				if ( null !== $type ) {
					$needs = array_merge( $needs, $type->assets() );
				}
			}
		}
		return array_values( array_unique( $needs ) );
	}

	/**
	 * Enqueue everything the given groups need (stylesheet included).
	 *
	 * @param array<int,array<string,mixed>> $groups Field groups.
	 */
	public static function enqueue_for_groups( array $groups ): void {
		wp_enqueue_style( 'nsol-cf-admin', NSOL_CF_URL . 'assets/css/admin.css', array(), NSOL_CF_VERSION );
		self::enqueue( self::needs_for_groups( $groups ) );
	}

	/**
	 * Enqueue what the given asset groups need. Groups come from AbstractField::assets():
	 * media, color, editor, picker, map, oembed, range, tabs, accordion. The conditional-logic engine always loads.
	 *
	 * @param string[] $needs Asset groups.
	 */
	public static function enqueue( array $needs ): void {
		$asset_file = NSOL_CF_PATH . 'build/fields.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			Logger::error( 'build/fields.js is missing; run npm run build.' );
			return;
		}
		$asset = require $asset_file;
		$deps  = $asset['dependencies'];

		if ( in_array( 'color', $needs, true ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			$deps[] = 'wp-color-picker';
		}
		if ( in_array( 'media', $needs, true ) ) {
			wp_enqueue_media();
		}
		if ( in_array( 'editor', $needs, true ) ) {
			wp_enqueue_editor();
		}

		wp_enqueue_script( 'nsol-cf-fields', NSOL_CF_URL . 'build/fields.js', array_values( array_unique( $deps ) ), $asset['version'], true );
		wp_set_script_translations( 'nsol-cf-fields', 'nsol-custom-fields' );
		wp_add_inline_script(
			'nsol-cf-fields',
			'window.nsolCfFields = ' . wp_json_encode(
				array(
					'mapsKey' => in_array( 'map', $needs, true ) ? (string) Settings::get( 'google_maps_api_key', '' ) : '',
					'needs'   => array_values( $needs ),
				)
			) . ';',
			'before'
		);
	}
}
