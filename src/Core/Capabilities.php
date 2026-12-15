<?php
/**
 * Capability checks.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Single place that decides who may manage the plugin.
 */
final class Capabilities {

	/**
	 * Capability required to manage Nsol Custom Fields.
	 * Filterable via `nsol/capability`.
	 */
	public static function manage(): string {
		$cap = apply_filters( 'nsol/capability', 'manage_options' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'manage_options';
	}

	/**
	 * Whether the current user can manage the plugin.
	 */
	public static function current_user_can_manage(): bool {
		return current_user_can( self::manage() );
	}
}
