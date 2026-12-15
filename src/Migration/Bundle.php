<?php
/**
 * The common shape every ACF source is turned into (ACF's own JSON export shape).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

defined( 'ABSPATH' ) || exit;

final class Bundle {

	/**
	 * @return array{source:string,groups:array,post_types:array,taxonomies:array,options_pages:array,notes:string[]}
	 */
	public static function empty( string $source ): array {
		return array(
			'source'        => $source,
			'groups'        => array(),
			'post_types'    => array(),
			'taxonomies'    => array(),
			'options_pages' => array(),
			'notes'         => array(),
		);
	}

	/**
	 * Merge bundles. Later ones win when two items share a key (a stored group and its JSON copy are the same group).
	 *
	 * @param array<int,array<string,mixed>> $bundles Bundles.
	 * @return array<string,mixed>
	 */
	public static function merge( array $bundles ): array {
		$out = self::empty( implode( '+', array_filter( array_map( static fn( $b ) => (string) ( $b['source'] ?? '' ), $bundles ) ) ) ?: 'none' );
		foreach ( $bundles as $bundle ) {
			foreach ( array( 'groups' => 'key', 'post_types' => 'post_type', 'taxonomies' => 'taxonomy', 'options_pages' => 'menu_slug' ) as $list => $id ) {
				foreach ( $bundle[ $list ] ?? array() as $item ) {
					$identifier = (string) ( $item[ $id ] ?? $item['key'] ?? '' );
					if ( '' === $identifier ) {
						$identifier = 'anon_' . count( $out[ $list ] );
					}
					$item['_origin']            = $item['_origin'] ?? $bundle['source'];
					$out[ $list ][ $identifier ] = $item;
				}
			}
			$out['notes'] = array_merge( $out['notes'], $bundle['notes'] ?? array() );
		}
		foreach ( array( 'groups', 'post_types', 'taxonomies', 'options_pages' ) as $list ) {
			$out[ $list ] = array_values( $out[ $list ] );
		}
		return $out;
	}

	/**
	 * Every field of a list (and its descendants, layouts included), depth first.
	 *
	 * @param array<int,array<string,mixed>> $fields ACF style fields.
	 * @return array<int,array<string,mixed>>
	 */
	public static function flatten_fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$out[] = $field;
			if ( is_array( $field['sub_fields'] ?? null ) ) {
				$out = array_merge( $out, self::flatten_fields( $field['sub_fields'] ) );
			}
			foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $layout ) {
				if ( is_array( $layout['sub_fields'] ?? null ) ) {
					$out = array_merge( $out, self::flatten_fields( $layout['sub_fields'] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Number of fields in a bundle (all groups, all depths).
	 *
	 * @param array<string,mixed> $bundle Bundle.
	 */
	public static function count_fields( array $bundle ): int {
		$n = 0;
		foreach ( $bundle['groups'] ?? array() as $group ) {
			$n += count( self::flatten_fields( is_array( $group['fields'] ?? null ) ? $group['fields'] : array() ) );
		}
		return $n;
	}
}
