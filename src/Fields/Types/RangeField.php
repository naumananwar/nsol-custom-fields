<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class RangeField extends AbstractField {

	public function type(): string {
		return 'range';
	}

	public function label(): string {
		return __( 'Range', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-leftright';
	}

	public function supports( string $feature ): bool {
		return 'placeholder' !== $feature;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum value', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 0 ),
			array( 'name' => 'max', 'label' => __( 'Maximum value', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 100 ),
			array( 'name' => 'step', 'label' => __( 'Step size', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 1 ),
			array( 'name' => 'prepend', 'label' => __( 'Prepend', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'append', 'label' => __( 'Append', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		foreach ( array( 'min' => 0, 'max' => 100, 'step' => 1 ) as $name => $fallback ) {
			if ( '' === $out[ $name ] ) {
				$out[ $name ] = $fallback;
			}
		}
		if ( $out['step'] <= 0 ) {
			$out['step'] = 1;
		}
		if ( $out['max'] < $out['min'] ) {
			list( $out['min'], $out['max'] ) = array( $out['max'], $out['min'] );
		}
		return $out;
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
		if ( '' === $value ) {
			return true;
		}
		if ( ! is_numeric( $value ) || $value < $field['min'] || $value > $field['max'] ) {
			/* translators: 1: field label, 2: minimum, 3: maximum */
			return sprintf( __( '%1$s must be between %2$s and %3$s.', 'nsol-custom-fields' ), $field['label'], $field['min'], $field['max'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$current = is_numeric( $value ) ? $value + 0 : ( is_numeric( $field['default_value'] ?? '' ) ? $field['default_value'] + 0 : $field['min'] );
		echo '<div class="nsol-cf-input-wrap nsol-cf-range">';
		if ( '' !== (string) ( $field['prepend'] ?? '' ) ) {
			echo '<span class="nsol-cf-prepend">' . esc_html( $field['prepend'] ) . '</span>';
		}
		printf(
			'<input type="range" value="%1$s" min="%2$s" max="%3$s" step="%4$s" id="%5$s" name="%6$s" data-nsol-range />',
			esc_attr( (string) $current ),
			esc_attr( (string) $field['min'] ),
			esc_attr( (string) $field['max'] ),
			esc_attr( (string) $field['step'] ),
			esc_attr( $field['_input_id'] ),
			esc_attr( $field['_input_name'] )
		);
		printf( '<output class="nsol-cf-range-value" for="%s">%s</output>', esc_attr( $field['_input_id'] ), esc_html( (string) $current ) );
		if ( '' !== (string) ( $field['append'] ?? '' ) ) {
			echo '<span class="nsol-cf-append">' . esc_html( $field['append'] ) . '</span>';
		}
		echo '</div>';
	}

	public function assets(): array {
		return array( 'range' );
	}

	public function format( $value, array $field ) {
		return is_numeric( $value ) ? $value + 0 : '';
	}
}
