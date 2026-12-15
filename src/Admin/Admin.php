<?php
/**
 * Admin menu, asset loading and page routing.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

use Nsol\CustomFields\Admin\Pages\DashboardPage;
use Nsol\CustomFields\Admin\Pages\DefinitionsPage;
use Nsol\CustomFields\Admin\Pages\FieldGroupsPage;
use Nsol\CustomFields\Admin\Pages\ImportExportPage;
use Nsol\CustomFields\Admin\Pages\MigrationPage;
use Nsol\CustomFields\Admin\Screens\CommentScreen;
use Nsol\CustomFields\Admin\Screens\MenuItemScreen;
use Nsol\CustomFields\Admin\Screens\TermScreen;
use Nsol\CustomFields\Admin\Screens\UserScreen;
use Nsol\CustomFields\Blocks\BlockEditorAssets;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Content\OptionsPages;
use Nsol\CustomFields\Admin\Pages\SettingsPage;
use Nsol\CustomFields\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Only pages that have a working implementation are registered; further screens
 * (Field Groups, Post Types, ...) are added by the phase that builds them.
 */
final class Admin {

	public const MENU_SLUG         = 'nsol-custom-fields';
	public const FIELD_GROUPS_SLUG = 'nsol-custom-fields-groups';
	public const SETTINGS_SLUG     = 'nsol-custom-fields-settings';
	public const MIGRATION_SLUG = 'nsol-custom-fields-migration';
	public const EXPORT_SLUG    = 'nsol-custom-fields-export';

	public const DEFINITIONS_PREFIX = 'nsol-custom-fields-';

	/** @var string[] Hook suffixes of our screens, used to scope asset loading. */
	private array $screens = array();

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'in_admin_header', array( $this, 'render_topbar' ) );
		add_filter( 'plugin_action_links_' . NSOL_CF_BASENAME, array( $this, 'action_links' ) );
		( new SettingsPage() )->init();
		( new ImportExportPage() )->init();
		( new PostMetabox() )->init();
		( new UserScreen() )->init();
		( new TermScreen() )->init();
		( new CommentScreen() )->init();
		( new MenuItemScreen() )->init();
		( new OptionsPages() )->init();
		( new BlockEditorAssets() )->init();
	}

	public function register_menu(): void {
		$cap = Capabilities::manage();
		// One instance for both entries: the menu page and its first submenu item share a hook, and two different
		// objects would both be called (the dashboard would be printed twice).
		$dashboard = array( new DashboardPage(), 'render' );

		$this->screens[] = (string) add_menu_page(
			__( 'Nsol Custom Fields', 'nsol-custom-fields' ),
			__( 'Custom Fields', 'nsol-custom-fields' ),
			$cap,
			self::MENU_SLUG,
			$dashboard,
			'dashicons-forms',
			80
		);

		// First submenu entry replaces the duplicate top-level label.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard', 'nsol-custom-fields' ),
			__( 'Dashboard', 'nsol-custom-fields' ),
			$cap,
			self::MENU_SLUG,
			$dashboard
		);

		$this->screens['groups'] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Field Groups', 'nsol-custom-fields' ),
			__( 'Field Groups', 'nsol-custom-fields' ),
			$cap,
			self::FIELD_GROUPS_SLUG,
			array( new FieldGroupsPage(), 'render' )
		);

		foreach ( KindRegistry::all() as $slug => $kind ) {
			$this->screens[ 'def:' . $slug ] = (string) add_submenu_page(
				self::MENU_SLUG,
				$kind->plural_label(),
				$kind->plural_label(),
				$cap,
				self::DEFINITIONS_PREFIX . $slug,
				static fn() => DefinitionsPage::render( $slug )
			);
		}

		$this->screens['migration'] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Import / Migration', 'nsol-custom-fields' ),
			__( 'Import / Migration', 'nsol-custom-fields' ),
			$cap,
			self::MIGRATION_SLUG,
			array( new MigrationPage(), 'render' )
		);

		$this->screens['export'] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Export / Import', 'nsol-custom-fields' ),
			__( 'Export / Import', 'nsol-custom-fields' ),
			$cap,
			self::EXPORT_SLUG,
			array( new ImportExportPage(), 'render' )
		);

		$this->screens[] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'nsol-custom-fields' ),
			__( 'Settings', 'nsol-custom-fields' ),
			$cap,
			self::SETTINGS_SLUG,
			array( new SettingsPage(), 'render' )
		);
	}

	/**
	 * Load admin CSS only on this plugin's screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, $this->screens, true ) ) {
			return;
		}
		if ( isset( $this->screens['groups'] ) && $hook_suffix === $this->screens['groups'] ) {
			FieldGroupsPage::enqueue();
		}
		if ( isset( $this->screens['migration'] ) && $hook_suffix === $this->screens['migration'] ) {
			MigrationPage::enqueue();
		}
		foreach ( array_keys( KindRegistry::all() ) as $slug ) {
			if ( isset( $this->screens[ 'def:' . $slug ] ) && $hook_suffix === $this->screens[ 'def:' . $slug ] ) {
				DefinitionsPage::enqueue( $slug );
			}
		}
		wp_enqueue_style(
			'nsol-cf-admin',
			NSOL_CF_URL . 'assets/css/admin.css',
			array(),
			NSOL_CF_VERSION
		);
	}

	/**
	 * The plugin's own header on its screens: name, version and a navigation between its pages.
	 * Built from the registered submenu, so it shows exactly the pages this user can open.
	 */
	public function render_topbar(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->id, $this->screens, true ) ) {
			return;
		}
		global $submenu, $plugin_page;
		$items   = isset( $submenu[ self::MENU_SLUG ] ) && is_array( $submenu[ self::MENU_SLUG ] ) ? $submenu[ self::MENU_SLUG ] : array();
		$current = is_string( $plugin_page ) ? $plugin_page : '';
		$icons   = array(
			self::MENU_SLUG                       => 'dashicons-dashboard',
			self::FIELD_GROUPS_SLUG               => 'dashicons-forms',
			self::DEFINITIONS_PREFIX . 'post-types'    => 'dashicons-admin-post',
			self::DEFINITIONS_PREFIX . 'taxonomies'    => 'dashicons-tag',
			self::DEFINITIONS_PREFIX . 'options-pages' => 'dashicons-admin-settings',
			self::DEFINITIONS_PREFIX . 'blocks'        => 'dashicons-block-default',
			self::MIGRATION_SLUG                  => 'dashicons-migrate',
			self::EXPORT_SLUG                     => 'dashicons-database-export',
			self::SETTINGS_SLUG                   => 'dashicons-admin-generic',
		);
		?>
		<div class="nsol-cf-topbar">
			<a class="nsol-cf-topbar__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>">
				<span class="nsol-cf-topbar__logo" aria-hidden="true"><span class="dashicons dashicons-forms"></span></span>
				<?php esc_html_e( 'Nsol Custom Fields', 'nsol-custom-fields' ); ?>
				<span class="nsol-cf-topbar__version"><?php echo esc_html( NSOL_CF_VERSION ); ?></span>
			</a>
			<nav class="nsol-cf-topbar__nav" aria-label="<?php esc_attr_e( 'Custom Fields pages', 'nsol-custom-fields' ); ?>">
				<?php
				foreach ( $items as $item ) {
					$slug = (string) ( $item[2] ?? '' );
					if ( '' === $slug || ! current_user_can( (string) ( $item[1] ?? 'manage_options' ) ) ) {
						continue;
					}
					printf(
						'<a href="%1$s"%2$s><span class="dashicons %3$s" aria-hidden="true"></span>%4$s</a>',
						esc_url( admin_url( 'admin.php?page=' . $slug ) ),
						$slug === $current ? ' aria-current="page"' : '',
						esc_attr( $icons[ $slug ] ?? 'dashicons-admin-page' ),
						esc_html( wp_strip_all_tags( (string) $item[0] ) )
					);
				}
				?>
			</nav>
		</div>
		<?php
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'nsol-custom-fields' ) . '</a>' );
		return $links;
	}
}
