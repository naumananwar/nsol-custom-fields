<?php
/**
 * Validation of admin menu icons.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

defined( 'ABSPATH' ) || exit;

final class MenuIcon {

	/**
	 * Accepted: empty, "none", "div", a Dashicons class, an http(s) URL, or an inline base64 SVG data URI.
	 * Pure.
	 */
	public static function is_valid( string $icon ): bool {
		if ( '' === $icon || 'none' === $icon || 'div' === $icon ) {
			return true;
		}
		if ( 1 === preg_match( '/^dashicons-[a-z0-9-]{1,60}$/', $icon ) ) {
			return true;
		}
		if ( 1 === preg_match( '#^https?://[^\s"\'<>]+$#i', $icon ) ) {
			return true;
		}
		return 1 === preg_match( '#^data:image/svg\+xml;base64,[A-Za-z0-9+/=]{1,60000}$#', $icon );
	}
}
