<?php
/**
 * Location rule: PageTypeRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PageTypeRule extends AbstractRule {
	public function param(): string {
		return 'page_type';
	}
	public function label(): string {
		return __( 'Page Type', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['page_type'] ?? null, $value );
	}
	public function choices(): array {
		return array(
			array( 'value' => 'front_page', 'label' => __( 'Front Page', 'nsol-custom-fields' ) ),
			array( 'value' => 'posts_page', 'label' => __( 'Posts Page', 'nsol-custom-fields' ) ),
			array( 'value' => 'top_level', 'label' => __( 'Top Level Page (no parent)', 'nsol-custom-fields' ) ),
			array( 'value' => 'parent', 'label' => __( 'Parent Page (has children)', 'nsol-custom-fields' ) ),
			array( 'value' => 'child', 'label' => __( 'Child Page (has parent)', 'nsol-custom-fields' ) ),
		);
	}
}
