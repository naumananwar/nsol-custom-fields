<?php
/**
 * Remembers field errors across the redirect that follows a save.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

defined( 'ABSPATH' ) || exit;

final class ErrorBag {

	/** @var array<string,array<string,string>> */
	private static array $taken = array();

	private static function key( string $scope ): string {
		return 'nsol_cf_err_' . get_current_user_id() . '_' . substr( md5( $scope ), 0, 12 );
	}

	/**
	 * @param string               $scope  Where the save happened, e.g. "user" or "options:theme".
	 * @param array<string,string> $errors Field key => message.
	 */
	public static function remember( string $scope, array $errors ): void {
		if ( $errors ) {
			set_transient( self::key( $scope ), $errors, 5 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( self::key( $scope ) );
		}
	}

	/**
	 * Read (once per request) and clear the errors of a scope.
	 *
	 * @return array<string,string>
	 */
	public static function take( string $scope ): array {
		if ( ! isset( self::$taken[ $scope ] ) ) {
			$stored = get_transient( self::key( $scope ) );
			if ( false !== $stored ) {
				delete_transient( self::key( $scope ) );
			}
			self::$taken[ $scope ] = is_array( $stored ) ? $stored : array();
		}
		return self::$taken[ $scope ];
	}

	/**
	 * Echo an admin notice listing the fields that were not saved.
	 */
	public static function notice( string $scope ): void {
		$errors = self::take( $scope );
		if ( ! $errors ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Some custom fields were not saved:', 'nsol-custom-fields' ) . '</p><ul>';
		foreach ( $errors as $message ) {
			foreach ( explode( "\n", $message ) as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
		}
		echo '</ul></div>';
	}
}
