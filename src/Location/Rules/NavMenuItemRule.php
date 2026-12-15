<?php
/**
 * Location rule: Menu Item Depth.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class NavMenuItemRule extends AbstractRule {
	public function param(): string {
		return 'nav_menu_item';
	}
	public function screens(): array {
		return array( 'nav_menu_item' );
	}
	public function label(): string {
		return __( 'Menu Item Depth', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Menu', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( ! isset( $context['nav_menu_item'] ) ) {
			return false;
		}
		return 'all' === $value || self::loose_in( $context['nav_menu_item'] ?? null, $value );
	}
	public function choices(): array {
		return array(
			array( 'value' => 'all', 'label' => __( 'All levels', 'nsol-custom-fields' ) ),
			array( 'value' => '0', 'label' => __( 'Top level', 'nsol-custom-fields' ) ),
			array( 'value' => '1', 'label' => __( 'Level 2', 'nsol-custom-fields' ) ),
			array( 'value' => '2', 'label' => __( 'Level 3', 'nsol-custom-fields' ) ),
			array( 'value' => '3', 'label' => __( 'Level 4', 'nsol-custom-fields' ) ),
		);
	}
}
