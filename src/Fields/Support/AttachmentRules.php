<?php
/**
 * File and image restriction checks (pure; WordPress supplies the facts).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

defined( 'ABSPATH' ) || exit;

final class AttachmentRules {

	/**
	 * Parse "jpg, png .pdf" into ['jpg','png','pdf'].
	 *
	 * @return string[]
	 */
	public static function extensions( string $list ): array {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', strtolower( $list ) ) ?: array() as $ext ) {
			$ext = ltrim( $ext, '.' );
			if ( '' !== $ext && preg_match( '/^[a-z0-9]{1,10}$/', $ext ) ) {
				$out[] = $ext;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Check an attachment against a field's restrictions.
	 *
	 * @param array{ext:string,size:int,width:int,height:int,is_image:bool} $facts Facts about the attachment.
	 * @param array<string,mixed>                                           $field Field settings.
	 * @return string|null Error message, or null when allowed.
	 */
	public static function check( array $facts, array $field ): ?string {
		$label = (string) ( $field['label'] ?? '' );

		if ( 'image' === ( $field['type'] ?? '' ) && ! $facts['is_image'] ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be an image.', 'nsol-custom-fields' ), $label );
		}

		$allowed = self::extensions( (string) ( $field['mime_types'] ?? '' ) );
		if ( $allowed && ! in_array( strtolower( $facts['ext'] ), $allowed, true ) ) {
			/* translators: 1: field label, 2: allowed extensions */
			return sprintf( __( '%1$s must be one of these file types: %2$s.', 'nsol-custom-fields' ), $label, implode( ', ', $allowed ) );
		}

		$min_mb = (float) ( $field['min_size'] ?? 0 );
		$max_mb = (float) ( $field['max_size'] ?? 0 );
		// A negative size means the file is not available locally (offloaded media), so size limits cannot be checked.
		if ( $facts['size'] >= 0 && $min_mb > 0 && $facts['size'] < $min_mb * 1048576 ) {
			/* translators: 1: field label, 2: size in MB */
			return sprintf( __( '%1$s must be at least %2$s MB.', 'nsol-custom-fields' ), $label, $min_mb );
		}
		if ( $facts['size'] >= 0 && $max_mb > 0 && $facts['size'] > $max_mb * 1048576 ) {
			/* translators: 1: field label, 2: size in MB */
			return sprintf( __( '%1$s must be at most %2$s MB.', 'nsol-custom-fields' ), $label, $max_mb );
		}

		if ( $facts['is_image'] ) {
			foreach ( array( 'min_width' => array( 'width', '<' ), 'min_height' => array( 'height', '<' ), 'max_width' => array( 'width', '>' ), 'max_height' => array( 'height', '>' ) ) as $setting => $rule ) {
				$limit = (int) ( $field[ $setting ] ?? 0 );
				if ( $limit <= 0 ) {
					continue;
				}
				$actual = $facts[ $rule[0] ];
				if ( ( '<' === $rule[1] && $actual < $limit ) || ( '>' === $rule[1] && $actual > $limit ) ) {
					/* translators: 1: field label, 2: setting name, 3: limit in pixels */
					return sprintf( __( '%1$s image %2$s must be %3$d px.', 'nsol-custom-fields' ), $label, str_replace( '_', ' ', $setting ), $limit );
				}
			}
		}
		return null;
	}
}
