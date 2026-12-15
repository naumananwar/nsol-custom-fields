<?php
namespace Nsol\CustomFields\Content\Kinds;

use Nsol\CustomFields\Content\MenuIcon;
use Nsol\CustomFields\Storage\PostTypes;

defined( 'ABSPATH' ) || exit;

final class PostTypeKind extends AbstractKind {

	/** Names WordPress or this plugin already uses. */
	public const RESERVED = array(
		'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request',
		'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face',
		'action', 'author', 'order', 'theme',
	);

	public const LABELS = array(
		'name', 'singular_name', 'add_new', 'add_new_item', 'edit_item', 'new_item', 'view_item', 'view_items', 'search_items',
		'not_found', 'not_found_in_trash', 'parent_item_colon', 'all_items', 'archives', 'attributes', 'insert_into_item',
		'uploaded_to_this_item', 'featured_image', 'set_featured_image', 'remove_featured_image', 'use_featured_image',
		'menu_name', 'filter_items_list', 'items_list_navigation', 'items_list', 'item_published', 'item_updated',
	);

	public function slug(): string {
		return 'post-types';
	}

	public function post_type(): string {
		return PostTypes::POST_TYPE;
	}

	public function label(): string {
		return __( 'Post Type', 'nsol-custom-fields' );
	}

	public function plural_label(): string {
		return __( 'Post Types', 'nsol-custom-fields' );
	}

	public function identifier(): string {
		return 'key';
	}

	public function sections(): array {
		$taxonomies = array();
		if ( function_exists( 'get_taxonomies' ) ) {
			foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
				$taxonomies[ $tax->name ] = $tax->labels->singular_name . ' (' . $tax->name . ')';
			}
		}
		$supports = array(
			'title'           => __( 'Title', 'nsol-custom-fields' ),
			'editor'          => __( 'Editor', 'nsol-custom-fields' ),
			'thumbnail'       => __( 'Featured Image', 'nsol-custom-fields' ),
			'excerpt'         => __( 'Excerpt', 'nsol-custom-fields' ),
			'comments'        => __( 'Comments', 'nsol-custom-fields' ),
			'trackbacks'      => __( 'Trackbacks', 'nsol-custom-fields' ),
			'revisions'       => __( 'Revisions', 'nsol-custom-fields' ),
			'author'          => __( 'Author', 'nsol-custom-fields' ),
			'page-attributes' => __( 'Page Attributes', 'nsol-custom-fields' ),
			'custom-fields'   => __( 'Custom Fields', 'nsol-custom-fields' ),
			'post-formats'    => __( 'Post Formats', 'nsol-custom-fields' ),
		);

		return array(
			array(
				'id'     => 'general',
				'label'  => __( 'General', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'key', 'label' => __( 'Post type key', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 20, 'reject_long' => true, 'default' => '', 'instructions' => __( 'Lowercase letters, numbers, dashes and underscores; at most 20 characters. It cannot be changed later without losing the link to existing content.', 'nsol-custom-fields' ) ),
					array( 'name' => 'plural', 'label' => __( 'Plural label', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'singular', 'label' => __( 'Singular label', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'description', 'label' => __( 'Description', 'nsol-custom-fields' ), 'kind' => 'textarea', 'default' => '' ),
					array( 'name' => 'public', 'label' => __( 'Public', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true, 'instructions' => __( 'Visible on the front end and in the admin.', 'nsol-custom-fields' ) ),
					array( 'name' => 'publicly_queryable', 'label' => __( 'Publicly queryable', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'exclude_from_search', 'label' => __( 'Exclude from search', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
					array( 'name' => 'hierarchical', 'label' => __( 'Hierarchical (like pages)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
					array( 'name' => 'show_ui', 'label' => __( 'Show in the admin', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_in_rest', 'label' => __( 'Show in REST API (needed for the block editor)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rest_base', 'label' => __( 'REST base', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 40, 'default' => '', 'instructions' => __( 'Leave blank to use the key.', 'nsol-custom-fields' ) ),
				),
			),
			array(
				'id'     => 'menu',
				'label'  => __( 'Admin menu', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'show_in_menu', 'label' => __( 'Show in the admin menu', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'menu_position', 'label' => __( 'Menu position', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'instructions' => __( 'For example 5 (below Posts), 20 (below Pages). Leave blank for the default.', 'nsol-custom-fields' ) ),
					array( 'name' => 'menu_icon', 'label' => __( 'Menu icon', 'nsol-custom-fields' ), 'kind' => 'icon', 'max' => 62000, 'default' => '', 'instructions' => __( 'A Dashicons class (dashicons-book), an image URL or an inline base64 SVG.', 'nsol-custom-fields' ) ),
				),
			),
			array(
				'id'     => 'supports',
				'label'  => __( 'Supports', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'supports', 'label' => __( 'Editor features', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'choices' => $supports, 'default' => array( 'title', 'editor', 'thumbnail' ) ),
					array( 'name' => 'taxonomies', 'label' => __( 'Taxonomies', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'choices' => $taxonomies, 'default' => array() ),
				),
			),
			array(
				'id'     => 'archive',
				'label'  => __( 'Archive and URLs', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'has_archive', 'label' => __( 'Archive', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'default', 'choices' => array( 'none' => __( 'No archive', 'nsol-custom-fields' ), 'default' => __( 'Archive at the post type slug', 'nsol-custom-fields' ), 'custom' => __( 'Archive at a custom slug', 'nsol-custom-fields' ) ) ),
					array( 'name' => 'archive_slug', 'label' => __( 'Archive slug', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 60, 'default' => '', 'show_if' => array( 'field' => 'has_archive', 'in' => array( 'custom' ) ) ),
					array( 'name' => 'rewrite_enabled', 'label' => __( 'Pretty permalinks', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rewrite_slug', 'label' => __( 'Permalink slug', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 60, 'default' => '', 'instructions' => __( 'Leave blank to use the key.', 'nsol-custom-fields' ) ),
					array( 'name' => 'rewrite_with_front', 'label' => __( 'Prepend the front base of the permalink structure', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rewrite_feeds', 'label' => __( 'Feeds', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
					array( 'name' => 'rewrite_pages', 'label' => __( 'Pagination', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
				),
			),
			array(
				'id'     => 'capabilities',
				'label'  => __( 'Capabilities', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'capability_type', 'label' => __( 'Capability type', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 40, 'default' => 'post', 'instructions' => __( '"post" or "page" reuse those roles\' permissions; a new name (for example "book") creates book-specific capabilities you assign to roles yourself.', 'nsol-custom-fields' ) ),
					array( 'name' => 'map_meta_cap', 'label' => __( 'Map meta capabilities', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'can_export', 'label' => __( 'Can be exported', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'delete_with_user', 'label' => __( 'Delete content when its author is deleted', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
				),
			),
			array(
				'id'     => 'labels',
				'label'  => __( 'Labels', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'labels', 'label' => __( 'Custom labels', 'nsol-custom-fields' ), 'kind' => 'labels', 'choices' => array_combine( self::LABELS, self::LABELS ), 'default' => array(), 'instructions' => __( 'Anything left blank is generated from the singular and plural labels.', 'nsol-custom-fields' ) ),
				),
			),
		);
	}

	protected function validate( array $def, array $context ): ?\WP_Error {
		$key = $def['key'];
		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,20}$/', $key ) ) {
			return new \WP_Error( 'nsol_def_key', __( 'The post type key must be 1 to 20 characters: lowercase letters, numbers, dashes and underscores.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( in_array( $key, self::RESERVED, true ) || 0 === strpos( $key, 'nsol_' ) || 0 === strpos( $key, 'wp_' ) ) {
			/* translators: %s: post type key */
			return new \WP_Error( 'nsol_def_reserved', sprintf( __( '"%s" is reserved by WordPress or this plugin. Choose another key.', 'nsol-custom-fields' ), $key ), array( 'status' => 400 ) );
		}
		if ( ! empty( $context['is_new'] ) && empty( $context['local'] ) && function_exists( 'post_type_exists' ) && post_type_exists( $key ) ) {
			/* translators: %s: post type key */
			return new \WP_Error( 'nsol_def_exists', sprintf( __( 'A post type "%s" is already registered by WordPress or another plugin.', 'nsol-custom-fields' ), $key ), array( 'status' => 409 ) );
		}
		if ( ! MenuIcon::is_valid( $def['menu_icon'] ) ) {
			return new \WP_Error( 'nsol_def_icon', __( 'The menu icon must be a Dashicons class, an http(s) URL or an inline base64 SVG.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( 'custom' === $def['has_archive'] && '' === $def['archive_slug'] ) {
			return new \WP_Error( 'nsol_def_archive', __( 'Enter the archive slug, or choose another archive option.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( '' !== $def['capability_type'] && 1 !== preg_match( '/^[a-z0-9_]+(-[a-z0-9_]+)*$/', $def['capability_type'] ) ) {
			return new \WP_Error( 'nsol_def_capability', __( 'The capability type may only contain letters, numbers and underscores.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		return null;
	}
}
