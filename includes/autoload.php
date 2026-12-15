<?php
/**
 * Class autoloading.
 *
 * Uses the Composer autoloader when it exists and otherwise registers a minimal PSR-4
 * loader so the plugin runs from a plain ZIP without `composer install`.
 * Shared by the main plugin file and uninstall.php.
 *
 * @package Nsol\CustomFields
 */

defined( 'ABSPATH' ) || exit;

$nsol_cf_root = dirname( __DIR__ ) . '/';

if ( file_exists( $nsol_cf_root . 'vendor/autoload.php' ) ) {
	require_once $nsol_cf_root . 'vendor/autoload.php';
	return;
}

spl_autoload_register(
	static function ( string $class ) use ( $nsol_cf_root ): void {
		$prefix = 'Nsol\\CustomFields\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$file = $nsol_cf_root . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
