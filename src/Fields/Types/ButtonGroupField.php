<?php
namespace Nsol\CustomFields\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Same data as Radio, displayed as a row of toggle buttons.
 */
final class ButtonGroupField extends RadioField {

	public function type(): string {
		return 'button_group';
	}

	public function label(): string {
		return __( 'Button Group', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-button';
	}

	protected function list_class( array $field ): string {
		return 'nsol-cf-choices nsol-cf-btn-group is-' . ( $field['layout'] ?? 'horizontal' );
	}

	protected function extra_settings(): array {
		$settings = parent::extra_settings();
		foreach ( $settings as &$entry ) {
			if ( 'layout' === $entry['name'] ) {
				$entry['default'] = 'horizontal';
			}
		}
		return $settings;
	}
}
