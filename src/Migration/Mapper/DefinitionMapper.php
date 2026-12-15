<?php
/**
 * ACF post types, taxonomies and options pages -> the raw settings of this plugin's definitions.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Mapper;

defined( 'ABSPATH' ) || exit;

final class DefinitionMapper {

	/** Settings handled here or too internal to report. */
	private const POST_TYPE_KNOWN = array(
		'key', 'title', 'active', 'ID', 'menu_order', 'post_type', 'labels', 'description', 'public', 'publicly_queryable', 'exclude_from_search',
		'hierarchical', 'show_ui', 'show_in_menu', 'show_in_rest', 'rest_base', 'menu_position', 'menu_icon', 'supports', 'taxonomies',
		'has_archive', 'has_archive_slug', 'rewrite', 'rename_capabilities', 'singular_capability_name', 'plural_capability_name',
		'can_export', 'delete_with_user', 'advanced_configuration', 'import_source', 'import_date', '_origin', 'modified',
	);

	private const TAXONOMY_KNOWN = array(
		'key', 'title', 'active', 'ID', 'menu_order', 'taxonomy', 'object_type', 'labels', 'description', 'public', 'publicly_queryable', 'hierarchical',
		'show_ui', 'show_in_menu', 'show_in_nav_menus', 'show_in_rest', 'rest_base', 'show_admin_column', 'show_in_quick_edit', 'show_tagcloud',
		'rewrite', 'advanced_configuration', 'import_source', 'import_date', '_origin', 'modified',
	);

	/** ACF's own defaults for settings this plugin has no equivalent for: not worth reporting while unchanged. */
	private const POST_TYPE_DEFAULTS = array(
		'query_var' => 'post_type_key', 'query_var_name' => '', 'rest_namespace' => 'wp/v2', 'rest_controller_class' => 'WP_REST_Posts_Controller',
		'show_in_admin_bar' => true, 'show_in_nav_menus' => true, 'admin_menu_parent' => '', 'register_meta_box_cb' => '', 'enter_title_here' => '',
		'allow_ai_access' => false, 'ai_description' => '',
	);

	private const TAXONOMY_DEFAULTS = array(
		'query_var' => 'taxonomy_key', 'query_var_name' => '', 'rest_namespace' => 'wp/v2', 'rest_controller_class' => 'WP_REST_Terms_Controller',
		'meta_box' => 'default', 'meta_box_cb' => '', 'meta_box_sanitize_cb' => '', 'sort' => null, 'allow_ai_access' => false, 'ai_description' => '',
		'default_term' => array(), 'capabilities' => array(),
	);

	/**
	 * @param array<string,mixed> $acf ACF post type.
	 * @return array{def:array<string,mixed>,notes:string[]}
	 */
	public static function post_type( array $acf ): array {
		$labels  = is_array( $acf['labels'] ?? null ) ? $acf['labels'] : array();
		$title   = (string) ( $acf['title'] ?? $acf['post_type'] ?? '' );
		$rewrite = is_array( $acf['rewrite'] ?? null ) ? $acf['rewrite'] : array();
		$notes   = array();
		$mode    = (string) ( $rewrite['permalink_rewrite'] ?? 'post_type_key' );

		$archive = 'none';
		if ( ! empty( $acf['has_archive'] ) ) {
			$archive = '' !== trim( (string) ( $acf['has_archive_slug'] ?? '' ) ) ? 'custom' : 'default';
		}
		$def = array(
			'key'                 => (string) ( $acf['post_type'] ?? '' ),
			'singular'            => '' !== (string) ( $labels['singular_name'] ?? '' ) ? (string) $labels['singular_name'] : $title,
			'plural'              => '' !== (string) ( $labels['name'] ?? '' ) ? (string) $labels['name'] : $title,
			'description'         => (string) ( $acf['description'] ?? '' ),
			'public'              => self::bool( $acf, 'public', true ),
			'publicly_queryable'  => self::bool( $acf, 'publicly_queryable', true ),
			'exclude_from_search' => self::bool( $acf, 'exclude_from_search', false ),
			'hierarchical'        => self::bool( $acf, 'hierarchical', false ),
			'show_ui'             => self::bool( $acf, 'show_ui', true ),
			'show_in_rest'        => self::bool( $acf, 'show_in_rest', true ),
			'rest_base'           => (string) ( $acf['rest_base'] ?? '' ),
			'show_in_menu'        => self::bool( $acf, 'show_in_menu', true ),
			'menu_position'       => is_numeric( $acf['menu_position'] ?? null ) ? (int) $acf['menu_position'] : '',
			'menu_icon'           => self::icon( $acf['menu_icon'] ?? '', $notes ),
			'supports'            => array_values( array_map( 'strval', (array) ( $acf['supports'] ?? array() ) ) ),
			'taxonomies'          => array_values( array_map( 'strval', (array) ( $acf['taxonomies'] ?? array() ) ) ),
			'has_archive'         => $archive,
			'archive_slug'        => 'custom' === $archive ? sanitize_title( (string) $acf['has_archive_slug'] ) : '',
			'rewrite_enabled'     => 'no_permalink' !== $mode,
			'rewrite_slug'        => 'custom_permalink' === $mode ? sanitize_title( (string) ( $rewrite['slug'] ?? '' ) ) : '',
			'rewrite_with_front'  => ! isset( $rewrite['with_front'] ) || (bool) $rewrite['with_front'],
			'rewrite_feeds'       => ! empty( $rewrite['feeds'] ),
			'rewrite_pages'       => ! isset( $rewrite['pages'] ) || (bool) $rewrite['pages'],
			'capability_type'     => ! empty( $acf['rename_capabilities'] ) && '' !== (string) ( $acf['singular_capability_name'] ?? '' ) ? sanitize_key( (string) $acf['singular_capability_name'] ) : 'post',
			'can_export'          => self::bool( $acf, 'can_export', true ),
			'delete_with_user'    => self::bool( $acf, 'delete_with_user', false ),
			'labels'              => array_filter( array_diff_key( array_map( 'strval', array_filter( $labels, 'is_scalar' ) ), array( 'name' => 1, 'singular_name' => 1 ) ), static fn( $v ) => '' !== $v ) + array_filter( array( 'name' => (string) ( $labels['name'] ?? '' ), 'singular_name' => (string) ( $labels['singular_name'] ?? '' ) ) ),
		);
		if ( 'custom' === $archive && '' === $def['archive_slug'] ) {
			$def['has_archive'] = 'default';
		}
		if ( ! empty( $acf['rename_capabilities'] ) ) {
			$def['map_meta_cap'] = true;
		}
		foreach ( self::unsupported( $acf, self::POST_TYPE_KNOWN, self::POST_TYPE_DEFAULTS ) as $setting ) {
			$notes[] = sprintf( 'The post type setting "%s" is not supported and was not imported.', $setting );
		}
		return array( 'def' => $def, 'notes' => $notes );
	}

	/**
	 * @param array<string,mixed> $acf ACF taxonomy.
	 * @return array{def:array<string,mixed>,notes:string[]}
	 */
	public static function taxonomy( array $acf ): array {
		$labels  = is_array( $acf['labels'] ?? null ) ? $acf['labels'] : array();
		$title   = (string) ( $acf['title'] ?? $acf['taxonomy'] ?? '' );
		$rewrite = is_array( $acf['rewrite'] ?? null ) ? $acf['rewrite'] : array();
		$mode    = (string) ( $rewrite['permalink_rewrite'] ?? 'taxonomy_key' );
		$notes   = array();

		$def = array(
			'key'                  => (string) ( $acf['taxonomy'] ?? '' ),
			'singular'             => '' !== (string) ( $labels['singular_name'] ?? '' ) ? (string) $labels['singular_name'] : $title,
			'plural'               => '' !== (string) ( $labels['name'] ?? '' ) ? (string) $labels['name'] : $title,
			'description'          => (string) ( $acf['description'] ?? '' ),
			'post_types'           => array_values( array_map( 'strval', (array) ( $acf['object_type'] ?? array() ) ) ),
			'hierarchical'         => self::bool( $acf, 'hierarchical', false ),
			'public'               => self::bool( $acf, 'public', true ),
			'publicly_queryable'   => self::bool( $acf, 'publicly_queryable', true ),
			'show_ui'              => self::bool( $acf, 'show_ui', true ),
			'show_in_menu'         => self::bool( $acf, 'show_in_menu', true ),
			'show_in_nav_menus'    => self::bool( $acf, 'show_in_nav_menus', true ),
			'show_in_rest'         => self::bool( $acf, 'show_in_rest', true ),
			'rest_base'            => (string) ( $acf['rest_base'] ?? '' ),
			'show_admin_column'    => self::bool( $acf, 'show_admin_column', false ),
			'show_in_quick_edit'   => self::bool( $acf, 'show_in_quick_edit', true ),
			'show_tagcloud'        => self::bool( $acf, 'show_tagcloud', true ),
			'rewrite_enabled'      => 'no_permalink' !== $mode,
			'rewrite_slug'         => 'custom_permalink' === $mode ? sanitize_title( (string) ( $rewrite['slug'] ?? '' ) ) : '',
			'rewrite_with_front'   => ! isset( $rewrite['with_front'] ) || (bool) $rewrite['with_front'],
			'rewrite_hierarchical' => ! empty( $rewrite['rewrite_hierarchical'] ),
			'labels'               => array_filter( array_map( 'strval', array_filter( $labels, 'is_scalar' ) ), static fn( $v ) => '' !== $v ),
		);
		foreach ( self::unsupported( $acf, self::TAXONOMY_KNOWN, self::TAXONOMY_DEFAULTS ) as $setting ) {
			$notes[] = sprintf( 'The taxonomy setting "%s" is not supported and was not imported.', $setting );
		}
		return array( 'def' => $def, 'notes' => $notes );
	}

	/**
	 * @param array<string,mixed> $acf ACF options page (database definition or PHP registration).
	 * @return array{def:array<string,mixed>,notes:string[]}
	 */
	public static function options_page( array $acf ): array {
		$notes  = array();
		$icon   = $acf['icon_url'] ?? ( $acf['menu_icon'] ?? '' );
		$parent = (string) ( $acf['parent_slug'] ?? '' );
		$def    = array(
			'slug'            => (string) ( $acf['menu_slug'] ?? '' ),
			'page_title'      => (string) ( $acf['page_title'] ?? $acf['title'] ?? '' ),
			'menu_title'      => (string) ( $acf['menu_title'] ?? '' ),
			'description'     => (string) ( $acf['description'] ?? '' ),
			'updated_message' => (string) ( $acf['updated_message'] ?? '' ),
			'parent_slug'     => 'none' === $parent ? '' : $parent,
			'redirect'        => ! empty( $acf['redirect'] ),
			'menu_icon'       => self::icon( $icon, $notes ) ?: 'dashicons-admin-generic',
			'menu_position'   => is_numeric( $acf['position'] ?? null ) ? (int) $acf['position'] : '',
			'capability'      => '' !== (string) ( $acf['capability'] ?? '' ) ? (string) $acf['capability'] : 'manage_options',
		);
		$post_id = (string) ( $acf['post_id'] ?? 'options' );
		if ( '' !== $post_id && 'options' !== $post_id && 'option' !== $post_id ) {
			$notes[] = sprintf( 'This page saves its values under the id "%s"; only the default "options" values are migrated, so values saved under "%s" are not copied.', $post_id, $post_id );
		}
		foreach ( array( 'autoload', 'update_button', 'ID', 'key', 'title', 'active', 'menu_order', 'import_source', 'import_date', '_origin', 'menu_slug', 'page_title', 'menu_title', 'parent_slug', 'redirect', 'icon_url', 'menu_icon', 'position', 'capability', 'updated_message', 'description', 'post_id', 'modified', 'slug' ) as $_known ) {
			unset( $acf[ $_known ] );
		}
		foreach ( self::unsupported( $acf, array() ) as $setting ) {
			$notes[] = sprintf( 'The options page setting "%s" is not supported and was not imported.', $setting );
		}
		return array( 'def' => $def, 'notes' => $notes );
	}

	/**
	 * @param array<string,mixed> $acf     ACF settings.
	 * @param string              $default Default when the key is absent.
	 */
	private static function bool( array $acf, string $key, bool $default ): bool {
		return array_key_exists( $key, $acf ) ? (bool) filter_var( $acf[ $key ], FILTER_VALIDATE_BOOLEAN ) : $default;
	}

	/**
	 * ACF 6 stores a menu icon as ['type' => dashicons|url|media_library, 'value' => ...] or as a plain string.
	 *
	 * @param mixed    $icon  ACF value.
	 * @param string[] $notes Notes (by reference).
	 */
	private static function icon( $icon, array &$notes ): string {
		if ( is_array( $icon ) ) {
			$value = (string) ( $icon['value'] ?? '' );
			if ( 'media_library' === ( $icon['type'] ?? '' ) ) {
				$url = ctype_digit( $value ) && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( (int) $value ) : '';
				if ( '' === $url ) {
					$notes[] = 'The menu icon is an image from the media library that could not be found; the default icon is used.';
				}
				return $url;
			}
			return $value;
		}
		return is_string( $icon ) ? $icon : '';
	}

	/**
	 * Settings with a value that are not in the known list.
	 *
	 * @param array<string,mixed> $acf   ACF settings.
	 * @param string[]            $known    Known setting names.
	 * @param array<string,mixed> $defaults ACF defaults that do not need a note while unchanged.
	 * @return string[]
	 */
	private static function unsupported( array $acf, array $known, array $defaults = array() ): array {
		$out = array();
		foreach ( $acf as $setting => $value ) {
			if ( in_array( $setting, $known, true ) || null === $value || '' === $value || array() === $value || false === $value || 0 === $value || '0' === $value ) {
				continue;
			}
			if ( array_key_exists( $setting, $defaults ) && $defaults[ $setting ] === $value ) {
				continue;
			}
			if ( is_array( $value ) && 0 === count( array_filter( $value, static fn( $v ) => null !== $v && '' !== $v && false !== $v && array() !== $v ) ) ) {
				continue; // An array of empty values (ACF's default_term, capabilities ...).
			}
			if ( 'default_term' === $setting && is_array( $value ) && empty( $value['default_term_enabled'] ) ) {
				continue;
			}
			$out[] = (string) $setting;
		}
		return $out;
	}
}
