<?php
namespace Nsol\CustomFields\Content\Kinds;

use Nsol\CustomFields\Content\MenuIcon;
use Nsol\CustomFields\Storage\PostTypes;

defined( 'ABSPATH' ) || exit;

final class OptionsPageKind extends AbstractKind {

	/** Admin menus a page can be added beneath. */
	public const CORE_PARENTS = array(
		'index.php'               => 'Dashboard',
		'edit.php'                => 'Posts',
		'upload.php'              => 'Media',
		'edit.php?post_type=page' => 'Pages',
		'edit-comments.php'       => 'Comments',
		'themes.php'              => 'Appearance',
		'plugins.php'             => 'Plugins',
		'users.php'               => 'Users',
		'tools.php'               => 'Tools',
		'options-general.php'     => 'Settings',
	);

	public function slug(): string {
		return 'options-pages';
	}

	public function post_type(): string {
		return PostTypes::OPTIONS_PAGE;
	}

	public function label(): string {
		return __( 'Options Page', 'nsol-custom-fields' );
	}

	public function plural_label(): string {
		return __( 'Options Pages', 'nsol-custom-fields' );
	}

	public function identifier(): string {
		return 'slug';
	}

	public function title_of( array $def ): string {
		return (string) ( '' !== ( $def['menu_title'] ?? '' ) ? $def['menu_title'] : ( $def['page_title'] ?? '' ) );
	}

	public function sections(): array {
		$suggestions = array(
			'index.php'               => __( 'Dashboard', 'nsol-custom-fields' ),
			'edit.php'                => __( 'Posts', 'nsol-custom-fields' ),
			'upload.php'              => __( 'Media', 'nsol-custom-fields' ),
			'edit.php?post_type=page' => __( 'Pages', 'nsol-custom-fields' ),
			'edit-comments.php'       => __( 'Comments', 'nsol-custom-fields' ),
			'themes.php'              => __( 'Appearance', 'nsol-custom-fields' ),
			'plugins.php'             => __( 'Plugins', 'nsol-custom-fields' ),
			'users.php'               => __( 'Users', 'nsol-custom-fields' ),
			'tools.php'               => __( 'Tools', 'nsol-custom-fields' ),
			'options-general.php'     => __( 'Settings', 'nsol-custom-fields' ),
		);
		return array(
			array(
				'id'     => 'general',
				'label'  => __( 'General', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'slug', 'label' => __( 'Menu slug', 'nsol-custom-fields' ), 'kind' => 'slug', 'max' => 64, 'reject_long' => true, 'default' => '', 'instructions' => __( 'Used in the page URL. Lowercase letters, numbers, dashes and underscores.', 'nsol-custom-fields' ) ),
					array( 'name' => 'page_title', 'label' => __( 'Page title', 'nsol-custom-fields' ), 'kind' => 'text', 'required' => true, 'default' => '' ),
					array( 'name' => 'menu_title', 'label' => __( 'Menu label', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => __( 'Leave blank to use the page title.', 'nsol-custom-fields' ) ),
					array( 'name' => 'description', 'label' => __( 'Intro text', 'nsol-custom-fields' ), 'kind' => 'textarea', 'default' => '', 'instructions' => __( 'Shown under the page title.', 'nsol-custom-fields' ) ),
					array( 'name' => 'updated_message', 'label' => __( 'Saved message', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => __( 'Leave blank for "Options saved."', 'nsol-custom-fields' ) ),
				),
			),
			array(
				'id'     => 'menu',
				'label'  => __( 'Menu', 'nsol-custom-fields' ),
				'fields' => array(
					array( 'name' => 'parent_slug', 'label' => __( 'Parent menu', 'nsol-custom-fields' ), 'kind' => 'text', 'max' => 100, 'default' => '', 'suggestions' => $suggestions, 'instructions' => __( 'Leave blank for a top level menu. Enter the slug of another options page to make this a sub page (nested section), or an admin menu such as options-general.php.', 'nsol-custom-fields' ) ),
					array( 'name' => 'redirect', 'label' => __( 'Redirect to the first sub page', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false, 'instructions' => __( 'For a top level page that only groups its sub pages.', 'nsol-custom-fields' ) ),
					array( 'name' => 'menu_icon', 'label' => __( 'Menu icon', 'nsol-custom-fields' ), 'kind' => 'icon', 'max' => 62000, 'default' => 'dashicons-admin-generic', 'instructions' => __( 'Top level pages only. A Dashicons class, an image URL or an inline base64 SVG.', 'nsol-custom-fields' ) ),
					array( 'name' => 'menu_position', 'label' => __( 'Menu position', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '' ),
					array( 'name' => 'capability', 'label' => __( 'Required capability', 'nsol-custom-fields' ), 'kind' => 'text', 'max' => 64, 'default' => 'manage_options', 'instructions' => __( 'Who can open and save this page, for example manage_options or edit_theme_options.', 'nsol-custom-fields' ) ),
				),
			),
		);
	}

	protected function validate( array $def, array $context ): ?\WP_Error {
		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,64}$/', $def['slug'] ) ) {
			return new \WP_Error( 'nsol_def_slug', __( 'The menu slug may only contain lowercase letters, numbers, dashes and underscores.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( 0 === strpos( $def['slug'], 'nsol-custom-fields' ) ) {
			return new \WP_Error( 'nsol_def_reserved', __( 'Menu slugs starting with "nsol-custom-fields" are used by this plugin.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( '' === $def['capability'] ) {
			$def['capability'] = 'manage_options';
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9_]{1,64}$/', $def['capability'] ) ) {
			return new \WP_Error( 'nsol_def_capability', __( 'The capability may only contain letters, numbers and underscores.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( '' !== $def['parent_slug'] && 1 !== preg_match( '/^[A-Za-z0-9_.?=&%-]{1,100}$/', $def['parent_slug'] ) ) {
			return new \WP_Error( 'nsol_def_parent', __( 'The parent menu is not a valid menu slug.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( $def['parent_slug'] === $def['slug'] ) {
			return new \WP_Error( 'nsol_def_parent', __( 'A page cannot be its own parent.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( ! MenuIcon::is_valid( $def['menu_icon'] ) ) {
			return new \WP_Error( 'nsol_def_icon', __( 'The menu icon must be a Dashicons class, an http(s) URL or an inline base64 SVG.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		return null;
	}
}
