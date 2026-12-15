<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

final class WysiwygField extends AbstractField {

	public function type(): string {
		return 'wysiwyg';
	}

	public function label(): string {
		return __( 'WYSIWYG Editor', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-edit-page';
	}

	public function category(): string {
		return 'content';
	}

	public function assets(): array {
		return array( 'editor' );
	}

	public function supports( string $feature ): bool {
		return 'placeholder' !== $feature;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'tabs', 'label' => __( 'Tabs', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'all', 'choices' => array( 'all' => __( 'Visual and Text', 'nsol-custom-fields' ), 'visual' => __( 'Visual only', 'nsol-custom-fields' ), 'text' => __( 'Text only', 'nsol-custom-fields' ) ) ),
			array( 'name' => 'toolbar', 'label' => __( 'Toolbar', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'full', 'choices' => array( 'full' => __( 'Full', 'nsol-custom-fields' ), 'basic' => __( 'Basic', 'nsol-custom-fields' ) ) ),
			array( 'name' => 'media_upload', 'label' => __( 'Show the Add Media button', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => true ),
			array( 'name' => 'rows', 'label' => __( 'Editor height (rows)', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => 10, 'min' => 3, 'max' => 50 ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out         = parent::sanitize_settings( $settings );
		$out['rows'] = '' === $out['rows'] ? 10 : max( 3, min( 50, (int) $out['rows'] ) );
		return $out;
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
	}

	public function render( array $field, $value ): void {
		if ( ! empty( $field['_nested'] ) ) {
			// Inside rows the editor is created (and re-created when rows move) by editors.js.
			printf(
				'<textarea class="nsol-wysiwyg wp-editor-area" id="%1$s" name="%2$s" rows="%3$d" data-tabs="%4$s" data-toolbar="%5$s" data-media="%6$s">%7$s</textarea>',
				esc_attr( $field['_input_id'] ),
				esc_attr( $field['_input_name'] ),
				(int) ( $field['rows'] ?? 10 ),
				esc_attr( (string) ( $field['tabs'] ?? 'all' ) ),
				esc_attr( (string) ( $field['toolbar'] ?? 'full' ) ),
				! empty( $field['media_upload'] ) ? '1' : '0',
				esc_textarea( is_scalar( $value ) ? (string) $value : '' )
			);
			return;
		}
		$tabs     = $field['tabs'] ?? 'all';
		$basic    = 'basic' === ( $field['toolbar'] ?? 'full' );
		$editorid = 'nsolcf_' . preg_replace( '/[^a-z0-9_]/', '_', strtolower( $field['key'] ) );
		wp_editor(
			is_scalar( $value ) ? (string) $value : '',
			$editorid,
			array(
				'textarea_name' => $field['_input_name'],
				'textarea_rows' => (int) ( $field['rows'] ?? 10 ),
				'media_buttons' => ! empty( $field['media_upload'] ),
				'tinymce'       => 'text' === $tabs ? false : ( $basic ? array( 'toolbar1' => 'bold,italic,underline,link,unlink,bullist,numlist,undo,redo', 'toolbar2' => '' ) : true ),
				'quicktags'     => 'visual' === $tabs ? false : true,
				'default_editor' => 'text' === $tabs ? 'html' : '',
			)
		);
	}

	public function format( $value, array $field ) {
		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return '';
		}
		$html = wpautop( (string) $value );
		$html = shortcode_unautop( $html );
		$html = do_shortcode( $html );
		$html = function_exists( 'wp_filter_content_tags' ) ? wp_filter_content_tags( $html ) : $html;
		return convert_smilies( $html );
	}
}
