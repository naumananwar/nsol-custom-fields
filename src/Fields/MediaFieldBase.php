<?php
/**
 * Base for image and file fields (WordPress Media Library attachments).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Support\AttachmentRules;

defined( 'ABSPATH' ) || exit;

/**
 * The stored value is the attachment ID.
 */
abstract class MediaFieldBase extends AbstractField {

	/** "image" or "file". */
	abstract protected function media_kind(): string;

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function assets(): array {
		return array( 'media' );
	}

	/**
	 * Restriction settings shared by both media types.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function restriction_settings(): array {
		return array(
			array( 'name' => 'mime_types', 'label' => __( 'Allowed file types', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '', 'instructions' => __( 'Comma separated extensions, for example jpg, png. Leave blank to allow all.', 'nsol-custom-fields' ) ),
			array( 'name' => 'min_size', 'label' => __( 'Minimum file size (MB)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max_size', 'label' => __( 'Maximum file size (MB)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
		);
	}

	protected function return_format_setting(): array {
		return array(
			'name'    => 'return_format',
			'label'   => __( 'Return value', 'nsol-custom-fields' ),
			'kind'    => 'select',
			'default' => 'array',
			'choices' => array(
				'array' => __( 'Array', 'nsol-custom-fields' ),
				'url'   => __( 'URL', 'nsol-custom-fields' ),
				'id'    => __( 'ID', 'nsol-custom-fields' ),
			),
		);
	}

	public function is_empty( $value ): bool {
		return ! is_numeric( $value ) || (int) $value <= 0;
	}

	public function sanitize( $value, array $field ) {
		return ( is_scalar( $value ) && ctype_digit( trim( (string) $value ) ) && (int) $value > 0 ) ? (int) $value : '';
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' === $value ) {
			return true;
		}
		$id = (int) $value;
		if ( 'attachment' !== get_post_type( $id ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s refers to a file that no longer exists.', 'nsol-custom-fields' ), $field['label'] );
		}
		$facts = self::facts( $id );
		return AttachmentRules::check( $facts, $field + array( 'type' => $this->type() ) ) ?? true;
	}

	/**
	 * The facts AttachmentRules needs about an attachment.
	 *
	 * @return array{ext:string,size:int,width:int,height:int,is_image:bool}
	 */
	public static function facts( int $id ): array {
		$path = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		return array(
			'ext'      => strtolower( (string) pathinfo( (string) ( $path ?: wp_get_attachment_url( $id ) ), PATHINFO_EXTENSION ) ),
			'size'     => ( $path && file_exists( $path ) ) ? (int) filesize( $path ) : -1,
			'width'    => is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0,
			'height'   => is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0,
			'is_image' => (bool) wp_attachment_is_image( $id ),
		);
	}

	public function render( array $field, $value ): void {
		$id = is_numeric( $value ) ? (int) $value : 0;
		printf(
			'<div class="nsol-media" data-kind="%1$s" data-preview-size="%2$s" data-title="%3$s" data-button="%4$s">',
			esc_attr( $this->media_kind() ),
			esc_attr( (string) ( $field['preview_size'] ?? 'medium' ) ),
			esc_attr( $field['label'] ),
			esc_attr( 'image' === $this->media_kind() ? __( 'Use this image', 'nsol-custom-fields' ) : __( 'Use this file', 'nsol-custom-fields' ) )
		);
		printf( '<input type="hidden" id="%1$s" name="%2$s" value="%3$s" />', esc_attr( $field['_input_id'] ), esc_attr( $field['_input_name'] ), $id ? esc_attr( (string) $id ) : '' );
		echo '<div class="nsol-media__preview">' . $this->preview_html( $id, $field ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside preview_html().
		echo '<p class="nsol-media__actions">';
		printf( '<button type="button" class="button nsol-media__add">%s</button> ', esc_html( 'image' === $this->media_kind() ? ( $id ? __( 'Replace image', 'nsol-custom-fields' ) : __( 'Add image', 'nsol-custom-fields' ) ) : ( $id ? __( 'Replace file', 'nsol-custom-fields' ) : __( 'Add file', 'nsol-custom-fields' ) ) ) );
		printf( '<button type="button" class="button-link button-link-delete nsol-media__remove"%s>%s</button>', $id ? '' : ' hidden', esc_html__( 'Remove', 'nsol-custom-fields' ) );
		echo '</p></div>';
	}

	/**
	 * Preview markup for an attachment ID (0 = nothing selected). Output is escaped.
	 *
	 * @param array<string,mixed> $field Field.
	 */
	protected function preview_html( int $id, array $field ): string {
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return '';
		}
		if ( wp_attachment_is_image( $id ) && 'image' === $this->media_kind() ) {
			return wp_get_attachment_image( $id, (string) ( $field['preview_size'] ?? 'medium' ), false, array( 'class' => 'nsol-media__image' ) );
		}
		$path = get_attached_file( $id );
		return sprintf(
			'<span class="dashicons dashicons-media-default" aria-hidden="true"></span> <a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
			esc_url( (string) wp_get_attachment_url( $id ) ),
			esc_html( $path ? wp_basename( $path ) : get_the_title( $id ) )
		);
	}

	public function format( $value, array $field ) {
		$id = is_numeric( $value ) ? (int) $value : 0;
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return 'array' === ( $field['return_format'] ?? 'array' ) ? array() : ( 'id' === ( $field['return_format'] ?? '' ) ? 0 : '' );
		}
		switch ( $field['return_format'] ?? 'array' ) {
			case 'id':
				return $id;
			case 'url':
				return (string) wp_get_attachment_url( $id );
			default:
				return self::attachment_array( $id );
		}
	}

	/**
	 * Describe an attachment as an array (also used by the gallery field).
	 *
	 * @return array<string,mixed>
	 */
	public static function attachment_array( int $id ): array {
		$post = get_post( $id );
		if ( ! $post ) {
			return array();
		}
		$path = get_attached_file( $id );
		$mime = (string) $post->post_mime_type;
		$meta = wp_get_attachment_metadata( $id );
		$out  = array(
			'ID'          => $id,
			'title'       => $post->post_title,
			'filename'    => $path ? wp_basename( $path ) : '',
			'filesize'    => ( $path && file_exists( $path ) ) ? (int) filesize( $path ) : 0,
			'url'         => (string) wp_get_attachment_url( $id ),
			'link'        => (string) get_attachment_link( $id ),
			'alt'         => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'description' => $post->post_content,
			'caption'     => $post->post_excerpt,
			'mime_type'   => $mime,
			'type'        => (string) strtok( $mime, '/' ),
			'subtype'     => (string) ( strpos( $mime, '/' ) !== false ? substr( $mime, strpos( $mime, '/' ) + 1 ) : '' ),
			'width'       => is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0,
			'height'      => is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0,
		);
		if ( wp_attachment_is_image( $id ) ) {
			$sizes = array();
			foreach ( get_intermediate_image_sizes() as $size ) {
				$src = wp_get_attachment_image_src( $id, $size );
				if ( $src ) {
					$sizes[ $size ]             = $src[0];
					$sizes[ $size . '-width' ]  = (int) $src[1];
					$sizes[ $size . '-height' ] = (int) $src[2];
				}
			}
			$out['sizes'] = $sizes;
		}
		return $out;
	}
}
