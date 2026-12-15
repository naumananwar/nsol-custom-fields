<?php
/**
 * Base class for location rules.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location;

defined( 'ABSPATH' ) || exit;

/**
 * A rule decides whether a field group applies to an edit screen described by a context array.
 * Matching is pure: it only reads the context, so it is unit-testable and cacheable.
 */
abstract class AbstractRule {

	public const OPERATORS = array( '==', '!=' );

	/** Rule parameter slug, e.g. "post_type". */
	abstract public function param(): string;

	abstract public function label(): string;

	/**
	 * Screens this rule can match on (the `screen` value of the context): post, user, term, comment, nav_menu_item,
	 * options_page or block. Post rules default to post edit screens.
	 *
	 * @return string[]
	 */
	public function screens(): array {
		return array( 'post' );
	}

	/** Heading in the builder's parameter dropdown. */
	public function group(): string {
		return __( 'Post', 'nsol-custom-fields' );
	}

	/**
	 * Whether the rule can speak about this context at all. A rule that depends on facts only some objects have (a
	 * WooCommerce product type) returns false for the others, so "is not" does not match every unrelated object.
	 *
	 * @param array<string,mixed> $context Screen context.
	 */
	protected function applies( array $context ): bool {
		return true;
	}

	/**
	 * Whether the context value(s) for this rule include $value.
	 *
	 * @param string              $value   Rule value.
	 * @param array<string,mixed> $context Screen context.
	 */
	abstract protected function context_has( string $value, array $context ): bool;

	/**
	 * Selectable values for the builder.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	abstract public function choices(): array;

	/**
	 * Evaluate the rule.
	 *
	 * @param string              $operator "==" or "!=".
	 * @param string              $value    Rule value.
	 * @param array<string,mixed> $context  Screen context.
	 */
	final public function matches( string $operator, string $value, array $context ): bool {
		// A rule only speaks about its own screens: "post type is not page" must not match a user profile.
		if ( ! in_array( $context['screen'] ?? 'post', $this->screens(), true ) || ! $this->applies( $context ) ) {
			return false;
		}
		$has = $this->context_has( $value, $context );
		return '!=' === $operator ? ! $has : $has;
	}

	/**
	 * Helper for rules whose context value is a scalar or a list.
	 *
	 * @param mixed $actual Context value.
	 */
	protected static function loose_in( $actual, string $value ): bool {
		if ( is_array( $actual ) ) {
			return in_array( $value, array_map( 'strval', $actual ), true );
		}
		return null !== $actual && (string) $actual === $value;
	}
}
