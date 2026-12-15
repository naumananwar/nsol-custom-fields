<?php
/**
 * Options pages: admin menus, rendering and saving of the field groups assigned to them.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Admin\ErrorBag;
use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Admin\ScreenSupport;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Values are stored in wp_options with the `nsol_opt_` prefix (never autoloaded), read with
 * `Values::get( $name, 'option' )`.
 */
final class OptionsPages {

	public const ACTION = 'nsol_cf_save_options';

	/** @var array<string,string> hook suffix => page slug */
	private array $hooks = array();

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** @return array<string,array<string,mixed>> */
	public static function definitions(): array {
		return ( new DefinitionRepository( KindRegistry::options_pages() ) )->active();
	}

	public function register_menus(): void {
		$entries = OptionsMenuPlanner::plan( self::definitions() );
		foreach ( $entries as $entry ) {
			$def      = $entry['def'];
			$slug     = $entry['slug'];
			$cap      = '' !== $def['capability'] ? $def['capability'] : 'manage_options';
			$title    = $def['page_title'];
			$menu     = '' !== $def['menu_title'] ? $def['menu_title'] : $def['page_title'];
			$callback = fn() => $this->render( $slug );

			if ( $entry['orphan'] ) {
				Logger::warning( 'Options page parent not found; shown at the top level', array( 'slug' => $slug, 'parent' => $def['parent_slug'] ) );
			}

			if ( null === $entry['parent'] ) {
				$hook = add_menu_page( $title, $menu, $cap, $slug, $callback, '' !== $def['menu_icon'] ? $def['menu_icon'] : 'dashicons-admin-generic', '' === $def['menu_position'] ? null : (int) $def['menu_position'] );
			} else {
				$hook = add_submenu_page( $entry['parent'], $title, $menu, $cap, $slug, $callback );
			}
			if ( $hook ) {
				$this->hooks[ $hook ] = $slug;
			}

			if ( null !== $entry['redirect_to'] ) {
				$target = $entry['redirect_to'];
				// The top level entry only groups its sub pages: send visitors straight to the first one.
				add_action(
					'load-' . $hook,
					static function () use ( $target ): void {
						wp_safe_redirect( admin_url( 'admin.php?page=' . rawurlencode( $target ) ) );
						exit;
					}
				);
				remove_submenu_page( $slug, $slug );
			}
		}
	}

	public function enqueue( string $hook_suffix ): void {
		if ( ! isset( $this->hooks[ $hook_suffix ] ) ) {
			return;
		}
		FieldAssets::enqueue_for_groups( Registry::groups_for_context( ContextBuilder::for_options_page( $this->hooks[ $hook_suffix ] ) ) );
	}

	/**
	 * Echo one options page.
	 */
	public function render( string $slug ): void {
		$def = self::definitions()[ $slug ] ?? null;
		if ( null === $def || ! current_user_can( $def['capability'] ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_options_page( $slug ) );
		$errors = ErrorBag::take( 'options:' . $slug );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$saved = isset( $_GET['nsol_saved'] ) ? absint( $_GET['nsol_saved'] ) : null;

		echo '<div class="wrap nsol-cf nsol-cf-options">';
		echo '<h1>' . esc_html( $def['page_title'] ) . '</h1>';
		if ( '' !== $def['description'] ) {
			echo '<p class="description">' . esc_html( $def['description'] ) . '</p>';
		}
		if ( 1 === $saved && ! $errors ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( '' !== $def['updated_message'] ? $def['updated_message'] : __( 'Options saved.', 'nsol-custom-fields' ) ) . '</p></div>';
		}
		if ( $errors ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Some options were not saved:', 'nsol-custom-fields' ) . '</p><ul>';
			foreach ( $errors as $message ) {
				foreach ( explode( "\n", $message ) as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
			}
			echo '</ul></div>';
		}

		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'No field groups are assigned to this page yet.', 'nsol-custom-fields' ) . '</p>';
			if ( current_user_can( \Nsol\CustomFields\Core\Capabilities::manage() ) ) {
				/* translators: %s: options page slug */
				echo '<p class="description">' . esc_html( sprintf( __( 'Create a field group whose location is "Options Page is equal to %s".', 'nsol-custom-fields' ), $slug ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::FIELD_GROUPS_SLUG ) ) . '">' . esc_html__( 'Field Groups', 'nsol-custom-fields' ) . '</a></p>';
			}
			echo '</div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="nsol_cf_page" value="' . esc_attr( $slug ) . '" />';
		wp_nonce_field( self::ACTION . '_' . $slug );
		echo '<div class="nsol-cf-options__groups">';
		ScreenSupport::render_groups( $groups, new ObjectRef( ObjectRef::OPTION ), $errors );
		echo '</div>';
		submit_button();
		echo '</form></div>';
	}

	public function handle_save(): void {
		$slug = isset( $_POST['nsol_cf_page'] ) && is_string( $_POST['nsol_cf_page'] ) ? sanitize_key( wp_unslash( $_POST['nsol_cf_page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified below.
		$def  = '' !== $slug ? ( self::definitions()[ $slug ] ?? null ) : null;
		if ( null === $def ) {
			wp_die( esc_html__( 'Unknown options page.', 'nsol-custom-fields' ), 404 );
		}
		if ( ! current_user_can( $def['capability'] ) ) {
			wp_die( esc_html__( 'You do not have permission to save this page.', 'nsol-custom-fields' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $slug );

		$result = ObjectSaver::save( new ObjectRef( ObjectRef::OPTION ), Registry::groups_for_context( ContextBuilder::for_options_page( $slug ) ), ScreenSupport::posted_input() );
		ErrorBag::remember( 'options:' . $slug, $result['errors'] );

		$back = wp_get_referer();
		$back = $back ? remove_query_arg( 'nsol_saved', $back ) : admin_url( 'admin.php?page=' . rawurlencode( $slug ) );
		wp_safe_redirect( add_query_arg( 'nsol_saved', $result['errors'] ? 0 : 1, $back ) );
		exit;
	}
}
