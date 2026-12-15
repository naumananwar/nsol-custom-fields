<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\DateFieldBase;

defined( 'ABSPATH' ) || exit;

final class DateTimePickerField extends DateFieldBase {

	public function type(): string {
		return 'date_time_picker';
	}

	public function label(): string {
		return __( 'Date Time Picker', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-clock';
	}

	protected function kind(): string {
		return 'datetime';
	}

	protected function input_type(): string {
		return 'datetime-local';
	}

	protected function default_return_format(): string {
		return 'd/m/Y g:i a';
	}

	protected function storage_choices(): array {
		return array(
			'Y-m-d H:i:s' => __( 'YYYY-MM-DD HH:MM:SS (site time zone)', 'nsol-custom-fields' ),
			'U'           => __( 'Unix timestamp', 'nsol-custom-fields' ),
		);
	}
}
