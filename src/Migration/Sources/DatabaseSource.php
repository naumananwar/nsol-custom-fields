<?php
/**
 * ACF field groups, post types, taxonomies and options pages stored in the database.
 *
 * Reads the rows directly (read only), so it works whether ACF is active, deactivated or already removed.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Sources;

use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Migration\Serial;

defined( 'ABSPATH' ) || exit;

final class DatabaseSource {

	public const GROUP     = 'acf-field-group';
	public const FIELD     = 'acf-field';
	public const POST_TYPE = 'acf-post-type';
	public const TAXONOMY  = 'acf-taxonomy';
	public const OPTIONS   = 'acf-ui-options-page';

	/** Statuses of definitions that exist (ACF marks inactive ones "acf-disabled"; trash is ignored). */
	private const STATUSES = array( 'publish', 'acf-disabled', 'draft' );

	/** @return array<string,mixed> Bundle. */
	public static function read(): array {
		$bundle = Bundle::empty( 'database' );
		$rows   = self::rows( self::GROUP );
		$fields = self::field_tree( self::rows( self::FIELD, array( 'publish', 'acf-disabled' ) ) );

		foreach ( $rows as $row ) {
			$settings = Serial::decode( $row['post_content'] );
			$group    = $settings + array(
				'key'        => $row['post_name'],
				'title'      => $row['post_title'],
				'active'     => 'publish' === $row['post_status'],
				'menu_order' => (int) $row['menu_order'],
			);
			$group['key']        = $row['post_name'];
			$group['title']      = $row['post_title'];
			$group['active']     = 'publish' === $row['post_status'];
			$group['menu_order'] = (int) $row['menu_order'];
			$group['fields']     = $fields[ (int) $row['ID'] ] ?? array();
			$group['_origin']    = 'database';
			$bundle['groups'][]  = $group;
		}

		foreach ( array( self::POST_TYPE => 'post_types', self::TAXONOMY => 'taxonomies', self::OPTIONS => 'options_pages' ) as $type => $list ) {
			foreach ( self::rows( $type ) as $row ) {
				$item                 = Serial::decode( $row['post_content'] );
				$item['key']          = $row['post_name'];
				$item['title']        = $row['post_title'];
				$item['active']       = 'publish' === $row['post_status'];
				$item['_origin']      = 'database';
				$bundle[ $list ][]    = $item;
			}
		}
		return $bundle;
	}

	/**
	 * Raw rows of one ACF post type, oldest first.
	 *
	 * @param string[]|null $statuses Statuses to include.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( string $post_type, ?array $statuses = null ): array {
		global $wpdb;
		$statuses     = $statuses ?? self::STATUSES;
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$sql          = "SELECT ID, post_parent, post_title, post_name, post_excerpt, post_content, post_status, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) ORDER BY menu_order ASC, ID ASC";
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $post_type ), $statuses ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Assemble acf-field rows into nested fields, grouped by the field group they belong to.
	 *
	 * A repeater / group keeps its children in `sub_fields`; a flexible content field keeps them inside the layout
	 * named by each child's `parent_layout`.
	 *
	 * @param array<int,array<string,mixed>> $rows Field rows.
	 * @return array<int,array<int,array<string,mixed>>> group post ID => top level fields
	 */
	public static function field_tree( array $rows ): array {
		$by_parent = array();
		foreach ( $rows as $row ) {
			$by_parent[ (int) $row['post_parent'] ][] = $row;
		}
		$build = static function ( int $parent_id ) use ( &$build, $by_parent ): array {
			$out = array();
			foreach ( $by_parent[ $parent_id ] ?? array() as $row ) {
				$field = Serial::decode( $row['post_content'] );
				$field['key']   = $row['post_name'];
				$field['label'] = $row['post_title'];
				$field['name']  = $row['post_excerpt'];
				$field['type']  = (string) ( $field['type'] ?? '' );
				$children       = $build( (int) $row['ID'] );

				if ( 'flexible_content' === $field['type'] ) {
					$layouts = array();
					foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $layout_key => $layout ) {
						if ( is_array( $layout ) ) {
							$layout['key']        = $layout['key'] ?? (string) $layout_key;
							$layout['sub_fields'] = array();
							$layouts[ $layout['key'] ] = $layout;
						}
					}
					foreach ( $children as $child ) {
						$target = (string) ( $child['parent_layout'] ?? '' );
						if ( isset( $layouts[ $target ] ) ) {
							$layouts[ $target ]['sub_fields'][] = $child;
						}
					}
					$field['layouts'] = array_values( $layouts );
				} elseif ( $children ) {
					$field['sub_fields'] = $children;
				}
				$out[] = $field;
			}
			return $out;
		};

		$tree = array();
		// Top level fields have the group as their parent; collect every parent that is not itself a field.
		$field_ids = array_map( static fn( $r ) => (int) $r['ID'], $rows );
		foreach ( array_keys( $by_parent ) as $parent_id ) {
			if ( ! in_array( $parent_id, $field_ids, true ) ) {
				$tree[ $parent_id ] = $build( $parent_id );
			}
		}
		return $tree;
	}
}
