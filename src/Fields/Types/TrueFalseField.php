<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Stores "1" or "0". Required means the box must be ticked.
 */
final class TrueFalseField extends AbstractField {

	public function type(): string {
		return 'true_false';
	}

	public function label(): string {
		return __( 'True / False', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-yes-alt';
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'message', 'label' => __( 'Message', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => __( 'Text shown next to the checkbox.', 'nsol-custom-fields' ) ),
			array( 'name' => 'default_on', 'label' => __( 'Ticked by default', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'ui', 'label' => __( 'Show as a switch', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'ui_on_text', 'label' => __( 'On text', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'ui_off_text', 'label' => __( 'Off text', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function default_value( array $field ) {
		return ! empty( $field['default_on'] ) ? 1 : 0;
	}

	public function sanitize( $value, array $field ) {
		$truthy = is_scalar( $value ) && in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'on', 'yes' ), true );
		return $truthy ? 1 : 0;
	}

	public function is_empty( $value ): bool {
		return empty( $value );
	}

	public function validate( $value, array $field ) {
		if ( ! empty( $field['required'] ) && empty( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be ticked.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$checked = $this->truthy( $value );
		printf( '<input type="hidden" name="%s" value="0" />', esc_attr( $field['_input_name'] ) );
		printf( '<label class="nsol-cf-switch%s">', ! empty( $field['ui'] ) ? ' is-ui' : '' );
		printf(
			'<input type="checkbox" value="1" id="%1$s" name="%2$s"%3$s%4$s />',
			esc_attr( $field['_input_id'] ),
			esc_attr( $field['_input_name'] ),
			$checked ? ' checked' : '',
			! empty( $field['required'] ) ? ' aria-required="true"' : ''
		);
		if ( ! empty( $field['ui'] ) ) {
			echo '<span class="nsol-cf-switch__track" aria-hidden="true"></span>';
			if ( '' !== (string) $field['ui_on_text'] || '' !== (string) $field['ui_off_text'] ) {
				printf(
					'<span class="nsol-cf-switch__text" data-on="%s" data-off="%s"></span>',
					esc_attr( $field['ui_on_text'] ),
					esc_attr( $field['ui_off_text'] )
				);
			}
		}
		if ( '' !== (string) $field['message'] ) {
			echo '<span class="nsol-cf-switch__message">' . esc_html( $field['message'] ) . '</span>';
		}
		echo '</label>';
	}

	/**
	 * Initial state: a stored value wins; otherwise the "ticked by default" setting.
	 * (The edit screen passes the default as the value when nothing is stored.)
	 *
	 * @param mixed $value Value.
	 */
	private function truthy( $value ): bool {
		return in_array( $value, array( 1, '1', true ), true );
	}

	public function format( $value, array $field ) {
		return $this->truthy( $value );
	}
}
