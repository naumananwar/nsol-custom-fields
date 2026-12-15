<?php
/**
 * Location rule: User Form.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class UserFormRule extends AbstractRule {
	public function param(): string {
		return 'user_form';
	}
	public function screens(): array {
		return array( 'user' );
	}
	public function label(): string {
		return __( 'User Form', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'User', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['user_form'] );
		}
		return self::loose_in( $context['user_form'] ?? null, $value );
	}
	public function choices(): array {
		return array(
			array( 'value' => 'all', 'label' => __( 'Add and edit forms', 'nsol-custom-fields' ) ),
			array( 'value' => 'add', 'label' => __( 'Add user form', 'nsol-custom-fields' ) ),
			array( 'value' => 'edit', 'label' => __( 'Edit user / profile form', 'nsol-custom-fields' ) ),
		);
	}
}
