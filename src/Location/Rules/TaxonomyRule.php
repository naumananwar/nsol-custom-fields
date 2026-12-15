<?php
/**
 * Location rule: Taxonomy Term Screen.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class TaxonomyRule extends AbstractRule {
	public function param(): string {
		return 'taxonomy';
	}
	public function screens(): array {
		return array( 'term' );
	}
	public function label(): string {
		return __( 'Taxonomy Term Screen', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Taxonomy term', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['taxonomy'] );
		}
		return self::loose_in( $context['taxonomy'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'all', 'label' => __( 'All taxonomies', 'nsol-custom-fields' ) ) );
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			$out[] = array( 'value' => $tax->name, 'label' => $tax->labels->singular_name . ' (' . $tax->name . ')' );
		}
		return $out;
	}
}
