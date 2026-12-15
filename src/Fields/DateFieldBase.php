<?php
/**
 * Base for date, date time and time pickers (native browser inputs).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Support\DateFormats;

defined( 'ABSPATH' ) || exit;

/**
 * The visible control is the browser's native date/time input, which follows the visitor's locale and is
 * accessible and touch friendly. The stored value uses the field's storage format; theme code receives the
 * return format.
 */
abstract class DateFieldBase extends AbstractField {

	/** date|datetime|time */
	abstract protected function kind(): string;

	/** @return array<string,string> storage format => label */
	abstract protected function storage_choices(): array;

	abstract protected function default_return_format(): string;

	/** Native input type attribute. */
	abstract protected function input_type(): string;

	public function supports( string $feature ): bool {
		return 'placeholder' !== $feature;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'storage_format', 'label' => __( 'Storage format', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => (string) array_key_first( $this->storage_choices() ), 'choices' => $this->storage_choices(), 'instructions' => __( 'How the value is saved in the database.', 'nsol-custom-fields' ) ),
			array( 'name' => 'return_format', 'label' => __( 'Return format', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => $this->default_return_format(), 'instructions' => __( 'A PHP date format, for example d/m/Y. The picker itself follows the visitor\'s browser locale.', 'nsol-custom-fields' ) ),
			array( 'name' => 'min', 'label' => __( 'Earliest allowed', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => $this->input_hint() ),
			array( 'name' => 'max', 'label' => __( 'Latest allowed', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => $this->input_hint() ),
		);
	}

	private function input_hint(): string {
		$examples = array( 'date' => '2025-01-31', 'datetime' => '2025-01-31T09:30', 'time' => '09:30' );
		/* translators: %s: example value */
		return sprintf( __( 'Optional. Format: %s', 'nsol-custom-fields' ), $examples[ $this->kind() ] );
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		if ( '' === $out['return_format'] ) {
			$out['return_format'] = $this->default_return_format();
		}
		foreach ( array( 'min', 'max' ) as $bound ) {
			// A bound must be a valid input value or it is dropped.
			$out[ $bound ] = '' !== $out[ $bound ] && null !== DateFormats::from_input( $out[ $bound ], $this->input_format(), $this->kind(), new \DateTimeZone( 'UTC' ) ) ? $out[ $bound ] : '';
		}
		return $out;
	}

	private function input_format(): string {
		return array( 'date' => 'Y-m-d', 'datetime' => 'Y-m-d\TH:i', 'time' => 'H:i' )[ $this->kind() ];
	}

	private function tz(): ?\DateTimeZone {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : null;
	}

	private function storage( array $field ): string {
		return (string) ( $field['storage_format'] ?? array_key_first( $this->storage_choices() ) );
	}

	public function default_value( array $field ) {
		$default = trim( (string) ( $field['default_value'] ?? '' ) );
		if ( '' === $default ) {
			return null;
		}
		return DateFormats::from_input( $default, $this->storage( $field ), $this->kind(), $this->tz() );
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value  = trim( (string) $value );
		$stored = DateFormats::from_input( $value, $this->storage( $field ), $this->kind(), $this->tz() );
		return $stored ?? $value; // Invalid input is kept so validate() can reject it.
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' === $value ) {
			return true;
		}
		$tz = $this->tz();
		if ( null === DateFormats::parse( (string) $value, $this->storage( $field ), 'date' === $this->kind() ? new \DateTimeZone( 'UTC' ) : $tz ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is not a valid value.', 'nsol-custom-fields' ), $field['label'] );
		}
		// Bounds compare in the input format, which sorts lexically.
		$as_input = DateFormats::to_input( (string) $value, $this->storage( $field ), $this->kind(), $tz );
		if ( '' !== (string) ( $field['min'] ?? '' ) && $as_input < $field['min'] ) {
			/* translators: 1: field label, 2: earliest value */
			return sprintf( __( '%1$s must not be before %2$s.', 'nsol-custom-fields' ), $field['label'], $field['min'] );
		}
		if ( '' !== (string) ( $field['max'] ?? '' ) && $as_input > $field['max'] ) {
			/* translators: 1: field label, 2: latest value */
			return sprintf( __( '%1$s must not be after %2$s.', 'nsol-custom-fields' ), $field['label'], $field['max'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$input = is_scalar( $value ) && '' !== (string) $value ? DateFormats::to_input( (string) $value, $this->storage( $field ), $this->kind(), $this->tz() ) : '';
		$attrs = '';
		foreach ( array( 'min', 'max' ) as $bound ) {
			if ( '' !== (string) ( $field[ $bound ] ?? '' ) ) {
				$attrs .= sprintf( ' %s="%s"', $bound, esc_attr( $field[ $bound ] ) );
			}
		}
		printf(
			'<input type="%1$s" value="%2$s"%3$s%4$s />',
			esc_attr( $this->input_type() ),
			esc_attr( $input ),
			$this->common_attributes( $field ), // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			$attrs // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		);
	}

	public function format( $value, array $field ) {
		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return '';
		}
		return DateFormats::format( (string) $value, $this->storage( $field ), (string) ( $field['return_format'] ?? $this->default_return_format() ), $this->kind(), $this->tz() );
	}
}
