<?php
/**
 * Registers the post types defined in the admin or in code, with WordPress' own register_post_type().
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class PostTypeRegistrar {

	public static function register_all(): void {
		$repo = new DefinitionRepository( KindRegistry::post_types() );
		foreach ( $repo->active() as $key => $def ) {
			if ( post_type_exists( $key ) ) {
				Logger::warning( 'Post type not registered: the key is already in use', array( 'key' => $key ) );
				continue;
			}
			$result = register_post_type( $key, self::args( $def ) );
			if ( is_wp_error( $result ) ) {
				Logger::error( 'Post type registration failed', array( 'key' => $key, 'error' => $result->get_error_message() ) );
			}
		}
	}

	/**
	 * Arguments for register_post_type(). Pure.
	 *
	 * @param array<string,mixed> $def Normalised definition.
	 * @return array<string,mixed>
	 */
	public static function args( array $def ): array {
		$key = $def['key'];

		$archive = false;
		if ( 'default' === $def['has_archive'] ) {
			$archive = true;
		} elseif ( 'custom' === $def['has_archive'] ) {
			$archive = $def['archive_slug'];
		}

		$rewrite = false;
		if ( $def['rewrite_enabled'] ) {
			$rewrite = array(
				'slug'       => '' !== $def['rewrite_slug'] ? $def['rewrite_slug'] : $key,
				'with_front' => (bool) $def['rewrite_with_front'],
				'feeds'      => (bool) $def['rewrite_feeds'],
				'pages'      => (bool) $def['rewrite_pages'],
			);
		}

		$args = array(
			'labels'              => self::labels( $def ),
			'description'         => $def['description'],
			'public'              => (bool) $def['public'],
			'publicly_queryable'  => (bool) $def['publicly_queryable'],
			'exclude_from_search' => (bool) $def['exclude_from_search'],
			'hierarchical'        => (bool) $def['hierarchical'],
			'show_ui'             => (bool) $def['show_ui'],
			'show_in_menu'        => (bool) $def['show_in_menu'],
			'show_in_rest'        => (bool) $def['show_in_rest'],
			'supports'            => $def['supports'] ? $def['supports'] : false,
			'taxonomies'          => $def['taxonomies'],
			'has_archive'         => $archive,
			'rewrite'             => $rewrite,
			'query_var'           => (bool) $def['public'] ? $key : false,
			'capability_type'     => '' !== $def['capability_type'] ? $def['capability_type'] : 'post',
			'map_meta_cap'        => (bool) $def['map_meta_cap'],
			'can_export'          => (bool) $def['can_export'],
			'delete_with_user'    => (bool) $def['delete_with_user'],
		);
		if ( '' !== $def['rest_base'] ) {
			$args['rest_base'] = $def['rest_base'];
		}
		if ( '' !== $def['menu_position'] ) {
			$args['menu_position'] = (int) $def['menu_position'];
		}
		if ( '' !== $def['menu_icon'] ) {
			$args['menu_icon'] = $def['menu_icon'];
		}
		return $args;
	}

	/**
	 * Labels generated from the singular and plural names; custom labels win. Pure.
	 *
	 * @param array<string,mixed> $def Normalised definition.
	 * @return array<string,string>
	 */
	public static function labels( array $def ): array {
		$p  = $def['plural'];
		$s  = $def['singular'];
		$lp = mb_strtolower( $p );
		$ls = mb_strtolower( $s );

		$generated = array(
			'name'                  => $p,
			'singular_name'         => $s,
			'menu_name'             => $p,
			'add_new'               => __( 'Add New', 'nsol-custom-fields' ),
			/* translators: %s: singular name */
			'add_new_item'          => sprintf( __( 'Add New %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'edit_item'             => sprintf( __( 'Edit %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'new_item'              => sprintf( __( 'New %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'view_item'             => sprintf( __( 'View %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: plural name */
			'view_items'            => sprintf( __( 'View %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'search_items'          => sprintf( __( 'Search %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name, lower case */
			'not_found'             => sprintf( __( 'No %s found.', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'not_found_in_trash'    => sprintf( __( 'No %s found in the Trash.', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: singular name */
			'parent_item_colon'     => sprintf( __( 'Parent %s:', 'nsol-custom-fields' ), $s ),
			/* translators: %s: plural name */
			'all_items'             => sprintf( __( 'All %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: singular name */
			'archives'              => sprintf( __( '%s Archives', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'attributes'            => sprintf( __( '%s Attributes', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name, lower case */
			'insert_into_item'      => sprintf( __( 'Insert into %s', 'nsol-custom-fields' ), $ls ),
			/* translators: %s: singular name, lower case */
			'uploaded_to_this_item' => sprintf( __( 'Uploaded to this %s', 'nsol-custom-fields' ), $ls ),
			'featured_image'        => __( 'Featured image', 'nsol-custom-fields' ),
			'set_featured_image'    => __( 'Set featured image', 'nsol-custom-fields' ),
			'remove_featured_image' => __( 'Remove featured image', 'nsol-custom-fields' ),
			'use_featured_image'    => __( 'Use as featured image', 'nsol-custom-fields' ),
			/* translators: %s: plural name, lower case */
			'filter_items_list'     => sprintf( __( 'Filter %s list', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name */
			'items_list_navigation' => sprintf( __( '%s list navigation', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'items_list'            => sprintf( __( '%s list', 'nsol-custom-fields' ), $p ),
			/* translators: %s: singular name */
			'item_published'        => sprintf( __( '%s published.', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'item_updated'          => sprintf( __( '%s updated.', 'nsol-custom-fields' ), $s ),
		);
		return array_merge( $generated, is_array( $def['labels'] ?? null ) ? $def['labels'] : array() );
	}
}
