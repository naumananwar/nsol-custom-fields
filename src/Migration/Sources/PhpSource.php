<?php
/**
 * Field groups (and options pages) that ACF has registered from PHP code (`acf_add_local_field_group()`,
 * `acf_add_options_page()`). Needs ACF to be running, because the registrations only exist while the code runs.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Sources;

use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Migration\Sources\JsonSource;

defined( 'ABSPATH' ) || exit;

final class PhpSource {

	/** Keys ACF adds while loading that are not part of a definition. */
	private const RUNTIME_KEYS = array( 'ID', 'id', 'parent', 'prefix', 'value', '_name', '_valid', '_prepare', 'local', 'menu_order', 'aria-label' );

	public static function available(): bool {
		return function_exists( 'acf_get_local_field_groups' ) && function_exists( 'acf_get_fields' );
	}

	/**
	 * @param bool $include_json_files Also include groups ACF loaded from local JSON (they are normally read as JSON).
	 * @return array<string,mixed> Bundle.
	 */
	public static function read( bool $include_json_files = false ): array {
		$bundle = Bundle::empty( 'php' );
		if ( ! self::available() ) {
			$bundle['notes'][] = 'ACF is not running, so groups registered in PHP code cannot be read.';
			return $bundle;
		}
		foreach ( (array) acf_get_local_field_groups() as $group ) {
			if ( ! is_array( $group ) || ( ! $include_json_files && 'php' !== ( $group['local'] ?? 'php' ) ) ) {
				continue;
			}
			$fields           = (array) acf_get_fields( $group['key'] );
			$group            = self::clean( $group );
			$group['fields']  = JsonSource::normalise_fields( array_map( array( self::class, 'clean_field' ), $fields ) );
			$group['_origin'] = 'php';
			$bundle['groups'][] = $group;
		}
		if ( function_exists( 'acf_get_options_pages' ) ) {
			foreach ( (array) acf_get_options_pages() as $slug => $page ) {
				if ( is_array( $page ) && ! empty( $page['menu_slug'] ) ) {
					$page['_origin']           = 'php';
					$bundle['options_pages'][] = self::clean( $page );
				}
			}
		}
		return $bundle;
	}

	/**
	 * @param array<string,mixed> $item Definition as ACF holds it at runtime.
	 * @return array<string,mixed>
	 */
	private static function clean( array $item ): array {
		return array_diff_key( $item, array_flip( self::RUNTIME_KEYS ) );
	}

	/**
	 * @param mixed $field Field as ACF holds it at runtime.
	 * @return mixed
	 */
	private static function clean_field( $field ) {
		if ( ! is_array( $field ) ) {
			return $field;
		}
		$field = self::clean( $field );
		if ( is_array( $field['sub_fields'] ?? null ) ) {
			$field['sub_fields'] = array_map( array( self::class, 'clean_field' ), $field['sub_fields'] );
		}
		foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $k => $layout ) {
			if ( is_array( $layout['sub_fields'] ?? null ) ) {
				$field['layouts'][ $k ]['sub_fields'] = array_map( array( self::class, 'clean_field' ), $layout['sub_fields'] );
			}
		}
		return $field;
	}
}
