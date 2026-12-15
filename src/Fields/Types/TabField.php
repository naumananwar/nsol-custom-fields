<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Presentational: starts a tab. The fields that follow belong to it until the next tab.
 * The edit-screen script builds the tab bar from these markers.
 */
final class TabField extends AbstractField {

	public function type(): string {
		return 'tab';
	}

	public function label(): string {
		return __( 'Tab', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-category';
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
		return array( 'tabs' );
	}

	public function supports( string $feature ): bool {
		return false;
	}

	public function settings_schema(): array {
		return array(
			array(
				'name'    => 'placement',
				'label'   => __( 'Placement', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'top',
				'choices' => array(
					'top'  => __( 'Top aligned', 'nsol-custom-fields' ),
					'left' => __( 'Left aligned', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'endpoint', 'label' => __( 'Start a new group of tabs here', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function wrapper_data( array $field ): array {
		return array(
			'placement' => (string) ( $field['placement'] ?? 'top' ),
			'endpoint'  => ! empty( $field['endpoint'] ) ? '1' : '0',
			'label'     => (string) $field['label'],
		);
	}

	public function sanitize( $value, array $field ) {
		return '';
	}

	public function render( array $field, $value ): void {
		echo '<span class="nsol-cf-tab-marker">' . esc_html( $field['label'] ) . '</span>';
	}
}
