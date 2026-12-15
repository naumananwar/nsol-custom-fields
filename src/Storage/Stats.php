<?php
/**
 * Read-only counters and summaries for the dashboard.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Core\Cache;

defined( 'ABSPATH' ) || exit;

final class Stats {

	/**
	 * Number of field groups (active and inactive).
	 */
	public static function group_count(): int {
		return (int) Cache::remember(
			'stat_groups',
			static fn() => self::count_type( PostTypes::FIELD_GROUP )
		);
	}

	/**
	 * Number of stored definitions of a kind (post types, taxonomies, options pages, blocks), active and inactive.
	 *
	 * @param string $post_type Internal storage post type (PostTypes::POST_TYPE etc.).
	 */
	public static function definition_count( string $post_type ): int {
		return (int) Cache::remember( 'stat_def:' . $post_type, static fn() => self::count_type( $post_type ) );
	}

	/**
	 * Number of fields, including nested fields.
	 */
	public static function field_count(): int {
		return (int) Cache::remember(
			'stat_fields',
			static fn() => self::count_type( PostTypes::FIELD )
		);
	}

	/**
	 * Most recently modified field groups.
	 *
	 * @param int $limit How many to return.
	 * @return array<int,array{id:int,title:string,modified:string,active:bool}>
	 */
	public static function recent_groups( int $limit = 5 ): array {
		$posts = get_posts(
			array(
				'post_type'        => PostTypes::FIELD_GROUP,
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => max( 1, $limit ),
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$out[] = array(
				'id'       => (int) $post->ID,
				'title'    => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'nsol-custom-fields' ),
				'modified' => $post->post_modified_gmt,
				'active'   => 'publish' === $post->post_status,
			);
		}
		return $out;
	}

	/**
	 * The most recent migration run, or null when none exists.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function latest_migration(): ?array {
		global $wpdb;
		$table = Schema::runs_table();
		$row   = $wpdb->get_row( "SELECT id, source, mode, status, updated_at FROM `{$table}` ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from $wpdb->prefix; no user input.
		return is_array( $row ) ? $row : null;
	}

	private static function count_type( string $type ): int {
		// wp_count_posts() keeps its own cache that is not cleared on every delete path, so query directly.
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
				$type
			)
		);
	}
}
