<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\TextLikeField;

defined( 'ABSPATH' ) || exit;

final class UrlField extends TextLikeField {

	public function type(): string {
		return 'url';
	}

	public function label(): string {
		return __( 'URL', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-links';
	}

	protected function input_type(): string {
		return 'url';
	}

	public function sanitize( $value, array $field ) {
		return self::clean( $value );
	}

	/**
	 * Escape a URL for storage. A URL WordPress rejects (for example a javascript: link) is kept as plain text so
	 * validate() can report it instead of silently erasing it; it is never stored because validation fails.
	 *
	 * @param mixed $value Raw input.
	 */
	public static function clean( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$raw   = trim( (string) $value );
		$clean = esc_url_raw( $raw );
		return ( '' !== $raw && '' === $clean ) ? sanitize_text_field( $raw ) : $clean;
	}

	/**
	 * Whether a cleaned URL is acceptable: well formed and with a protocol WordPress allows. Pure apart from esc_url_raw.
	 */
	public static function is_acceptable( string $url ): bool {
		return self::is_valid_url( $url ) && '' !== esc_url_raw( $url );
	}

	/**
	 * Absolute URLs with an allowed protocol, or root/protocol relative paths. Pure.
	 */
	public static function is_valid_url( string $url ): bool {
		if ( 0 === strpos( $url, '/' ) ) {
			return true;
		}
		return false !== filter_var( $url, FILTER_VALIDATE_URL ) || 1 === preg_match( '~^(mailto|tel):[^\s]+$~i', $url );
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		if ( '' !== $value && ! self::is_acceptable( (string) $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid URL.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}
}
