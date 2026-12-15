<?php
/**
 * Identifies the object a field value belongs to (post, user, term, comment or options).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * String forms: `123` or `post_123` (post), `user_5`, `term_9`, `comment_3`, `option` / `options` (options storage).
 */
final class ObjectRef {

	public const POST    = 'post';
	public const USER    = 'user';
	public const TERM    = 'term';
	public const COMMENT = 'comment';
	public const OPTION  = 'option';
	/** Values held by a block: an in-memory bag shaped like post meta (see Blocks\MemoryBag). */
	public const BLOCK   = 'block';

	public function __construct(
		public readonly string $type,
		public readonly int $id = 0
	) {}

	/**
	 * Parse a reference. Returns null when it cannot identify an object.
	 *
	 * @param mixed $ref int|string|WP_Post|WP_User|WP_Term|WP_Comment
	 */
	public static function from( $ref ): ?ObjectRef {
		if ( $ref instanceof self ) {
			return $ref;
		}
		if ( $ref instanceof \WP_Post ) {
			return new self( self::POST, (int) $ref->ID );
		}
		if ( $ref instanceof \WP_User ) {
			return new self( self::USER, (int) $ref->ID );
		}
		if ( $ref instanceof \WP_Term ) {
			return new self( self::TERM, (int) $ref->term_id );
		}
		if ( $ref instanceof \WP_Comment ) {
			return new self( self::COMMENT, (int) $ref->comment_ID );
		}
		if ( is_int( $ref ) ) {
			return $ref > 0 ? new self( self::POST, $ref ) : null;
		}
		if ( ! is_string( $ref ) ) {
			return null;
		}
		return self::parse( $ref );
	}

	/**
	 * Parse the string form. Pure.
	 */
	public static function parse( string $ref ): ?ObjectRef {
		$ref = trim( $ref );
		if ( 'option' === $ref || 'options' === $ref ) {
			return new self( self::OPTION );
		}
		if ( ctype_digit( $ref ) && (int) $ref > 0 ) {
			return new self( self::POST, (int) $ref );
		}
		if ( 1 === preg_match( '/^(post|user|term|comment)_([1-9][0-9]*)$/', $ref, $m ) ) {
			return new self( $m[1], (int) $m[2] );
		}
		return null;
	}

	/** Canonical string form. */
	public function __toString(): string {
		return self::OPTION === $this->type ? 'option' : $this->type . '_' . $this->id;
	}
}
