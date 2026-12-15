<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\ChoiceFieldBase;

defined( 'ABSPATH' ) || exit;

final class CheckboxField extends ChoiceFieldBase {

	public function type(): string {
		return 'checkbox';
	}

	public function label(): string {
		return __( 'Checkbox', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-yes';
	}

	protected function is_multiple( array $field ): bool {
		return true;
	}

	protected function extra_settings(): array {
		return array(
			array(
				'name'    => 'layout',
				'label'   => __( 'Layout', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'vertical',
				'choices' => array(
					'vertical'   => __( 'Vertical', 'nsol-custom-fields' ),
					'horizontal' => __( 'Horizontal', 'nsol-custom-fields' ),
				),
			),
		);
	}

	public function render( array $field, $value ): void {
		$selected = $this->selected( $value, $field );
		printf( '<ul class="nsol-cf-choices is-%s" id="%s" role="group">', esc_attr( $field['layout'] ?? 'vertical' ), esc_attr( $field['_input_id'] ) );
		printf( '<li hidden><input type="hidden" name="%s[]" value="" /></li>', esc_attr( $field['_input_name'] ) );
		foreach ( $this->choices( $field ) as $v => $label ) {
			printf(
				'<li><label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label></li>',
				esc_attr( $field['_input_name'] ),
				esc_attr( (string) $v ),
				checked( in_array( (string) $v, $selected, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</ul>';
	}
}
