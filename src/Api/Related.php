<?php
/**
 * Queries through relationship, post object and taxonomy-like fields.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class Related {

	/**
	 * Post IDs stored in a relationship / post object field (formatted or not), in the stored order.
	 *
	 * @param mixed $ref Object reference (null = current post).
	 * @return int[]
	 */
	public static function ids( string $field_name, $ref = null ): array {
		$raw = Values::get( $field_name, $ref, false );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : ( null === $raw || '' === $raw ? array() : array( $raw ) ) as $item ) {
			if ( $item instanceof \WP_Post ) {
				$item = $item->ID;
			}
			if ( is_scalar( $item ) && ctype_digit( trim( (string) $item ) ) && (int) $item > 0 ) {
				$out[] = (int) $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * WP_Query for the posts a relationship field points to, keeping the order they were chosen in.
	 * No related posts gives a query that matches nothing (never "all posts").
	 *
	 * @param mixed               $ref  Object reference (null = current post).
	 * @param array<string,mixed> $args Extra WP_Query arguments (post_type, posts_per_page, ...).
	 */
	public static function query( string $field_name, $ref = null, array $args = array() ): \WP_Query {
		$ids = self::ids( $field_name, $ref );
		return new \WP_Query(
			array_merge(
				array( 'post_type' => 'any', 'ignore_sticky_posts' => true, 'no_found_rows' => true ),
				$args,
				array(
					'post__in' => $ids ? $ids : array( 0 ),
					'orderby'  => 'post__in',
				)
			)
		);
	}

	/**
	 * Reverse lookup: IDs of posts whose relationship field includes the target post.
	 *
	 * Values are stored serialised, so a LIKE narrows the candidates in SQL and the exact stored list is then checked
	 * in PHP (a plain LIKE could match an unrelated number). Bounded by `nsol/related_scan_limit` (default 2000).
	 *
	 * @param array<string,mixed> $args post_type, post_status, posts_per_page (result limit, default all).
	 * @return int[]
	 */
	public static function posts_referencing( string $field_name, int $target_id, array $args = array() ): array {
		if ( $target_id <= 0 || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,190}$/i', $field_name ) ) {
			return array();
		}
		$limit      = max( 1, (int) apply_filters( 'nsol/related_scan_limit', 2000 ) );
		$candidates = get_posts(
			array(
				'post_type'        => $args['post_type'] ?? 'any',
				'post_status'      => $args['post_status'] ?? 'publish',
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'OR',
					array( 'key' => $field_name, 'value' => 'i:' . $target_id . ';', 'compare' => 'LIKE' ),
					array( 'key' => $field_name, 'value' => '"' . $target_id . '"', 'compare' => 'LIKE' ),
					array( 'key' => $field_name, 'value' => (string) $target_id, 'compare' => '=' ),
				),
			)
		);
		$out = array();
		foreach ( $candidates as $post_id ) {
			if ( in_array( $target_id, self::ids( $field_name, new ObjectRef( ObjectRef::POST, (int) $post_id ) ), true ) ) {
				$out[] = (int) $post_id;
			}
		}
		$max = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : -1;
		return $max > 0 ? array_slice( $out, 0, $max ) : $out;
	}
}
