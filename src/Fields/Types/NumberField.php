<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class NumberField extends AbstractField {

	public function type(): string {
		return 'number';
	}

	public function label(): string {
		return __( 'Number', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-calculator';
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum value', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '' ),
			array( 'name' => 'max', 'label' => __( 'Maximum value', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '' ),
			array( 'name' => 'step', 'label' => __( 'Step size', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'instructions' => __( 'Leave blank for any value.', 'nsol-custom-fields' ) ),
			array( 'name' => 'prepend', 'label' => __( 'Prepend', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'append', 'label' => __( 'Append', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		return is_numeric( $value ) ? $value + 0 : ( '' === $value ? '' : $value );
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' === $value || null === $value ) {
			return true;
		}
		if ( ! is_numeric( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a number.', 'nsol-custom-fields' ), $field['label'] );
		}
		if ( '' !== (string) ( $field['min'] ?? '' ) && $value < $field['min'] ) {
			/* translators: 1: field label, 2: minimum */
			return sprintf( __( '%1$s must be at least %2$s.', 'nsol-custom-fields' ), $field['label'], $field['min'] );
		}
		if ( '' !== (string) ( $field['max'] ?? '' ) && $value > $field['max'] ) {
			/* translators: 1: field label, 2: maximum */
			return sprintf( __( '%1$s must be at most %2$s.', 'nsol-custom-fields' ), $field['label'], $field['max'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$attrs = '';
		foreach ( array( 'min', 'max' ) as $name ) {
			if ( '' !== (string) ( $field[ $name ] ?? '' ) ) {
				$attrs .= sprintf( ' %s="%s"', $name, esc_attr( (string) $field[ $name ] ) );
			}
		}
		$attrs .= '' !== (string) ( $field['step'] ?? '' ) ? ' step="' . esc_attr( (string) $field['step'] ) . '"' : ' step="any"';

		echo '<div class="nsol-cf-input-wrap">';
		if ( '' !== (string) ( $field['prepend'] ?? '' ) ) {
			echo '<span class="nsol-cf-prepend">' . esc_html( $field['prepend'] ) . '</span>';
		}
		printf(
			'<input type="number" class="small-text" value="%1$s"%2$s%3$s />',
			esc_attr( (string) $value ),
			$this->common_attributes( $field ), // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			$attrs // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		);
		if ( '' !== (string) ( $field['append'] ?? '' ) ) {
			echo '<span class="nsol-cf-append">' . esc_html( $field['append'] ) . '</span>';
		}
		echo '</div>';
	}

	public function format( $value, array $field ) {
		return is_numeric( $value ) ? $value + 0 : ( '' === $value || null === $value ? '' : $value );
	}
}
