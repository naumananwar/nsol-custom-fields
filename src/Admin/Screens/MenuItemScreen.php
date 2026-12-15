<?php
/**
 * Field groups on each item of the navigation menu editor.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Screens;

use Nsol\CustomFields\Admin\ErrorBag;
use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Admin\ScreenSupport;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Every menu item is a post, so values are stored as post meta. Inputs are named per item
 * (`nsol_cf_menu[ITEM][field_key]`) because one form holds all the items.
 */
final class MenuItemScreen {

	public const NONCE_ACTION = 'nsol_cf_save_menu_item';
	public const NONCE_FIELD  = 'nsol_cf_menu_nonce';
	public const INPUT        = 'nsol_cf_menu';

	public function init(): void {
		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'render' ), 10, 4 );
		add_action( 'wp_update_nav_menu_item', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_notices', static fn() => ErrorBag::notice( 'menu' ) );
	}

	/**
	 * @param int       $item_id   Menu item post ID.
	 * @param \WP_Post  $menu_item Menu item.
	 * @param int       $depth     Depth in the menu (0 = top level).
	 */
	public function render( $item_id, $menu_item = null, $depth = 0 ): void {
		$item_id = (int) $item_id;
		$groups  = Registry::groups_for_context( ContextBuilder::for_menu_item( $item_id, (int) $depth, $this->menu_id( $item_id ) ) );
		if ( ! $groups ) {
			return;
		}
		FieldAssets::enqueue_for_groups( $groups );
		printf( '<input type="hidden" name="%s[%d]" value="%s" />', esc_attr( self::NONCE_FIELD ), $item_id, esc_attr( wp_create_nonce( self::NONCE_ACTION . $item_id ) ) );
		echo '<div class="nsol-cf-screen nsol-cf-screen--menu description-wide">';
		ScreenSupport::render_groups( $groups, new ObjectRef( ObjectRef::POST, $item_id ), ErrorBag::take( 'menu' ), self::INPUT . '[' . $item_id . ']', false );
		echo '</div>';
	}

	/**
	 * @param int $menu_id      Menu term ID.
	 * @param int $menu_item_id Menu item post ID.
	 */
	public function save( $menu_id, $menu_item_id ): void {
		$menu_id      = (int) $menu_id;
		$menu_item_id = (int) $menu_item_id;
		$nonces       = isset( $_POST[ self::NONCE_FIELD ] ) && is_array( $_POST[ self::NONCE_FIELD ] ) ? wp_unslash( $_POST[ self::NONCE_FIELD ] ) : array(); // phpcs:ignore WordPress.Security -- verified per item just below.
		$nonce        = isset( $nonces[ $menu_item_id ] ) && is_string( $nonces[ $menu_item_id ] ) ? sanitize_text_field( $nonces[ $menu_item_id ] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION . $menu_item_id ) || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$all   = ScreenSupport::posted_input( self::INPUT );
		$input = isset( $all[ $menu_item_id ] ) && is_array( $all[ $menu_item_id ] ) ? $all[ $menu_item_id ] : array();
		$depth = $this->depth( $menu_item_id );

		$result = ObjectSaver::save(
			new ObjectRef( ObjectRef::POST, $menu_item_id ),
			Registry::groups_for_context( ContextBuilder::for_menu_item( $menu_item_id, $depth, $menu_id ) ),
			$input
		);
		ErrorBag::remember( 'menu', $result['errors'] );
	}

	private function menu_id( int $item_id ): int {
		global $nav_menu_selected_id;
		if ( ! empty( $nav_menu_selected_id ) ) {
			return (int) $nav_menu_selected_id;
		}
		$terms = wp_get_object_terms( $item_id, 'nav_menu', array( 'fields' => 'ids' ) );
		return ( ! is_wp_error( $terms ) && $terms ) ? (int) $terms[0] : 0;
	}

	/** Depth of an item from its chain of parents. */
	private function depth( int $item_id ): int {
		$depth = 0;
		$id    = $item_id;
		while ( $depth < 12 ) {
			$parent = (int) get_post_meta( $id, '_menu_item_menu_item_parent', true );
			if ( $parent <= 0 || $parent === $id ) {
				break;
			}
			$id = $parent;
			++$depth;
		}
		return $depth;
	}
}
