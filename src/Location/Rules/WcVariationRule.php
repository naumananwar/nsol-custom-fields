<?php
/**
 * Location rule: Product Variation (WooCommerce).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class WcVariationRule extends AbstractRule {
	public function param(): string {
		return 'wc_variation';
	}
	public function screens(): array {
		return array( 'wc_variation' );
	}
	public function label(): string {
		return __( 'Product Variation', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'WooCommerce', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return 'all' === $value ? ! empty( $context['wc_variation'] ) : self::loose_in( $context['wc_variation'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'all', 'label' => __( 'All variations', 'nsol-custom-fields' ) ) );
		foreach ( function_exists( 'wc_get_product_types' ) ? wc_get_product_types() : array() as $slug => $name ) {
			if ( 0 === strpos( (string) $slug, 'variable' ) ) {
				/* translators: %s: product type name */
				$out[] = array( 'value' => (string) $slug, 'label' => sprintf( __( 'Variations of %s products', 'nsol-custom-fields' ), $name ) );
			}
		}
		return $out;
	}
}
