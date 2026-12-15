<?php
/**
 * Shows field groups on the product page of the shop, where each group's "show on the product page" setting says.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\WooCommerce;

use Nsol\CustomFields\Api\Display;
use Nsol\CustomFields\Api\Output;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class ProductOutput {

	/** @var array<string,array<int,array<string,mixed>>> */
	private static array $cache = array();

	public function init(): void {
		add_filter( 'woocommerce_display_product_attributes', array( $this, 'attributes' ), 20, 2 );
		add_filter( 'woocommerce_product_tabs', array( $this, 'tabs' ), 20 );
		add_action( 'woocommerce_single_product_summary', fn() => $this->print_groups( 'after_summary' ), 25 );
		add_action( 'woocommerce_after_add_to_cart_form', fn() => $this->print_groups( 'after_cart' ), 20 );
	}

	/**
	 * Groups that apply to a product and are shown at a place.
	 *
	 * @param \WC_Product|int|null $product Product, or null for the current one.
	 * @return array<int,array<string,mixed>>
	 */
	public static function groups_for( string $place, $product = null ): array {
		$post = self::post_of( $product );
		if ( null === $post ) {
			return array();
		}
		$key = $post->ID . ':' . \Nsol\CustomFields\Core\Cache::revision();
		if ( ! isset( self::$cache[ $key ] ) ) {
			self::$cache = array( $key => Registry::groups_for_context( ContextBuilder::for_post( $post ) ) );
		}
		$groups = array_values( array_filter( self::$cache[ $key ], static fn( $g ) => ( $g['wc_output'] ?? 'none' ) === $place ) );
		/**
		 * Filter the groups shown at a place on the product page.
		 *
		 * @param array<int,array<string,mixed>> $groups  Groups.
		 * @param string                         $place   additional_information, tab, after_summary or after_cart.
		 * @param \WP_Post                       $post    The product.
		 */
		return (array) apply_filters( 'nsol/woocommerce/output_groups', $groups, $place, $post );
	}

	/** @param \WC_Product|int|null $product Product. */
	private static function post_of( $product ): ?\WP_Post {
		if ( null === $product ) {
			$id = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
		} elseif ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			$id = (int) $product->get_id();
		} else {
			$id = (int) $product;
		}
		$post = $id > 0 ? get_post( $id ) : null;
		return ( $post instanceof \WP_Post && 'product' === $post->post_type ) ? $post : null;
	}

	/**
	 * Rows in the "Additional information" table: one per field of the group.
	 *
	 * @param array<string,array{label:string,value:string}> $rows    Rows so far.
	 * @param \WC_Product                                    $product Product.
	 * @return array<string,array{label:string,value:string}>
	 */
	public function attributes( $rows, $product ) {
		$rows  = is_array( $rows ) ? $rows : array();
		$types = FieldTypeRegistry::instance();
		foreach ( self::groups_for( 'additional_information', $product ) as $group ) {
			$ref = new ObjectRef( ObjectRef::POST, (int) $product->get_id() );
			foreach ( $group['fields'] as $field ) {
				$type = $types->get( $field['type'] );
				if ( null === $type || ! $type->stores_value() || 'password' === $field['type'] ) {
					continue;
				}
				$html = Display::field_html( $field, Values::get( $field['name'], $ref ) );
				if ( '' !== $html ) {
					$rows[ 'nsol_' . $field['key'] ] = array( 'label' => esc_html( $field['label'] ), 'value' => $html );
				}
			}
		}
		return $rows;
	}

	/**
	 * The "Additional information" tab only exists for products with attributes or dimensions; add it when a group
	 * brings rows, and add a tab for each group shown as a tab.
	 *
	 * @param array<string,array<string,mixed>> $tabs Tabs.
	 * @return array<string,array<string,mixed>>
	 */
	public function tabs( $tabs ) {
		$tabs = is_array( $tabs ) ? $tabs : array();
		if ( ! isset( $tabs['additional_information'] ) && self::groups_for( 'additional_information' ) && function_exists( 'woocommerce_product_additional_information_tab' ) ) {
			$tabs['additional_information'] = array(
				'title'    => __( 'Additional information', 'nsol-custom-fields' ),
				'priority' => 20,
				'callback' => 'woocommerce_product_additional_information_tab',
			);
		}
		foreach ( self::groups_for( 'tab' ) as $group ) {
			$tabs[ 'nsol_' . $group['key'] ] = array(
				'title'    => $group['title'],
				'priority' => 30,
				'callback' => function () use ( $group ): void {
					$this->print_group( $group );
				},
			);
		}
		return $tabs;
	}

	private function print_groups( string $place ): void {
		foreach ( self::groups_for( $place ) as $group ) {
			$this->print_group( $group );
		}
	}

	/** @param array<string,mixed> $group Group. */
	private function print_group( array $group ): void {
		$id = (int) get_the_ID();
		if ( $id <= 0 ) {
			return;
		}
		$html = Display::group_html( $group, new ObjectRef( ObjectRef::POST, $id ) );
		if ( '' !== $html ) {
			echo '<div class="nsol-wc-group">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped value by value in Display.
		}
	}
}
