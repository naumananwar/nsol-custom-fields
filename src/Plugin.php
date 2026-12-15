<?php
/**
 * Plugin bootstrap.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Content\Bootstrap as ContentBootstrap;
use Nsol\CustomFields\Rest\BlocksController;
use Nsol\CustomFields\Rest\BuilderController;
use Nsol\CustomFields\Rest\DefinitionsController;
use Nsol\CustomFields\Rest\RelationController;
use Nsol\CustomFields\Rest\MigrationController;
use Nsol\CustomFields\Rest\ValuesController;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Wires hooks. Kept small: features register themselves from here as phases are added.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	/**
	 * Register all hooks. Safe to call once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( PostTypes::class, 'register' ), 5 );
		ContentBootstrap::init();
		\Nsol\CustomFields\Integrations\WooCommerce\Bootstrap::init();
		\Nsol\CustomFields\Integrations\Elementor\Bootstrap::init();
		add_action( 'rest_api_init', array( new BuilderController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new DefinitionsController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new BlocksController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new RelationController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new ValuesController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new MigrationController(), 'register_routes' ) );

		// Multisite: new sites get their tables; deleted sites lose them.
		add_action( 'wp_initialize_site', array( Activator::class, 'on_new_site' ), 20 );
		add_filter( 'wpmu_drop_tables', array( $this, 'filter_drop_tables' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
			( new Admin() )->init();
		}
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'nsol-custom-fields', false, dirname( NSOL_CF_BASENAME ) . '/languages' );
	}

	/**
	 * Re-run installation when the stored schema version is behind the code (plugin updates).
	 */
	public function maybe_upgrade(): void {
		if ( Schema::needs_upgrade() ) {
			Activator::install_site();
		}
	}

	/**
	 * Include plugin tables when WordPress deletes a site.
	 *
	 * @param string[] $tables  Tables to drop.
	 * @param int      $blog_id Site being deleted.
	 * @return string[]
	 */
	public function filter_drop_tables( array $tables, int $blog_id ): array {
		global $wpdb;
		$prefix = $wpdb->get_blog_prefix( $blog_id );
		$tables[] = $prefix . 'nsol_cf_migration_runs';
		$tables[] = $prefix . 'nsol_cf_migration_ledger';
		return $tables;
	}
}
