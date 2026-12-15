<?php
/**
 * Location rule: User ID.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class UserIdRule extends AbstractRule {
	public function param(): string {
		return 'user_id';
	}
	public function screens(): array {
		return array( 'user' );
	}
	public function label(): string {
		return __( 'User ID', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'User', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['user_id'] ?? null, $value );
	}
	public function choices(): array {
		$out = array();
		foreach ( get_users( array( 'number' => 200, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
			$out[] = array( 'value' => (string) $user->ID, 'label' => $user->display_name . ' (#' . $user->ID . ')' );
		}
		return $out;
	}
}
