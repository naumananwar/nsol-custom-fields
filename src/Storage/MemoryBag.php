<?php
/**
 * In-memory key/value bags that stand in for post meta while a block is rendered, edited or validated.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Block values are saved inside the block's own comment in post content (`data`), as a flat array of
 * `name => value` plus `_name => field key`, exactly the shape ACF uses. Loading that array into a bag lets every
 * field type, container and clone work on blocks without a second code path.
 */
final class MemoryBag {

	/** @var array<int,array<string,mixed>> */
	private static array $bags = array();

	private static int $next = 1;

	/**
	 * Create a bag holding $data and return a reference to it. Call release() when done.
	 *
	 * @param array<string,mixed> $data Flat stored data.
	 */
	public static function create( array $data = array() ): ObjectRef {
		$id                 = self::$next++;
		self::$bags[ $id ] = $data;
		return new ObjectRef( ObjectRef::BLOCK, $id );
	}

	public static function release( ObjectRef $ref ): void {
		unset( self::$bags[ $ref->id ] );
	}

	/** @return array<string,mixed> */
	public static function all( ObjectRef $ref ): array {
		return self::$bags[ $ref->id ] ?? array();
	}

	public static function has( ObjectRef $ref, string $name ): bool {
		return array_key_exists( $name, self::$bags[ $ref->id ] ?? array() );
	}

	/** @return mixed */
	public static function get( ObjectRef $ref, string $name ) {
		return self::$bags[ $ref->id ][ $name ] ?? null;
	}

	/** @param mixed $value Value. */
	public static function set( ObjectRef $ref, string $name, $value ): void {
		if ( isset( self::$bags[ $ref->id ] ) ) {
			self::$bags[ $ref->id ][ $name ] = $value;
		}
	}

	public static function remove( ObjectRef $ref, string $name ): void {
		unset( self::$bags[ $ref->id ][ $name ] );
	}
}
