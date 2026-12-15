<?php
/**
 * Safe output of field values for `nsol_the_field()`.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

defined( 'ABSPATH' ) || exit;

final class Output {

	/** Field types whose value is HTML written by an editor; everything else is plain text. */
	public const HTML_TYPES = array( 'wysiwyg', 'textarea', 'oembed', 'message' );

	/**
	 * Turn a formatted value into escaped text that is safe to echo.
	 *
	 * - HTML types go through wp_kses_post(); every other string is escaped with esc_html().
	 * - A list of scalars becomes a comma separated list; true becomes "1"; false and null become "".
	 * - An image / file array prints its URL; posts print their title, terms their name, users their display name.
	 * - Anything else that is structured (rows, groups) prints nothing: loop over it instead.
	 *
	 * @param mixed  $value Formatted value.
	 * @param string $type  Field type slug ("" when the field is unknown).
	 */
	public static function to_html( $value, string $type = '' ): string {
		if ( null === $value || false === $value || '' === $value ) {
			return '';
		}
		if ( true === $value ) {
			return '1';
		}
		if ( is_scalar( $value ) ) {
			return in_array( $type, self::HTML_TYPES, true ) ? wp_kses_post( (string) $value ) : esc_html( (string) $value );
		}
		if ( $value instanceof \WP_Post ) {
			return esc_html( get_the_title( $value ) );
		}
		if ( $value instanceof \WP_Term ) {
			return esc_html( $value->name );
		}
		if ( $value instanceof \WP_User ) {
			return esc_html( $value->display_name );
		}
		if ( is_array( $value ) ) {
			if ( isset( $value['url'] ) && is_string( $value['url'] ) ) {
				return esc_url( $value['url'] );
			}
			$parts = array();
			foreach ( $value as $item ) {
				$text = ( is_scalar( $item ) || $item instanceof \WP_Post || $item instanceof \WP_Term || $item instanceof \WP_User || ( is_array( $item ) && isset( $item['url'] ) ) )
					? self::to_html( $item, $type )
					: '';
				if ( '' !== $text ) {
					$parts[] = $text;
				}
			}
			return implode( ', ', $parts );
		}
		return '';
	}
}
