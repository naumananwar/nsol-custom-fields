<?php
/**
 * The block currently being rendered, so template code can read its fields without passing it around.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class BlockContext {

	/** @var array<int,array{ref:ObjectRef,block:array,is_preview:bool,post_id:int}> */
	private static array $stack = array();

	private static bool $preview = false;

	public static function push( ObjectRef $ref, array $block, bool $is_preview, int $post_id ): void {
		self::$stack[] = array( 'ref' => $ref, 'block' => $block, 'is_preview' => $is_preview, 'post_id' => $post_id );
	}

	public static function pop(): void {
		array_pop( self::$stack );
	}

	/** Reference of the innermost block being rendered, if any. */
	public static function current_ref(): ?ObjectRef {
		$top = end( self::$stack );
		return false === $top ? null : $top['ref'];
	}

	/** @return array{ref:ObjectRef,block:array,is_preview:bool,post_id:int}|null */
	public static function current(): ?array {
		$top = end( self::$stack );
		return false === $top ? null : $top;
	}

	/** Blocks rendered while this is on are rendered for the editor preview. */
	public static function set_preview( bool $on ): void {
		self::$preview = $on;
	}

	public static function is_preview(): bool {
		return self::$preview;
	}

	public static function reset(): void {
		self::$stack   = array();
		self::$preview = false;
	}
}
