<?php
/**
 * Registers the taxonomies defined in the admin or in code, with WordPress' own register_taxonomy().
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class TaxonomyRegistrar {

	public static function register_all(): void {
		$repo = new DefinitionRepository( KindRegistry::taxonomies() );
		foreach ( $repo->active() as $key => $def ) {
			if ( taxonomy_exists( $key ) ) {
				Logger::warning( 'Taxonomy not registered: the key is already in use', array( 'key' => $key ) );
				continue;
			}
			$result = register_taxonomy( $key, $def['post_types'], self::args( $def ) );
			if ( is_wp_error( $result ) ) {
				Logger::error( 'Taxonomy registration failed', array( 'key' => $key, 'error' => $result->get_error_message() ) );
			}
		}
	}

	/**
	 * Arguments for register_taxonomy(). Pure.
	 *
	 * @param array<string,mixed> $def Normalised definition.
	 * @return array<string,mixed>
	 */
	public static function args( array $def ): array {
		$key     = $def['key'];
		$rewrite = false;
		if ( $def['rewrite_enabled'] ) {
			$rewrite = array(
				'slug'         => '' !== $def['rewrite_slug'] ? $def['rewrite_slug'] : $key,
				'with_front'   => (bool) $def['rewrite_with_front'],
				'hierarchical' => (bool) $def['rewrite_hierarchical'],
			);
		}
		$args = array(
			'labels'             => self::labels( $def ),
			'description'        => $def['description'],
			'public'             => (bool) $def['public'],
			'publicly_queryable' => (bool) $def['publicly_queryable'],
			'hierarchical'       => (bool) $def['hierarchical'],
			'show_ui'            => (bool) $def['show_ui'],
			'show_in_menu'       => (bool) $def['show_in_menu'],
			'show_in_nav_menus'  => (bool) $def['show_in_nav_menus'],
			'show_in_rest'       => (bool) $def['show_in_rest'],
			'show_admin_column'  => (bool) $def['show_admin_column'],
			'show_in_quick_edit' => (bool) $def['show_in_quick_edit'],
			'show_tagcloud'      => (bool) $def['show_tagcloud'],
			'rewrite'            => $rewrite,
			'query_var'          => (bool) $def['public'] ? $key : false,
		);
		if ( '' !== $def['rest_base'] ) {
			$args['rest_base'] = $def['rest_base'];
		}
		return $args;
	}

	/**
	 * @param array<string,mixed> $def Normalised definition.
	 * @return array<string,string>
	 */
	public static function labels( array $def ): array {
		$p  = $def['plural'];
		$s  = $def['singular'];
		$lp = mb_strtolower( $p );
		$ls = mb_strtolower( $s );

		$generated = array(
			'name'                       => $p,
			'singular_name'              => $s,
			'menu_name'                  => $p,
			/* translators: %s: plural name */
			'search_items'               => sprintf( __( 'Search %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'popular_items'              => sprintf( __( 'Popular %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'all_items'                  => sprintf( __( 'All %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: singular name */
			'parent_item'                => sprintf( __( 'Parent %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'parent_item_colon'          => sprintf( __( 'Parent %s:', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'edit_item'                  => sprintf( __( 'Edit %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'view_item'                  => sprintf( __( 'View %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'update_item'                => sprintf( __( 'Update %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'add_new_item'               => sprintf( __( 'Add New %s', 'nsol-custom-fields' ), $s ),
			/* translators: %s: singular name */
			'new_item_name'              => sprintf( __( 'New %s Name', 'nsol-custom-fields' ), $s ),
			/* translators: %s: plural name, lower case */
			'separate_items_with_commas' => sprintf( __( 'Separate %s with commas', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'add_or_remove_items'        => sprintf( __( 'Add or remove %s', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'choose_from_most_used'      => sprintf( __( 'Choose from the most used %s', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'not_found'                  => sprintf( __( 'No %s found.', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'no_terms'                   => sprintf( __( 'No %s', 'nsol-custom-fields' ), $lp ),
			/* translators: %s: plural name, lower case */
			'filter_by_item'             => sprintf( __( 'Filter by %s', 'nsol-custom-fields' ), $ls ),
			/* translators: %s: plural name */
			'items_list_navigation'      => sprintf( __( '%s list navigation', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'items_list'                 => sprintf( __( '%s list', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'most_used'                  => sprintf( __( 'Most Used %s', 'nsol-custom-fields' ), $p ),
			/* translators: %s: plural name */
			'back_to_items'              => sprintf( __( '&larr; Go to %s', 'nsol-custom-fields' ), $p ),
		);
		return array_merge( $generated, is_array( $def['labels'] ?? null ) ? $def['labels'] : array() );
	}
}
