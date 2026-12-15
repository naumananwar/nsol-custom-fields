<?php
/**
 * Base for single-line text inputs (email, url, password).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

defined( 'ABSPATH' ) || exit;

abstract class TextLikeField extends AbstractField {

	/** HTML input type. */
	abstract protected function input_type(): string;

	public function settings_schema(): array {
		return array(
			array( 'name' => 'prepend', 'label' => __( 'Prepend', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'append', 'label' => __( 'Append', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function render( array $field, $value ): void {
		echo '<div class="nsol-cf-input-wrap">';
		if ( '' !== (string) ( $field['prepend'] ?? '' ) ) {
			echo '<span class="nsol-cf-prepend">' . esc_html( $field['prepend'] ) . '</span>';
		}
		printf(
			'<input type="%1$s" class="regular-text" value="%2$s"%3$s />',
			esc_attr( $this->input_type() ),
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			$this->common_attributes( $field ) // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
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
