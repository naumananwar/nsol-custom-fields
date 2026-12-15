<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Admin\FieldRenderer;
use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\Support\ContainerSupport;

defined( 'ABSPATH' ) || exit;

/**
 * A fixed set of sub fields stored as `{name}_{sub}`.
 */
final class GroupField extends AbstractField {

	public function type(): string {
		return 'group';
	}

	public function label(): string {
		return __( 'Group', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-screenoptions';
	}

	public function category(): string {
		return 'layout';
	}

	public function has_sub_fields(): bool {
		return true;
	}

	public function storage_kind(): string {
		return 'group';
	}

	public function supports( string $feature ): bool {
		return 'instructions' === $feature;
	}

	public function settings_schema(): array {
		return array(
			array(
				'name'    => 'layout',
				'label'   => __( 'Layout', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'block',
				'choices' => array(
					'block' => __( 'Block', 'nsol-custom-fields' ),
					'table' => __( 'Table', 'nsol-custom-fields' ),
					'row'   => __( 'Row', 'nsol-custom-fields' ),
				),
			),
		);
	}

	public function is_empty( $value ): bool {
		return ! is_array( $value ) || array() === $value;
	}

	public function sanitize( $value, array $field ) {
		return is_array( $value ) ? ContainerSupport::sanitize_row( $field['sub_fields'] ?? array(), $value ) : array();
	}

	public function validate( $value, array $field ) {
		$messages = ContainerSupport::validate_row( $field['sub_fields'] ?? array(), is_array( $value ) ? $value : array() );
		return ContainerSupport::result( $messages );
	}

	public function prepare_save( $value, array $field ) {
		return ContainerSupport::prepare_row( $field['sub_fields'] ?? array(), is_array( $value ) ? $value : array() );
	}

	public function render( array $field, $value ): void {
		$subs = $field['sub_fields'] ?? array();
		printf( '<div class="nsol-group nsol-group--%s">', esc_attr( $field['layout'] ?? 'block' ) );
		printf( '<div class="nsol-cf-fields nsol-cf-labels-%s">', 'row' === ( $field['layout'] ?? 'block' ) ? 'left' : esc_attr( $field['_label_placement'] ?? 'top' ) );
		FieldRenderer::render_fields(
			$subs,
			FieldRenderer::values_by_key( $subs, $value ),
			array(
				'name'                  => $field['_input_name'],
				'label_placement'       => $field['_label_placement'] ?? 'top',
				'instruction_placement' => $field['_instruction_placement'] ?? 'label',
				'nested'                => true,
			)
		);
		echo '</div></div>';
	}

	public function format( $value, array $field ) {
		return ContainerSupport::format_row( $field['sub_fields'] ?? array(), $value );
	}
}
