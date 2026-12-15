<?php
/**
 * Bounded error/debug log kept in a non-autoloaded option.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Errors are never swallowed silently: they are recorded here and visible on the Settings screen.
 */
final class Logger {

	public const OPTION      = 'nsol_cf_log';
	public const MAX_ENTRIES = 200;

	private const RANK = array(
		'error'   => 1,
		'warning' => 2,
		'debug'   => 3,
	);

	/**
	 * Whether a message of this level should be stored under the given threshold. Pure.
	 *
	 * @param string $level     Message level.
	 * @param string $threshold Configured log_level setting.
	 */
	public static function should_log( string $level, string $threshold ): bool {
		if ( ! isset( self::RANK[ $level ], self::RANK[ $threshold ] ) ) {
			return false; // 'off' or unknown threshold.
		}
		return self::RANK[ $level ] <= self::RANK[ $threshold ];
	}

	/**
	 * Record a message.
	 *
	 * @param string              $level   error|warning|debug.
	 * @param string              $message Human readable message.
	 * @param array<string,mixed> $context Extra data (JSON-encoded, truncated).
	 */
	public static function log( string $level, string $message, array $context = array() ): void {
		if ( ! self::should_log( $level, (string) Settings::get( 'log_level', 'error' ) ) ) {
			return;
		}
		$entries   = self::entries();
		$entries[] = array(
			'time'    => time(),
			'level'   => $level,
			'message' => mb_substr( $message, 0, 1000 ),
			'context' => $context ? mb_substr( (string) wp_json_encode( $context ), 0, 2000 ) : '',
		);
		if ( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, -self::MAX_ENTRIES );
		}
		update_option( self::OPTION, $entries, false );
	}

	public static function error( string $message, array $context = array() ): void {
		self::log( 'error', $message, $context );
	}

	public static function warning( string $message, array $context = array() ): void {
		self::log( 'warning', $message, $context );
	}

	public static function debug( string $message, array $context = array() ): void {
		self::log( 'debug', $message, $context );
	}

	/**
	 * Stored entries, oldest first.
	 *
	 * @return array<int,array{time:int,level:string,message:string,context:string}>
	 */
	public static function entries(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Delete all entries.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
