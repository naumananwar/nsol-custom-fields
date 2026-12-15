<?php
/**
 * Location rule: PostTaxonomyRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PostTaxonomyRule extends AbstractRule {
	public function param(): string {
		return 'post_taxonomy';
	}
	public function label(): string {
		return __( 'Post Taxonomy Term', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['post_terms'] ?? null, $value );
	}
	/** Value format: "taxonomy:term_slug". */
	public function choices(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 200 ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$out[] = array( 'value' => $tax->name . ':' . $term->slug, 'label' => $tax->labels->singular_name . ': ' . $term->name );
			}
		}
		return $out;
	}
}
