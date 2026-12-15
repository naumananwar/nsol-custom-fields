<?php
/**
 * Location rule: User Role.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class UserRoleRule extends AbstractRule {
	public function param(): string {
		return 'user_role';
	}
	public function screens(): array {
		return array( 'user' );
	}
	public function label(): string {
		return __( 'User Role', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'User', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['user_roles'] );
		}
		return self::loose_in( $context['user_roles'] ?? null, $value );
	}
	public function choices(): array {
		$out = array( array( 'value' => 'all', 'label' => __( 'All roles', 'nsol-custom-fields' ) ) );
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$out[] = array( 'value' => $slug, 'label' => translate_user_role( $name ) );
		}
		return $out;
	}
}
