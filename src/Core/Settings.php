<?php
/**
 * Plugin settings: defaults, normalisation and access.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Settings stored in a single, non-autoloaded option.
 */
final class Settings {

	public const OPTION = 'nsol_cf_settings';

	public const LOG_LEVELS = array( 'off', 'error', 'warning', 'debug' );

	/**
	 * Default values. Every key here is the complete list of valid settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'delete_data_on_uninstall' => false,
			'google_maps_api_key'      => '',
			'log_level'                => 'error',
		);
	}

	/**
	 * Normalise raw input into a valid settings array. Pure: no WordPress calls.
	 * Unknown keys are dropped; missing keys fall back to defaults.
	 *
	 * @param mixed $raw Raw submitted value.
	 * @return array<string,mixed>
	 */
	public static function normalize( $raw ): array {
		$defaults = self::defaults();
		$raw      = is_array( $raw ) ? $raw : array();
		$out      = $defaults;

		$out['delete_data_on_uninstall'] = ! empty( $raw['delete_data_on_uninstall'] )
			&& filter_var( $raw['delete_data_on_uninstall'], FILTER_VALIDATE_BOOLEAN );

		$key                       = isset( $raw['google_maps_api_key'] ) && is_string( $raw['google_maps_api_key'] ) ? $raw['google_maps_api_key'] : '';
		$out['google_maps_api_key'] = substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $key ), 0, 128 );

		$level            = isset( $raw['log_level'] ) && is_string( $raw['log_level'] ) ? $raw['log_level'] : $defaults['log_level'];
		$out['log_level'] = in_array( $level, self::LOG_LEVELS, true ) ? $level : $defaults['log_level'];

		return $out;
	}

	/**
	 * Settings API sanitize callback.
	 *
	 * @param mixed $raw Raw submitted value.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $raw ): array {
		return self::normalize( $raw );
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		return self::normalize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Create the option (autoload off) without overwriting an existing one.
	 */
	public static function install(): void {
		add_option( self::OPTION, self::defaults(), '', false );
	}
}
