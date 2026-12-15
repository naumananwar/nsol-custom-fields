<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\ChoiceFieldBase;
use Nsol\CustomFields\Fields\Support\PickerRenderer;

defined( 'ABSPATH' ) || exit;

final class SelectField extends ChoiceFieldBase {

	public function type(): string {
		return 'select';
	}

	public function label(): string {
		return __( 'Select', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-arrow-down-alt2';
	}

	protected function is_multiple( array $field ): bool {
		return ! empty( $field['multiple'] );
	}

	public function assets(): array {
		return array( 'picker' );
	}

	protected function extra_settings(): array {
		return array(
			array( 'name' => 'multiple', 'label' => __( 'Select multiple values', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'allow_null', 'label' => __( 'Allow no selection', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'ui', 'label' => __( 'Searchable dropdown', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function render( array $field, $value ): void {
		$choices  = $this->choices( $field );
		$selected = $this->selected( $value, $field );
		$multiple = $this->is_multiple( $field );

		if ( ! empty( $field['ui'] ) ) {
			$items  = array();
			$static = array();
			foreach ( $choices as $v => $label ) {
				$static[] = array( 'id' => (string) $v, 'label' => $label );
				if ( in_array( (string) $v, $selected, true ) ) {
					$items[] = array( 'id' => (string) $v, 'label' => $label );
				}
			}
			PickerRenderer::render(
				array(
					'id'         => $field['_input_id'],
					'name'       => $field['_input_name'],
					'multiple'   => $multiple,
					'items'      => $items,
					'source'     => 'static',
					'choices'    => $static,
					'allow_null' => ! empty( $field['allow_null'] ),
					'sortable'   => false,
				)
			);
			return;
		}

		printf(
			'<select id="%1$s" name="%2$s%3$s"%4$s%5$s>',
			esc_attr( $field['_input_id'] ),
			esc_attr( $field['_input_name'] ),
			$multiple ? '[]' : '',
			$multiple ? ' multiple size="' . (int) min( 8, max( 3, count( $choices ) ) ) . '"' : '',
			! empty( $field['required'] ) ? ' aria-required="true"' : ''
		);
		if ( ! $multiple && ! empty( $field['allow_null'] ) ) {
			echo '<option value="">' . esc_html__( '— Select —', 'nsol-custom-fields' ) . '</option>';
		}
		foreach ( $choices as $v => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $v ), selected( in_array( (string) $v, $selected, true ), true, false ), esc_html( $label ) );
		}
		echo '</select>';
		if ( $multiple ) {
			// An empty marker lets "nothing selected" be submitted.
			printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( $field['_input_name'] ) );
		}
	}
}
