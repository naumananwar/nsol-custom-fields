<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\MediaFieldBase;

defined( 'ABSPATH' ) || exit;

final class ImageField extends MediaFieldBase {

	public function type(): string {
		return 'image';
	}

	public function label(): string {
		return __( 'Image', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-format-image';
	}

	public function category(): string {
		return 'content';
	}

	protected function media_kind(): string {
		return 'image';
	}

	public function settings_schema(): array {
		$sizes = array();
		foreach ( function_exists( 'get_intermediate_image_sizes' ) ? get_intermediate_image_sizes() : array( 'thumbnail', 'medium', 'large' ) as $size ) {
			$sizes[ $size ] = ucwords( str_replace( array( '_', '-' ), ' ', $size ) );
		}
		$sizes['full'] = __( 'Full', 'nsol-custom-fields' );

		return array_merge(
			array(
				$this->return_format_setting(),
				array( 'name' => 'preview_size', 'label' => __( 'Preview size', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'medium', 'choices' => $sizes ),
				array( 'name' => 'min_width', 'label' => __( 'Minimum width (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
				array( 'name' => 'max_width', 'label' => __( 'Maximum width (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
				array( 'name' => 'min_height', 'label' => __( 'Minimum height (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
				array( 'name' => 'max_height', 'label' => __( 'Maximum height (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			),
			$this->restriction_settings()
		);
	}
}
