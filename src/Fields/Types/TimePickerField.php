<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\DateFieldBase;

defined( 'ABSPATH' ) || exit;

final class TimePickerField extends DateFieldBase {

	public function type(): string {
		return 'time_picker';
	}

	public function label(): string {
		return __( 'Time Picker', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-backup';
	}

	protected function kind(): string {
		return 'time';
	}

	protected function input_type(): string {
		return 'time';
	}

	protected function default_return_format(): string {
		return 'g:i a';
	}

	protected function storage_choices(): array {
		return array(
			'H:i:s' => __( 'HH:MM:SS', 'nsol-custom-fields' ),
			'H:i'   => __( 'HH:MM', 'nsol-custom-fields' ),
		);
	}
}
