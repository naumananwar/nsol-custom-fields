<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Presentational: a collapsible section. Fields that follow are inside it until an accordion with
 * "endpoint" is reached (which closes the section and shows nothing itself).
 */
final class AccordionField extends AbstractField {

	public function type(): string {
		return 'accordion';
	}

	public function label(): string {
		return __( 'Accordion', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-menu-alt3';
	}

	public function category(): string {
		return 'layout';
	}

	public function stores_value(): bool {
		return false;
	}

	public function show_label(): bool {
		return false;
	}

	public function assets(): array {
		return array( 'accordion' );
	}

	public function supports( string $feature ): bool {
		return false;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'open', 'label' => __( 'Open by default', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'multi_expand', 'label' => __( 'Allow other accordions to stay open', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'endpoint', 'label' => __( 'Endpoint (closes the previous accordion)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function wrapper_data( array $field ): array {
		return array(
			'open'         => ! empty( $field['open'] ) ? '1' : '0',
			'multi-expand' => ! empty( $field['multi_expand'] ) ? '1' : '0',
			'endpoint'     => ! empty( $field['endpoint'] ) ? '1' : '0',
			'label'        => (string) $field['label'],
		);
	}

	public function sanitize( $value, array $field ) {
		return '';
	}

	public function render( array $field, $value ): void {
		echo '<span class="nsol-cf-accordion-marker">' . esc_html( $field['label'] ) . '</span>';
	}
}
