<?php
/**
 * Public functions for registering content from code. The rest of the developer API arrives with Phase 6.
 *
 * Call these on `nsol/init` (or earlier, for example while your theme's functions.php loads). Everything registered
 * here lives in code, is read-only in the admin, and wins over a definition with the same name stored in the database.
 *
 * @package Nsol\CustomFields
 */

use Nsol\CustomFields\Blocks\BlockRegistry;
use Nsol\CustomFields\Blocks\JsonBlockLoader;
use Nsol\CustomFields\Content\Bootstrap;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Content\PostTypeRegistrar;
use Nsol\CustomFields\Content\TaxonomyRegistrar;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'nsol_register_block' ) ) {
	/**
	 * Register a block with fields.
	 *
	 * ```php
	 * nsol_register_block( array(
	 *     'name'            => 'testimonial',          // required: lowercase letters, numbers, dashes
	 *     'title'           => 'Testimonial',          // required
	 *     'namespace'       => 'acme',                 // default "nsol"
	 *     'description'     => 'A quote with a name.',
	 *     'category'        => 'text',                 // text, media, design, widgets, theme, embed
	 *     'icon'            => 'format-quote',         // Dashicons name
	 *     'keywords'        => 'quote, review',
	 *     'mode'            => 'preview',              // preview, edit or auto
	 *     'render_template' => __DIR__ . '/blocks/testimonial.php',   // absolute path, or relative to the theme
	 *     'render_callback' => 'my_render_function',   // alternative to a template
	 *     'jsx'             => false,                  // allow inner blocks
	 *     'align'           => array( 'wide', 'full' ),
	 * ) );
	 * ```
	 * Assign fields by creating a field group whose location is "Block is equal to acme/testimonial".
	 *
	 * @param array<string,mixed> $config Block settings.
	 * @return true|\WP_Error
	 */
	function nsol_register_block( array $config ) {
		$def = LocalRegistry::add( 'blocks', $config );
		if ( is_wp_error( $def ) ) {
			Logger::error( 'nsol_register_block() rejected a block', array( 'error' => $def->get_error_message() ) );
			return $def;
		}
		if ( Bootstrap::registered() ) {
			BlockRegistry::register( $def );
		}
		return true;
	}
}

if ( ! function_exists( 'nsol_register_blocks_from_directory' ) ) {
	/**
	 * Register blocks from block.json files: every `{dir}/{block}/block.json` that has an `nsol` key.
	 *
	 * @param string $dir Directory holding one folder per block.
	 * @return int Number of blocks found.
	 */
	function nsol_register_blocks_from_directory( string $dir ): int {
		$before = count( LocalRegistry::all( 'blocks' ) );
		$found  = JsonBlockLoader::load_directory( $dir );
		if ( Bootstrap::registered() ) {
			foreach ( array_slice( LocalRegistry::all( 'blocks' ), $before ) as $def ) {
				BlockRegistry::register( $def );
			}
		}
		return $found;
	}
}

if ( ! function_exists( 'nsol_register_options_page' ) ) {
	/**
	 * Register an options page.
	 *
	 * ```php
	 * nsol_register_options_page( array( 'slug' => 'theme-settings', 'page_title' => 'Theme Settings', 'redirect' => true ) );
	 * nsol_register_options_page( array( 'slug' => 'theme-header', 'page_title' => 'Header', 'parent_slug' => 'theme-settings' ) );
	 * ```
	 * Assign fields with a field group whose location is "Options Page is equal to theme-settings".
	 *
	 * @param array<string,mixed> $config Options page settings.
	 * @return true|\WP_Error
	 */
	function nsol_register_options_page( array $config ) {
		$def = LocalRegistry::add( 'options-pages', $config );
		if ( is_wp_error( $def ) ) {
			Logger::error( 'nsol_register_options_page() rejected a page', array( 'error' => $def->get_error_message() ) );
			return $def;
		}
		if ( did_action( 'admin_menu' ) ) {
			Logger::warning( 'Options page registered after the admin menu was built; it will appear on the next request', array( 'slug' => $def['slug'] ) );
		}
		return true;
	}
}

if ( ! function_exists( 'nsol_register_post_type' ) ) {
	/**
	 * Register a custom post type with the same settings as the admin form (key, singular, plural, supports, ...).
	 *
	 * @param array<string,mixed> $config Post type settings.
	 * @return true|\WP_Error
	 */
	function nsol_register_post_type( array $config ) {
		$def = LocalRegistry::add( 'post-types', $config );
		if ( is_wp_error( $def ) ) {
			Logger::error( 'nsol_register_post_type() rejected a post type', array( 'error' => $def->get_error_message() ) );
			return $def;
		}
		if ( Bootstrap::registered() && ! post_type_exists( $def['key'] ) ) {
			register_post_type( $def['key'], PostTypeRegistrar::args( $def ) );
		}
		return true;
	}
}

if ( ! function_exists( 'nsol_register_taxonomy' ) ) {
	/**
	 * Register a custom taxonomy with the same settings as the admin form (key, singular, plural, post_types, ...).
	 *
	 * @param array<string,mixed> $config Taxonomy settings.
	 * @return true|\WP_Error
	 */
	function nsol_register_taxonomy( array $config ) {
		$def = LocalRegistry::add( 'taxonomies', $config );
		if ( is_wp_error( $def ) ) {
			Logger::error( 'nsol_register_taxonomy() rejected a taxonomy', array( 'error' => $def->get_error_message() ) );
			return $def;
		}
		if ( Bootstrap::registered() && ! taxonomy_exists( $def['key'] ) ) {
			register_taxonomy( $def['key'], $def['post_types'], TaxonomyRegistrar::args( $def ) );
		}
		return true;
	}
}
