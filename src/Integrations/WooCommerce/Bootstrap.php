<?php
/**
 * WooCommerce integration. Everything here hooks WooCommerce's own actions and filters, so it does nothing when
 * WooCommerce is not active, and the plugin never requires WooCommerce.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Bootstrap {

	public static function init(): void {
		( new ProductScreen() )->init();
		( new VariationScreen() )->init();
		( new ProductOutput() )->init();
		( new RestIntegration() )->init();
	}

	public static function active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
