<?php
/**
 * Product edit screen: field groups inside the "Product data" panel (General, Inventory, Shipping, Advanced tabs or a
 * tab of their own) and the assets variation fields need.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\WooCommerce;

use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Admin\PostMetabox;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class ProductScreen {

	/** Product data sections that print their fields inside an existing tab, and the hook that marks the spot. */
	public const SECTION_HOOKS = array(
		'general'   => 'woocommerce_product_options_general_product_data',
		'pricing'   => 'woocommerce_product_options_pricing',
		'inventory' => 'woocommerce_product_options_inventory_product_data',
		'shipping'  => 'woocommerce_product_options_shipping',
		'advanced'  => 'woocommerce_product_options_advanced',
	);

	private ?PostMetabox $box = null;

	public function init(): void {
		add_filter( 'nsol/metabox_groups', array( $this, 'metabox_groups' ), 10, 2 );
		foreach ( self::SECTION_HOOKS as $section => $hook ) {
			add_action( $hook, fn() => $this->render_section( $section ) );
		}
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tabs' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'tab_panels' ) );
		add_action( 'add_meta_boxes', array( $this, 'enqueue_variation_assets' ), 10, 2 );
	}

	/**
	 * Groups placed in the Product data panel are not shown as boxes.
	 *
	 * @param array<int,array<string,mixed>> $groups Groups that apply.
	 * @param \WP_Post                       $post   Post being edited.
	 * @return array<int,array<string,mixed>>
	 */
	public function metabox_groups( array $groups, $post ): array {
		if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type ) {
			return $groups;
		}
		return array_values( array_filter( $groups, static fn( $g ) => 'metabox' === ( $g['wc_panel'] ?? 'metabox' ) ) );
	}

	/**
	 * Groups for the product being edited that are placed in a given section.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function groups_for( string $section ): array {
		$post = $GLOBALS['post'] ?? null;
		if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type ) {
			return array();
		}
		return array_values( array_filter( Registry::groups_for_context( ContextBuilder::for_post( $post ) ), static fn( $g ) => ( $g['wc_panel'] ?? 'metabox' ) === $section ) );
	}

	private function box(): PostMetabox {
		return $this->box ??= new PostMetabox();
	}

	private function render_section( string $section ): void {
		$post = $GLOBALS['post'] ?? null;
		foreach ( $this->groups_for( $section ) as $group ) {
			echo '<div class="options_group nsol-cf-wc-section">';
			echo '<p class="nsol-cf-wc-title"><strong>' . esc_html( $group['title'] ) . '</strong></p>';
			$this->box()->render_group( $post, array( 'args' => array( 'group' => $group ) ) );
			echo '</div>';
		}
	}

	/**
	 * @param array<string,array<string,mixed>> $tabs Product data tabs.
	 * @return array<string,array<string,mixed>>
	 */
	public function tabs( array $tabs ): array {
		foreach ( $this->groups_for( 'tab' ) as $group ) {
			$tabs[ 'nsol_' . $group['key'] ] = array(
				'label'    => $group['title'],
				'target'   => self::panel_id( $group ),
				'class'    => array(),
				'priority' => 85,
			);
		}
		return $tabs;
	}

	public function tab_panels(): void {
		$post = $GLOBALS['post'] ?? null;
		foreach ( $this->groups_for( 'tab' ) as $group ) {
			echo '<div id="' . esc_attr( self::panel_id( $group ) ) . '" class="panel woocommerce_options_panel hidden">';
			$this->box()->render_group( $post, array( 'args' => array( 'group' => $group ) ) );
			echo '</div>';
		}
	}

	/** @param array<string,mixed> $group Group. */
	public static function panel_id( array $group ): string {
		return 'nsol_panel_' . $group['key'];
	}

	/**
	 * Variations are loaded by AJAX after the page, so the scripts their fields need have to be on the page already.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post being edited.
	 */
	public function enqueue_variation_assets( $post_type, $post ): void {
		if ( 'product' !== $post_type || ! $post instanceof \WP_Post ) {
			return;
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_variation( 0, (int) $post->ID ) );
		if ( $groups ) {
			FieldAssets::enqueue_for_groups( $groups );
		}
	}
}
