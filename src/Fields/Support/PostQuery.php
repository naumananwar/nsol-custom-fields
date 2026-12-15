<?php
/**
 * Builds WP_Query arguments from a post-selecting field's filters (pure).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

defined( 'ABSPATH' ) || exit;

final class PostQuery {

	/**
	 * Query arguments for the posts a field may offer.
	 *
	 * @param array<string,mixed> $field          Field with optional post_type[], taxonomy[] ("tax:term_slug"), post_status[].
	 * @param string[]            $all_post_types Post types allowed when the field sets none.
	 * @param string              $search         Search text.
	 * @param int                 $page           1-based page.
	 * @param int                 $per_page       Page size.
	 * @return array<string,mixed>
	 */
	public static function args( array $field, array $all_post_types, string $search = '', int $page = 1, int $per_page = 20 ): array {
		$types = self::strings( $field['post_type'] ?? array() );
		$args  = array(
			'post_type'              => $types ? $types : $all_post_types,
			'post_status'            => self::strings( $field['post_status'] ?? array() ) ?: 'any',
			'posts_per_page'         => max( 1, min( 100, $per_page ) ),
			'paged'                  => max( 1, $page ),
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'update_post_meta_cache' => false,
		);
		if ( '' !== trim( $search ) ) {
			$args['s'] = trim( $search );
		}

		$by_tax = array();
		foreach ( self::strings( $field['taxonomy'] ?? array() ) as $pair ) {
			$pos = strpos( $pair, ':' );
			if ( false !== $pos ) {
				$by_tax[ substr( $pair, 0, $pos ) ][] = substr( $pair, $pos + 1 );
			}
		}
		if ( $by_tax ) {
			$clauses = array( 'relation' => 'AND' );
			foreach ( $by_tax as $taxonomy => $slugs ) {
				$clauses[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $slugs );
			}
			$args['tax_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery -- explicit editor-configured filter.
		}
		return $args;
	}

	/**
	 * @param mixed $list Anything.
	 * @return string[]
	 */
	private static function strings( $list ): array {
		return is_array( $list ) ? array_values( array_filter( array_map( 'strval', array_filter( $list, 'is_scalar' ) ), static fn( $v ) => '' !== $v ) ) : array();
	}
}
