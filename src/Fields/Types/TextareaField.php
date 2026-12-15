<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class TextareaField extends AbstractField {

	public function type(): string {
		return 'textarea';
	}

	public function label(): string {
		return __( 'Text Area', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-text-page';
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'rows', 'label' => __( 'Rows', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 4, 'min' => 1, 'max' => 50 ),
			array( 'name' => 'maxlength', 'label' => __( 'Character limit', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 1, 'instructions' => __( 'Leave blank for no limit.', 'nsol-custom-fields' ) ),
			array(
				'name'    => 'new_lines',
				'label'   => __( 'New lines', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => '',
				'choices' => array(
					''      => __( 'No formatting', 'nsol-custom-fields' ),
					'wpautop' => __( 'Automatically add paragraphs', 'nsol-custom-fields' ),
					'br'    => __( 'Automatically add <br>', 'nsol-custom-fields' ),
				),
			),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out         = parent::sanitize_settings( $settings );
		$out['rows'] = '' === $out['rows'] ? 4 : max( 1, min( 50, (int) $out['rows'] ) );
		return $out;
	}

	public function sanitize( $value, array $field ) {
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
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
		printf(
			'<textarea class="large-text" rows="%1$d"%2$s%3$s>%4$s</textarea>',
			max( 1, (int) ( $field['rows'] ?? 4 ) ),
			$this->common_attributes( $field ), // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			$max > 0 ? ' maxlength="' . (int) $max . '"' : '',
			esc_textarea( (string) $value )
		);
	}

	public function format( $value, array $field ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$mode  = $field['new_lines'] ?? '';
		if ( 'wpautop' === $mode ) {
			return wpautop( $value );
		}
		if ( 'br' === $mode ) {
			return nl2br( $value );
		}
		return $value;
	}
}
