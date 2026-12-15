<?php
/**
 * Location rule: PageTemplateRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PageTemplateRule extends AbstractRule {
	public function param(): string {
		return 'page_template';
	}
	public function label(): string {
		return __( 'Page Template', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['page_template'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'default', 'label' => __( 'Default Template', 'nsol-custom-fields' ) ) );
		foreach ( wp_get_theme()->get_page_templates( null, 'page' ) as $file => $name ) {
			$out[] = array( 'value' => $file, 'label' => $name );
		}
		return $out;
	}
}
