<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\ChoiceFieldBase;

defined( 'ABSPATH' ) || exit;

class RadioField extends ChoiceFieldBase {

	public function type(): string {
		return 'radio';
	}

	public function label(): string {
		return __( 'Radio Button', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-marker';
	}

	protected function is_multiple( array $field ): bool {
		return false;
	}

	protected function extra_settings(): array {
		return array(
			array( 'name' => 'allow_null', 'label' => __( 'Allow no selection', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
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

	/** CSS class on the list. */
	protected function list_class( array $field ): string {
		return 'nsol-cf-choices is-' . ( $field['layout'] ?? 'vertical' );
	}

	public function render( array $field, $value ): void {
		$selected = $this->selected( $value, $field )[0] ?? '';
		printf( '<ul class="%s" id="%s" role="radiogroup">', esc_attr( $this->list_class( $field ) ), esc_attr( $field['_input_id'] ) );
		// Always submit something so clearing the field works.
		printf( '<li hidden><input type="hidden" name="%s" value="" /></li>', esc_attr( $field['_input_name'] ) );
		if ( ! empty( $field['allow_null'] ) ) {
			printf(
				'<li><label><input type="radio" name="%1$s" value=""%2$s /> %3$s</label></li>',
				esc_attr( $field['_input_name'] ),
				checked( '', $selected, false ),
				esc_html__( 'None', 'nsol-custom-fields' )
			);
		}
		foreach ( $this->choices( $field ) as $v => $label ) {
			printf(
				'<li><label><input type="radio" name="%1$s" value="%2$s"%3$s /> <span>%4$s</span></label></li>',
				esc_attr( $field['_input_name'] ),
				esc_attr( (string) $v ),
				checked( (string) $v, $selected, false ),
				esc_html( $label )
			);
		}
		echo '</ul>';
	}
}
