<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as array{url:string,title:string,target:string}; target is "" or "_blank".
 */
final class LinkField extends AbstractField {

	public function type(): string {
		return 'link';
	}

	public function label(): string {
		return __( 'Link', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-links';
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		return array(
			array(
				'name'    => 'return_format',
				'label'   => __( 'Return value', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'array',
				'choices' => array(
					'array' => __( 'Link array', 'nsol-custom-fields' ),
					'url'   => __( 'Link URL', 'nsol-custom-fields' ),
				),
			),
		);
	}

	public function is_empty( $value ): bool {
		return ! is_array( $value ) || '' === (string) ( $value['url'] ?? '' );
	}

	public function sanitize( $value, array $field ) {
		$value = is_array( $value ) ? $value : array();
		$url   = isset( $value['url'] ) ? UrlField::clean( $value['url'] ) : '';
		return array(
			'url'    => $url,
			'title'  => isset( $value['title'] ) && is_scalar( $value['title'] ) ? sanitize_text_field( (string) $value['title'] ) : '',
			'target' => ( isset( $value['target'] ) && '_blank' === $value['target'] ) ? '_blank' : '',
		);
	}

	public function validate( $value, array $field ) {
		if ( ! empty( $field['required'] ) && $this->is_empty( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is required.', 'nsol-custom-fields' ), $field['label'] );
		}
		if ( is_array( $value ) && '' !== $value['url'] && ! UrlField::is_acceptable( $value['url'] ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must contain a valid URL.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}

	public function prepare_save( $value, array $field ) {
		return $this->is_empty( $value ) ? '' : $value;
	}

	public function render( array $field, $value ): void {
		$value = is_array( $value ) ? $value + array( 'url' => '', 'title' => '', 'target' => '' ) : array( 'url' => '', 'title' => '', 'target' => '' );
		$name  = $field['_input_name'];
		$id    = $field['_input_id'];
		echo '<div class="nsol-cf-link">';
		printf( '<p><label for="%1$s">%2$s</label><input type="url" class="regular-text" id="%1$s" name="%3$s[url]" value="%4$s"%5$s /></p>', esc_attr( $id ), esc_html__( 'URL', 'nsol-custom-fields' ), esc_attr( $name ), esc_attr( $value['url'] ), ! empty( $field['required'] ) ? ' aria-required="true"' : '' );
		printf( '<p><label for="%1$s-title">%2$s</label><input type="text" class="regular-text" id="%1$s-title" name="%3$s[title]" value="%4$s" /></p>', esc_attr( $id ), esc_html__( 'Link text', 'nsol-custom-fields' ), esc_attr( $name ), esc_attr( $value['title'] ) );
		printf( '<p><label><input type="checkbox" name="%1$s[target]" value="_blank"%2$s /> %3$s</label></p>', esc_attr( $name ), checked( '_blank', $value['target'], false ), esc_html__( 'Open in a new tab', 'nsol-custom-fields' ) );
		echo '</div>';
	}

	public function format( $value, array $field ) {
		if ( ! is_array( $value ) || '' === (string) ( $value['url'] ?? '' ) ) {
			return 'url' === ( $field['return_format'] ?? 'array' ) ? '' : array();
		}
		$value = $value + array( 'title' => '', 'target' => '' );
		return 'url' === ( $field['return_format'] ?? 'array' ) ? $value['url'] : $value;
	}
}
