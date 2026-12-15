<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\MediaFieldBase;

defined( 'ABSPATH' ) || exit;

final class FileField extends MediaFieldBase {

	public function type(): string {
		return 'file';
	}

	public function label(): string {
		return __( 'File', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-media-default';
	}

	public function category(): string {
		return 'content';
	}

	protected function media_kind(): string {
		return 'file';
	}

	public function settings_schema(): array {
		return array_merge( array( $this->return_format_setting() ), $this->restriction_settings() );
	}
}
