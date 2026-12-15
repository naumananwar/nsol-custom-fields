<?php
/**
 * Location rule: PostCategoryRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PostCategoryRule extends AbstractRule {
	public function param(): string {
		return 'post_category';
	}
	public function label(): string {
		return __( 'Post Category', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['post_categories'] ?? null, $value );
	}
	public function choices(): array {
		$out = array();
		foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 500 ) ) as $term ) {
			$out[] = array( 'value' => (string) $term->term_id, 'label' => $term->name );
		}
		return $out;
	}
}
