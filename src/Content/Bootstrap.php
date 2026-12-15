<?php
/**
 * Hooks that turn definitions into registered post types, taxonomies and blocks.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Blocks\BlockRegistry;
use Nsol\CustomFields\Blocks\JsonBlockLoader;

defined( 'ABSPATH' ) || exit;

/**
 * Order on `init`:
 *   3   `nsol/init` fires: themes and plugins register definitions from code, block.json files are loaded
 *   5   internal storage types (Storage\PostTypes)
 *   6   taxonomies, post types and blocks are registered
 *   99  rewrite rules are rebuilt if a definition changed
 */
final class Bootstrap {

	private static bool $registered = false;

	public static function init(): void {
		add_action( 'init', array( self::class, 'fire_init' ), 3 );
		add_action( 'init', array( self::class, 'register' ), 6 );
		add_action( 'init', array( RewriteFlusher::class, 'maybe_flush' ), 99 );
		add_filter( 'allowed_block_types_all', array( BlockRegistry::class, 'filter_allowed' ), 10, 2 );
	}

	public static function fire_init(): void {
		// Block folders shipped with the theme: {theme}/nsol-blocks/*/block.json
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $theme_dir ) {
			JsonBlockLoader::load_directory( $theme_dir . '/nsol-blocks' );
		}
		/**
		 * Register post types, taxonomies, options pages and blocks from code here (or earlier).
		 */
		do_action( 'nsol/init' );
	}

	public static function register(): void {
		TaxonomyRegistrar::register_all();
		PostTypeRegistrar::register_all();
		BlockRegistry::register_all();
		self::$registered = true;
		do_action( 'nsol/registered' );
	}

	/** Whether the registrars already ran (code registering later has to register itself). */
	public static function registered(): bool {
		return self::$registered;
	}
}
