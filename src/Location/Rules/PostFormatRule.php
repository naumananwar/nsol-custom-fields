<?php
/**
 * Location rule: PostFormatRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PostFormatRule extends AbstractRule {
	public function param(): string {
		return 'post_format';
	}
	public function label(): string {
		return __( 'Post Format', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['post_format'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'standard', 'label' => __( 'Standard', 'nsol-custom-fields' ) ) );
		foreach ( get_post_format_strings() as $slug => $label ) {
			if ( 'standard' !== $slug ) {
				$out[] = array( 'value' => $slug, 'label' => $label );
			}
		}
		return $out;
	}
}
