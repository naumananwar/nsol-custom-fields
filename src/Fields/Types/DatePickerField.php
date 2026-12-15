<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\DateFieldBase;

defined( 'ABSPATH' ) || exit;

final class DatePickerField extends DateFieldBase {

	public function type(): string {
		return 'date_picker';
	}

	public function label(): string {
		return __( 'Date Picker', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-calendar-alt';
	}

	protected function kind(): string {
		return 'date';
	}

	protected function input_type(): string {
		return 'date';
	}

	protected function default_return_format(): string {
		return 'd/m/Y';
	}

	protected function storage_choices(): array {
		return array(
			'Ymd'   => __( 'YYYYMMDD (compatible with ACF)', 'nsol-custom-fields' ),
			'Y-m-d' => __( 'YYYY-MM-DD', 'nsol-custom-fields' ),
			'U'     => __( 'Unix timestamp (midnight UTC)', 'nsol-custom-fields' ),
		);
	}
}
