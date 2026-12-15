<?php
/**
 * Naming rules for stored values and configuration keys.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * The storage contract. Values live in native WordPress meta using the same conventions as
 * Advanced Custom Fields, so existing data is readable without conversion:
 *
 *   {name}                  the value
 *   _{name}                 the field key that describes the value (the "reference")
 *   {parent}_{i}_{sub}      sub field of repeater row i (and layouts of flexible content)
 *   {parent}_{sub}          sub field of a group
 *
 * Options pages use wp_options with the `nsol_opt_` prefix. The ACF migration copies ACF's `options_` rows to this
 * prefix (it never changes ACF's own rows).
 *
 * Everything here is pure (no WordPress calls) so the contract is unit-tested.
 */
final class MetaKeyResolver {

	public const FIELD_KEY_PREFIX = 'field_';
	public const GROUP_KEY_PREFIX = 'group_';
	public const LAYOUT_KEY_PREFIX = 'layout_';
	public const OPTION_PREFIX    = 'nsol_opt_';

	/**
	 * Meta key holding the field key for a value.
	 */
	public static function reference_key( string $name ): string {
		return '_' . $name;
	}

	/**
	 * Whether a meta key is a reference key (starts with one underscore followed by a name).
	 */
	public static function is_reference_key( string $meta_key ): bool {
		return strlen( $meta_key ) > 1 && '_' === $meta_key[0] && '_' !== $meta_key[1];
	}

	/**
	 * Meta key of a sub field inside a repeater or flexible content row.
	 */
	public static function row_key( string $parent, int $index, string $sub ): string {
		return $parent . '_' . max( 0, $index ) . '_' . $sub;
	}

	/**
	 * Meta key of a sub field inside a group.
	 */
	public static function group_key( string $parent, string $sub ): string {
		return $parent . '_' . $sub;
	}

	/**
	 * wp_options name for a value on an options page.
	 *
	 * @param string $name Field name (already prefixed for sub fields).
	 */
	public static function option_name( string $name ): string {
		return self::OPTION_PREFIX . $name;
	}

	/**
	 * Whether a string is a valid field/group key.
	 */
	public static function is_valid_key( string $key ): bool {
		return 1 === preg_match( '/^(field|group|layout)_[a-z0-9_]{3,190}$/', $key );
	}

	/**
	 * Whether a string is a valid field name (what developers pass to nsol_get_field()).
	 */
	public static function is_valid_name( string $name ): bool {
		return 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_\-]{0,189}$/', $name ) && ! self::is_reference_key( $name );
	}

	/**
	 * Create a new unique key, e.g. `field_nsol6650a1b2c3d4e5`.
	 *
	 * @param string $type field|group|layout.
	 * @throws \InvalidArgumentException For unknown types.
	 */
	public static function generate_key( string $type = 'field' ): string {
		if ( ! in_array( $type, array( 'field', 'group', 'layout' ), true ) ) {
			throw new \InvalidArgumentException( 'Key type must be "field", "group" or "layout".' );
		}
		return $type . '_nsol' . bin2hex( random_bytes( 7 ) );
	}
}
