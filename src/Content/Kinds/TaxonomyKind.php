<?php
namespace Nsol\CustomFields\Content\Kinds;

use Nsol\CustomFields\Storage\PostTypes;

defined( 'ABSPATH' ) || exit;

final class TaxonomyKind extends AbstractKind {

	/** Query variables and taxonomies WordPress already uses (taxonomy keys become query variables). */
	public const RESERVED = array(
		'attachment', 'attachment_id', 'author', 'author_name', 'calendar', 'cat', 'category', 'category__and', 'category__in',
		'category__not_in', 'category_name', 'comments_per_page', 'comments_popup', 'custom', 'customize_messenger_channel',
		'customized', 'cpage', 'day', 'debug', 'embed', 'error', 'exact', 'feed', 'fields', 'hour', 'link_category', 'm', 'minute',
		'monthnum', 'more', 'name', 'nav_menu', 'nonce', 'nopaging', 'offset', 'order', 'orderby', 'page', 'page_id', 'paged',
		'pagename', 'pb', 'perm', 'post', 'post__in', 'post__not_in', 'post_format', 'post_mime_type', 'post_status', 'post_tag',
		'post_type', 'posts', 'posts_per_archive_page', 'posts_per_page', 'preview', 'robots', 's', 'search', 'second', 'sentence',
		'showposts', 'static', 'status', 'subpost', 'subpost_id', 'tag', 'tag__and', 'tag__in', 'tag__not_in', 'tag_id',
		'tag_slug__and', 'tag_slug__in', 'taxonomy', 'tb', 'term', 'terms', 'theme', 'themes', 'title', 'type', 'types', 'w',
		'withcomments', 'withoutcomments', 'year', 'wp_theme', 'wp_template_part_area',
	);

	public const LABELS = array(
		'name', 'singular_name', 'search_items', 'popular_items', 'all_items', 'parent_item', 'parent_item_colon', 'name_field_description',
		'slug_field_description', 'parent_field_description', 'desc_field_description', 'edit_item', 'view_item', 'update_item',
		'add_new_item', 'new_item_name', 'separate_items_with_commas', 'add_or_remove_items', 'choose_from_most_used', 'not_found',
		'no_terms', 'filter_by_item', 'items_list_navigation', 'items_list', 'most_used', 'back_to_items', 'menu_name',
	);

	public function slug(): string {
		return 'taxonomies';
	}

	public function post_type(): string {
		return PostTypes::TAXONOMY;
	}

	public function label(): string {
		return __( 'Taxonomy', 'nsol-custom-fields' );
	}

	public function plural_label(): string {
		return __( 'Taxonomies', 'nsol-custom-fields' );
	}

	public function identifier(): string {
		return 'key';
	}

	public function sections(): array {
		$types = array();
		if ( function_exists( 'get_post_types' ) ) {
			foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
				if ( ! in_array( $type->name, PostTypes::internal(), true ) ) {
					$types[ $type->name ] = $type->labels->singular_name . ' (' . $type->name . ')';
				}
			}
		}
		return array(
			array(
				'id'     => 'general',
				'label'  => __( 'General', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'key', 'label' => __( 'Taxonomy key', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 32, 'reject_long' => true, 'default' => '', 'instructions' => __( 'Lowercase letters, numbers, dashes and underscores; at most 32 characters.', 'nsol-custom-fields' ) ),
					array( 'name' => 'plural', 'label' => __( 'Plural label', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'singular', 'label' => __( 'Singular label', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'description', 'label' => __( 'Description', 'nsol-custom-fields' ), 'kind' => 'textarea', 'default' => '' ),
					array( 'name' => 'post_types', 'label' => __( 'Used by', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'choices' => $types, 'default' => array( 'post' ) ),
					array( 'name' => 'hierarchical', 'label' => __( 'Hierarchical (like categories)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
				),
			),
			array(
				'id'     => 'visibility',
				'label'  => __( 'Visibility', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'public', 'label' => __( 'Public', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'publicly_queryable', 'label' => __( 'Publicly queryable', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_ui', 'label' => __( 'Show in the admin', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_in_menu', 'label' => __( 'Show in the admin menu', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_in_nav_menus', 'label' => __( 'Available in navigation menus', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_in_rest', 'label' => __( 'Show in REST API (needed for the block editor)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rest_base', 'label' => __( 'REST base', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 40, 'default' => '' ),
					array( 'name' => 'show_admin_column', 'label' => __( 'Show a column in post lists', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_in_quick_edit', 'label' => __( 'Show in quick edit', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'show_tagcloud', 'label' => __( 'Allow in tag cloud widgets', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
				),
			),
			array(
				'id'     => 'urls',
				'label'  => __( 'URLs', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'rewrite_enabled', 'label' => __( 'Pretty permalinks', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rewrite_slug', 'label' => __( 'Permalink slug', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 60, 'default' => '', 'instructions' => __( 'Leave blank to use the key.', 'nsol-custom-fields' ) ),
					array( 'name' => 'rewrite_with_front', 'label' => __( 'Prepend the front base of the permalink structure', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
					array( 'name' => 'rewrite_hierarchical', 'label' => __( 'Include parent terms in the URL', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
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
		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,32}$/', $key ) ) {
			return new \WP_Error( 'nsol_def_key', __( 'The taxonomy key must be 1 to 32 characters: lowercase letters, numbers, dashes and underscores.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( in_array( $key, self::RESERVED, true ) || 0 === strpos( $key, 'nsol_' ) ) {
			/* translators: %s: taxonomy key */
			return new \WP_Error( 'nsol_def_reserved', sprintf( __( '"%s" is reserved by WordPress or this plugin. Choose another key.', 'nsol-custom-fields' ), $key ), array( 'status' => 400 ) );
		}
		if ( ! empty( $context['is_new'] ) && empty( $context['local'] ) && function_exists( 'taxonomy_exists' ) && taxonomy_exists( $key ) ) {
			/* translators: %s: taxonomy key */
			return new \WP_Error( 'nsol_def_exists', sprintf( __( 'A taxonomy "%s" is already registered by WordPress or another plugin.', 'nsol-custom-fields' ), $key ), array( 'status' => 409 ) );
		}
		return null;
	}
}
