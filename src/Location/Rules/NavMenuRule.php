<?php
/**
 * Location rule: Menu.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class NavMenuRule extends AbstractRule {
	public function param(): string {
		return 'nav_menu';
	}
	public function screens(): array {
		return array( 'nav_menu_item' );
	}
	public function label(): string {
		return __( 'Menu', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Menu', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['nav_menu'] );
		}
		return self::loose_in( $context['nav_menu'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'all', 'label' => __( 'All menus', 'nsol-custom-fields' ) ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			$out[] = array( 'value' => (string) $menu->term_id, 'label' => $menu->name );
		}
		return $out;
	}
}
