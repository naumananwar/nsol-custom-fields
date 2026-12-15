<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the URL; returns the provider's embed HTML (cached for a day).
 */
final class OembedField extends AbstractField {

	public function type(): string {
		return 'oembed';
	}

	public function label(): string {
		return __( 'oEmbed', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-format-video';
	}

	public function category(): string {
		return 'content';
	}

	public function assets(): array {
		return array( 'oembed' );
	}

	public function supports( string $feature ): bool {
		return 'default_value' !== $feature;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'width', 'label' => __( 'Embed width', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 50, 'instructions' => __( 'Leave blank to use the provider default.', 'nsol-custom-fields' ) ),
			array( 'name' => 'height', 'label' => __( 'Embed height', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 50 ),
		);
	}

	public function sanitize( $value, array $field ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$raw   = trim( (string) $value );
		$clean = esc_url_raw( $raw, array( 'http', 'https' ) );
		return ( '' !== $raw && '' === $clean ) ? sanitize_text_field( $raw ) : $clean;
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' !== $value && ( ! preg_match( '~^https?://~i', (string) $value ) || ! UrlField::is_valid_url( (string) $value ) ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid http or https URL.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}

	public function render( array $field, $value ): void {
		printf(
			'<div class="nsol-oembed" data-width="%1$s" data-height="%2$s"><input type="url" class="large-text nsol-oembed__url" value="%3$s"%4$s /><div class="nsol-oembed__preview" aria-live="polite"></div></div>',
			esc_attr( (string) ( $field['width'] ?? '' ) ),
			esc_attr( (string) ( $field['height'] ?? '' ) ),
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			$this->common_attributes( $field ) // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		);
	}

	public function format( $value, array $field ) {
		$url = is_scalar( $value ) ? (string) $value : '';
		if ( '' === $url ) {
			return '';
		}
		$args = array_filter(
			array(
				'width'  => (int) ( $field['width'] ?? 0 ),
				'height' => (int) ( $field['height'] ?? 0 ),
			)
		);
		$key  = 'nsol_cf_oembed_' . md5( $url . wp_json_encode( $args ) );
		$html = get_transient( $key );
		if ( false === $html ) {
			$html = wp_oembed_get( $url, $args );
			set_transient( $key, false === $html ? '' : $html, false === $html ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		}
		return is_string( $html ) ? $html : '';
	}
}
