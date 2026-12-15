<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class ColorPickerField extends AbstractField {

	public function type(): string {
		return 'color_picker';
	}

	public function label(): string {
		return __( 'Color Picker', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-art';
	}

	public function supports( string $feature ): bool {
		return 'placeholder' !== $feature;
	}

	public function assets(): array {
		return array( 'color' );
	}

	public function settings_schema(): array {
		return array(
			array(
				'name'    => 'return_format',
				'label'   => __( 'Return value', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'string',
				'choices' => array(
					'string' => __( 'Hex string', 'nsol-custom-fields' ),
					'array'  => __( 'RGB array', 'nsol-custom-fields' ),
				),
			),
		);
	}

	/**
	 * Expand and validate a hex colour; returns the lower-case #rrggbb form or null. Pure.
	 */
	public static function normalize_hex( string $color ): ?string {
		$color = strtolower( trim( $color ) );
		if ( 1 === preg_match( '/^#([0-9a-f]{3})$/', $color, $m ) ) {
			return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : null;
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}
		return self::normalize_hex( (string) $value ) ?? (string) $value; // Invalid input is kept so validate() can reject it.
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' !== $value && null === self::normalize_hex( (string) $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a hex colour such as #1a2b3c.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		printf(
			'<input type="text" class="nsol-color-picker" value="%1$s" data-default-color="%2$s"%3$s maxlength="7" />',
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			esc_attr( (string) ( $field['default_value'] ?? '' ) ),
			$this->common_attributes( $field ) // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		);
	}

	public function format( $value, array $field ) {
		$hex = is_scalar( $value ) ? self::normalize_hex( (string) $value ) : null;
		if ( 'array' === ( $field['return_format'] ?? 'string' ) ) {
			if ( null === $hex ) {
				return array();
			}
			return array(
				'red'   => hexdec( substr( $hex, 1, 2 ) ),
				'green' => hexdec( substr( $hex, 3, 2 ) ),
				'blue'  => hexdec( substr( $hex, 5, 2 ) ),
			);
		}
		return $hex ?? '';
	}
}
