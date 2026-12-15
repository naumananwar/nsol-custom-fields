<?php
/**
 * Location rule: Options Page.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class OptionsPageRule extends AbstractRule {
	public function param(): string {
		return 'options_page';
	}
	public function screens(): array {
		return array( 'options_page' );
	}
	public function label(): string {
		return __( 'Options Page', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Options page', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['options_page'] );
		}
		return self::loose_in( $context['options_page'] ?? null, $value );
	}
	public function choices(): array {
		$out  = array( array( 'value' => 'all', 'label' => __( 'All options pages', 'nsol-custom-fields' ) ) );
		$repo = new \Nsol\CustomFields\Content\DefinitionRepository( \Nsol\CustomFields\Content\KindRegistry::options_pages() );
		foreach ( $repo->active() as $slug => $def ) {
			$out[] = array( 'value' => $slug, 'label' => ( '' !== $def['menu_title'] ? $def['menu_title'] : $def['page_title'] ) . ' (' . $slug . ')' );
		}
		return $out;
	}
}
