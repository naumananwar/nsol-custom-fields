<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class TextField extends AbstractField {

	public function type(): string {
		return 'text';
	}

	public function label(): string {
		return __( 'Text', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-editor-textcolor';
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'maxlength', 'label' => __( 'Character limit', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 1, 'instructions' => __( 'Leave blank for no limit.', 'nsol-custom-fields' ) ),
			array( 'name' => 'prepend', 'label' => __( 'Prepend', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'append', 'label' => __( 'Append', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function sanitize( $value, array $field ) {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$max = (int) ( $field['maxlength'] ?? 0 );
		if ( $max > 0 && mb_strlen( (string) $value ) > $max ) {
			/* translators: 1: field label, 2: maximum characters */
			return sprintf( __( '%1$s must be at most %2$d characters.', 'nsol-custom-fields' ), $field['label'], $max );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$max = (int) ( $field['maxlength'] ?? 0 );
		echo '<div class="nsol-cf-input-wrap">';
		if ( '' !== (string) ( $field['prepend'] ?? '' ) ) {
			echo '<span class="nsol-cf-prepend">' . esc_html( $field['prepend'] ) . '</span>';
		}
		printf(
			'<input type="text" class="regular-text" value="%1$s"%2$s%3$s />',
			esc_attr( (string) $value ),
			$this->common_attributes( $field ), // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			$max > 0 ? ' maxlength="' . (int) $max . '"' : ''
		);
		if ( '' !== (string) ( $field['append'] ?? '' ) ) {
			echo '<span class="nsol-cf-append">' . esc_html( $field['append'] ) . '</span>';
		}
		echo '</div>';
	}

	public function format( $value, array $field ) {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
