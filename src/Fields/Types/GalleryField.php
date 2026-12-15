<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\MediaFieldBase;
use Nsol\CustomFields\Fields\Support\AttachmentRules;

defined( 'ABSPATH' ) || exit;

/**
 * An ordered list of images from the Media Library, stored as a list of attachment IDs.
 */
final class GalleryField extends AbstractField {

	public function type(): string {
		return 'gallery';
	}

	public function label(): string {
		return __( 'Gallery', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-format-gallery';
	}

	public function category(): string {
		return 'content';
	}

	public function assets(): array {
		return array( 'media', 'gallery' );
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		$sizes = array();
		foreach ( function_exists( 'get_intermediate_image_sizes' ) ? get_intermediate_image_sizes() : array( 'thumbnail', 'medium', 'large' ) as $size ) {
			$sizes[ $size ] = ucwords( str_replace( array( '_', '-' ), ' ', $size ) );
		}
		$sizes['full'] = __( 'Full', 'nsol-custom-fields' );

		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum images', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max', 'label' => __( 'Maximum images', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0, 'instructions' => __( 'Leave blank for no limit.', 'nsol-custom-fields' ) ),
			array(
				'name'    => 'insert',
				'label'   => __( 'Add new images to the', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'append',
				'choices' => array(
					'append'  => __( 'End', 'nsol-custom-fields' ),
					'prepend' => __( 'Beginning', 'nsol-custom-fields' ),
				),
			),
			array(
				'name'    => 'return_format',
				'label'   => __( 'Return value', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'array',
				'choices' => array(
					'array' => __( 'Array of images', 'nsol-custom-fields' ),
					'url'   => __( 'Array of URLs', 'nsol-custom-fields' ),
					'id'    => __( 'Array of IDs', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'preview_size', 'label' => __( 'Thumbnail size', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'thumbnail', 'choices' => $sizes ),
			array( 'name' => 'min_width', 'label' => __( 'Minimum width (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max_width', 'label' => __( 'Maximum width (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'min_height', 'label' => __( 'Minimum height (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max_height', 'label' => __( 'Maximum height (px)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'mime_types', 'label' => __( 'Allowed file types', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => __( 'Comma separated extensions, for example jpg, png.', 'nsol-custom-fields' ) ),
			array( 'name' => 'min_size', 'label' => __( 'Minimum file size (MB)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max_size', 'label' => __( 'Maximum file size (MB)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		if ( '' !== $out['min'] && '' !== $out['max'] && $out['max'] > 0 && $out['min'] > $out['max'] ) {
			list( $out['min'], $out['max'] ) = array( $out['max'], $out['min'] );
		}
		return $out;
	}

	/**
	 * @param mixed $value Stored or submitted value.
	 * @return int[]
	 */
	private function ids( $value ): array {
		$items = is_array( $value ) ? $value : ( '' === $value || null === $value ? array() : array( $value ) );
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && ctype_digit( trim( (string) $item ) ) && (int) $item > 0 ) {
				$out[] = (int) $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function is_empty( $value ): bool {
		return array() === $this->ids( $value );
	}

	public function default_value( array $field ) {
		return null;
	}

	public function sanitize( $value, array $field ) {
		return $this->ids( $value );
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$ids = $this->ids( $value );
		$min = (int) ( $field['min'] ?? 0 );
		$max = (int) ( $field['max'] ?? 0 );
		if ( $min > 0 && count( $ids ) < $min ) {
			/* translators: 1: field label, 2: minimum images */
			return sprintf( _n( '%1$s needs at least %2$d image.', '%1$s needs at least %2$d images.', $min, 'nsol-custom-fields' ), $field['label'], $min );
		}
		if ( $max > 0 && count( $ids ) > $max ) {
			/* translators: 1: field label, 2: maximum images */
			return sprintf( _n( '%1$s allows at most %2$d image.', '%1$s allows at most %2$d images.', $max, 'nsol-custom-fields' ), $field['label'], $max );
		}
		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				/* translators: 1: field label, 2: attachment ID */
				return sprintf( __( '%1$s: file %2$d no longer exists.', 'nsol-custom-fields' ), $field['label'], $id );
			}
			$error = AttachmentRules::check( MediaFieldBase::facts( $id ), $field + array( 'type' => 'image' ) );
			if ( null !== $error ) {
				return $error;
			}
		}
		return true;
	}

	public function wrapper_data( array $field ): array {
		return array();
	}

	public function render( array $field, $value ): void {
		$ids  = $this->ids( $value );
		$size = (string) ( $field['preview_size'] ?? 'thumbnail' );
		printf(
			'<div class="nsol-gallery" data-min="%1$d" data-max="%2$d" data-insert="%3$s" data-preview-size="%4$s" data-name="%5$s" data-title="%6$s">',
			(int) ( $field['min'] ?? 0 ),
			(int) ( $field['max'] ?? 0 ),
			esc_attr( (string) ( $field['insert'] ?? 'append' ) ),
			esc_attr( $size ),
			esc_attr( $field['_input_name'] ),
			esc_attr( $field['label'] )
		);
		printf( '<input type="hidden" class="nsol-gallery__marker" name="%s[]" value="" />', esc_attr( $field['_input_name'] ) );
		echo '<ul class="nsol-gallery__list">';
		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			printf(
				'<li data-id="%1$d" draggable="true">%2$s<input type="hidden" name="%3$s[]" value="%1$d" /><button type="button" class="nsol-gallery__remove" aria-label="%4$s">&times;</button></li>',
				(int) $id,
				wp_get_attachment_image( $id, $size, true ), // Escaped by WordPress.
				esc_attr( $field['_input_name'] ),
				esc_attr__( 'Remove image', 'nsol-custom-fields' )
			);
		}
		echo '</ul>';
		printf( '<p class="nsol-gallery__footer"><button type="button" class="button nsol-gallery__add">%s</button> <span class="nsol-gallery__count description"></span></p>', esc_html__( 'Add images', 'nsol-custom-fields' ) );
		echo '</div>';
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( $this->ids( $value ) as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			switch ( $field['return_format'] ?? 'array' ) {
				case 'id':
					$out[] = $id;
					break;
				case 'url':
					$out[] = (string) wp_get_attachment_url( $id );
					break;
				default:
					$out[] = MediaFieldBase::attachment_array( $id );
			}
		}
		return $out;
	}
}
