<?php
/**
 * Location rule: Product Category (WooCommerce).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class WcProductCatRule extends AbstractRule {
	public function param(): string {
		return 'wc_product_cat';
	}
	public function screens(): array {
		return array( 'post' );
	}
	public function label(): string {
		return __( 'Product Category', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'WooCommerce', 'nsol-custom-fields' );
	}
	protected function applies( array $context ): bool {
		return isset( $context['wc_product_cats'] );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['wc_product_cats'] ?? null, $value );
	}
	public function choices(): array {
		$out   = array();
		$terms = taxonomy_exists( 'product_cat' ) ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 500 ) ) : array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$out[] = array( 'value' => (string) $term->term_id, 'label' => $term->name );
		}
		return $out;
	}
}
