<?php
/**
 * Location rule: PostTypeRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PostTypeRule extends AbstractRule {
	public function param(): string {
		return 'post_type';
	}
	public function screens(): array {
		return array( 'post', 'block' );
	}
	public function label(): string {
		return __( 'Post Type', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['post_type'] ?? null, $value );
	}
	public function choices(): array {
		$out = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			$out[] = array( 'value' => $type->name, 'label' => $type->labels->singular_name . ' (' . $type->name . ')' );
		}
		return $out;
	}
}
