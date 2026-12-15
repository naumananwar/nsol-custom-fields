<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\TextLikeField;

defined( 'ABSPATH' ) || exit;

final class EmailField extends TextLikeField {

	public function type(): string {
		return 'email';
	}

	public function label(): string {
		return __( 'Email', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-email';
	}

	protected function input_type(): string {
		return 'email';
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$raw   = trim( (string) $value );
		$clean = sanitize_email( $raw );
		// An invalid address is kept (as plain text) so validate() can report it instead of silently erasing it.
		return ( '' !== $raw && '' === $clean ) ? sanitize_text_field( $raw ) : $clean;
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' !== $value && ! is_email( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid email address.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}
}
