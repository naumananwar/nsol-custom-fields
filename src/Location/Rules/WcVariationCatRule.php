<?php
/**
 * Location rule: parent product category of a variation (WooCommerce).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class WcVariationCatRule extends AbstractRule {
	public function param(): string {
		return 'wc_variation_cat';
	}
	public function screens(): array {
		return array( 'wc_variation' );
	}
	public function label(): string {
		return __( 'Variation of Product Category', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'WooCommerce', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['wc_variation_cats'] ?? null, $value );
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
