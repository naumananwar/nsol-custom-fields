<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\TextLikeField;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as plain text, exactly like ACF: use it for credentials a site owner must read back
 * (API secrets), never for user account passwords.
 */
final class PasswordField extends TextLikeField {

	public function type(): string {
		return 'password';
	}

	public function label(): string {
		return __( 'Password', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-lock';
	}

	protected function input_type(): string {
		return 'password';
	}

	public function supports( string $feature ): bool {
		return 'default_value' !== $feature;
	}

	public function sanitize( $value, array $field ) {
		return is_scalar( $value ) ? str_replace( "\0", '', (string) $value ) : '';
	}

	public function render( array $field, $value ): void {
		$field['_autocomplete'] = 'new-password';
		parent::render( $field, $value );
	}
}
