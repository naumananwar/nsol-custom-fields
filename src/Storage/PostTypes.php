<?php
/**
 * Internal post types that store field group and field configuration.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * `nsol_field_group` holds a group (title, settings and location rules as JSON in post_content).
 * `nsol_field` holds one field; post_parent is the group, or the parent field for nested fields.
 * Neither type is public or has its own UI; the plugin's admin pages manage them.
 */
final class PostTypes {

	public const FIELD_GROUP  = 'nsol_field_group';
	public const FIELD        = 'nsol_field';
	public const POST_TYPE    = 'nsol_post_type';
	public const TAXONOMY     = 'nsol_taxonomy';
	public const OPTIONS_PAGE = 'nsol_options_page';
	public const BLOCK        = 'nsol_block';

	/**
	 * Every internal storage type (never shown to visitors, never given field groups).
	 *
	 * @return string[]
	 */
	public static function internal(): array {
		return array( self::FIELD_GROUP, self::FIELD, self::POST_TYPE, self::TAXONOMY, self::OPTIONS_PAGE, self::BLOCK );
	}

	/**
	 * Register both types.
	 */
	public static function register(): void {
		$common = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'can_export'          => false,
			'delete_with_user'    => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		);

		register_post_type(
			self::FIELD_GROUP,
			$common + array(
				'label'    => __( 'Field Groups', 'nsol-custom-fields' ),
				'supports' => array( 'title', 'revisions' ),
			)
		);

		// One record per content definition; the definition itself is JSON in post_content.
		foreach ( array(
			self::POST_TYPE    => __( 'Post Type Definitions', 'nsol-custom-fields' ),
			self::TAXONOMY     => __( 'Taxonomy Definitions', 'nsol-custom-fields' ),
			self::OPTIONS_PAGE => __( 'Options Page Definitions', 'nsol-custom-fields' ),
			self::BLOCK        => __( 'Block Definitions', 'nsol-custom-fields' ),
		) as $type => $label ) {
			register_post_type( $type, $common + array( 'label' => $label, 'supports' => array( 'title' ) ) );
		}

		register_post_type(
			self::FIELD,
			$common + array(
				'label'        => __( 'Fields', 'nsol-custom-fields' ),
				'hierarchical' => true,
				'supports'     => array( 'title', 'page-attributes' ),
			)
		);
	}
}
