<?php
/**
 * Finds block template files safely.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * A block template is PHP that gets included, so where it may come from matters. Definitions created in the admin
 * can only name a path relative to a template directory (the active theme's `nsol-blocks` folder by default);
 * absolute paths are accepted only from code (`nsol_register_block()`), which is already trusted.
 */
final class TemplateResolver {

	/**
	 * A relative path that cannot escape its directory: letters, digits, `.`, `_`, `-` and `/`, ending in .php,
	 * no `..`, no leading slash, no drive letters or stream wrappers. Pure.
	 */
	public static function is_safe_relative( string $path ): bool {
		if ( '' === $path || strlen( $path ) > 190 || '.php' !== substr( $path, -4 ) ) {
			return false;
		}
		if ( 1 !== preg_match( '#^[A-Za-z0-9][A-Za-z0-9._/-]*$#', $path ) ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment || false !== strpos( $segment, '..' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * First existing template, searched in order. The real path must stay inside its directory (so a symlink inside
	 * the theme cannot point elsewhere).
	 *
	 * @param string   $relative Safe relative path.
	 * @param string[] $dirs     Directories to search.
	 */
	public static function resolve( string $relative, array $dirs ): ?string {
		if ( ! self::is_safe_relative( $relative ) ) {
			return null;
		}
		foreach ( $dirs as $dir ) {
			$root = realpath( $dir );
			if ( false === $root ) {
				continue;
			}
			$file = realpath( $root . '/' . $relative );
			if ( false !== $file && is_file( $file ) && 0 === strpos( $file, $root . DIRECTORY_SEPARATOR ) ) {
				return $file;
			}
		}
		return null;
	}
}
