<?php
/**
 * Location rule: Product Type (WooCommerce).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class WcProductTypeRule extends AbstractRule {
	public function param(): string {
		return 'wc_product_type';
	}
	public function screens(): array {
		return array( 'post' );
	}
	public function label(): string {
		return __( 'Product Type', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'WooCommerce', 'nsol-custom-fields' );
	}
	protected function applies( array $context ): bool {
		return isset( $context['wc_product_type'] );
	}
	protected function context_has( string $value, array $context ): bool {
		return 'all' === $value ? isset( $context['wc_product_type'] ) && '' !== $context['wc_product_type'] : self::loose_in( $context['wc_product_type'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'all', 'label' => __( 'All product types', 'nsol-custom-fields' ) ) );
		foreach ( function_exists( 'wc_get_product_types' ) ? wc_get_product_types() : array() as $slug => $name ) {
			$out[] = array( 'value' => (string) $slug, 'label' => (string) $name );
		}
		return $out;
	}
}
