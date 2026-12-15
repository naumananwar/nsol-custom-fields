<?php
/**
 * Fields on each product variation (inside the Variations panel), saved with WooCommerce's own variation save.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\WooCommerce;

use Nsol\CustomFields\Admin\ScreenSupport;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class VariationScreen {

	/** Name of the posted array: nsol_cf_variation[variation id][field key]. */
	public const INPUT = 'nsol_cf_variation';

	public function init(): void {
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * @param int      $loop           Position of the variation in the list.
	 * @param array    $variation_data Variation data.
	 * @param \WP_Post $variation      The variation post.
	 */
	public function render( $loop, $variation_data, $variation ): void {
		if ( ! $variation instanceof \WP_Post ) {
			return;
		}
		$groups = Registry::groups_for_context( ContextBuilder::for_variation( (int) $variation->ID ) );
		if ( ! $groups ) {
			return;
		}
		echo '<div class="nsol-cf-screen nsol-cf-screen--variation">';
		ScreenSupport::render_groups( $groups, new ObjectRef( ObjectRef::POST, (int) $variation->ID ), array(), self::INPUT . '[' . (int) $variation->ID . ']' );
		echo '</div>';
	}

	/**
	 * WooCommerce checks its own nonce and capability before it saves variations; this also requires the user to be
	 * able to edit the variation.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $loop         Position of the variation in the list.
	 */
	public function save( $variation_id, $loop ): void {
		$variation_id = (int) $variation_id;
		if ( $variation_id <= 0 || ! current_user_can( 'edit_post', $variation_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- WooCommerce verified its nonce; every value is sanitised by its field type.
		$all = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : array();
		if ( ! isset( $all[ $variation_id ] ) || ! is_array( $all[ $variation_id ] ) ) {
			return; // This variation's fields were not on the form (it was not opened).
		}
		$result = ObjectSaver::save( new ObjectRef( ObjectRef::POST, $variation_id ), Registry::groups_for_context( ContextBuilder::for_variation( $variation_id ) ), $all[ $variation_id ] );
		if ( $result['errors'] && class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			foreach ( $result['errors'] as $message ) {
				foreach ( explode( "\n", $message ) as $line ) {
					/* translators: 1: variation number, 2: message */
					\WC_Admin_Meta_Boxes::add_error( esc_html( sprintf( __( 'Variation #%1$d: %2$s', 'nsol-custom-fields' ), $variation_id, $line ) ) );
				}
			}
		}
	}
}
