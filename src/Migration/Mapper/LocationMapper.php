<?php
/**
 * ACF location rules -> Nsol location rules.
 *
 * A rule this plugin cannot evaluate is never silently dropped from an AND group (that would make the group show in
 * more places than before): the whole AND group is left out and the report says so. A group left with no location
 * at all is imported inactive.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Mapper;

defined( 'ABSPATH' ) || exit;

final class LocationMapper {

	/** ACF parameter => Nsol parameter, for rules that carry over unchanged. */
	private const DIRECT = array(
		'post_type'     => 'post_type',
		'post_taxonomy' => 'post_taxonomy',
		'post_format'   => 'post_format',
		'page_template' => 'page_template',
		'page_type'     => 'page_type',
		'page_parent'   => 'page_parent',
		'user_form'     => 'user_form',
		'user_role'     => 'user_role',
		'taxonomy'      => 'taxonomy',
		'attachment'    => 'attachment',
		'comment'       => 'comment',
		'nav_menu'      => 'nav_menu',
		'nav_menu_item' => 'nav_menu_item',
		'block'         => 'block',
		'options_page'  => 'options_page',
	);

	/** Rules with no equivalent, with the reason shown to the user. */
	private const UNSUPPORTED = array(
		'post_status'       => 'Post status',
		'post_template'     => 'Post template',
		'current_user'      => 'Current user (logged in / logged out)',
		'current_user_role' => 'Current user role',
		'widget'            => 'Widget',
	);

	/**
	 * @param mixed                      $acf_location ACF location (list of AND groups of rules).
	 * @param callable(string):?int|null $term_by_slug Resolves a category slug to its term ID (post category rules).
	 * @return array{location:array,notes:string[],dropped:int,kept:int}
	 */
	public static function map( $acf_location, ?callable $term_by_slug = null ): array {
		$location = array();
		$notes    = array();
		$dropped  = 0;
		$kept     = 0;

		foreach ( is_array( $acf_location ) ? $acf_location : array() as $and_group ) {
			if ( ! is_array( $and_group ) ) {
				continue;
			}
			$mapped = array();
			$reason = null;
			foreach ( $and_group as $rule ) {
				$result = self::rule( is_array( $rule ) ? $rule : array(), $term_by_slug );
				if ( is_string( $result ) ) {
					$reason = $result;
					break;
				}
				$mapped[] = $result;
			}
			if ( null !== $reason || ! $mapped ) {
				++$dropped;
				$notes[] = null !== $reason ? 'A location group was left out: ' . $reason : 'An empty location group was left out.';
				continue;
			}
			++$kept;
			$location[] = $mapped;
		}
		if ( ! $location && ( $dropped > 0 || ! $acf_location ) ) {
			$notes[] = 'No location rule could be carried over, so the group was imported inactive.';
		}
		return array( 'location' => $location, 'notes' => $notes, 'dropped' => $dropped, 'kept' => $kept );
	}

	/**
	 * @param array<string,mixed>        $rule         ACF rule.
	 * @param callable(string):?int|null $term_by_slug Slug resolver.
	 * @return array{param:string,operator:string,value:string}|string The rule, or the reason it cannot be carried over.
	 */
	private static function rule( array $rule, ?callable $term_by_slug ) {
		$param    = (string) ( $rule['param'] ?? '' );
		$operator = (string) ( $rule['operator'] ?? '==' );
		$value    = is_scalar( $rule['value'] ?? null ) ? (string) $rule['value'] : '';

		if ( ! in_array( $operator, array( '==', '!=' ), true ) ) {
			return sprintf( 'the operator "%s" is not supported.', $operator );
		}
		if ( isset( self::UNSUPPORTED[ $param ] ) ) {
			return sprintf( 'the rule "%s" has no equivalent.', self::UNSUPPORTED[ $param ] );
		}

		if ( 'post' === $param || 'page' === $param ) {
			// "post_type:123" in old exports, a plain ID in current ones.
			$id = preg_match( '/(\d+)$/', $value, $m ) ? $m[1] : '';
			return '' === $id ? sprintf( 'the %s "%s" is not an ID.', $param, $value ) : array( 'param' => 'post_id', 'operator' => $operator, 'value' => $id );
		}
		if ( 'post_category' === $param ) {
			if ( ctype_digit( $value ) ) {
				return array( 'param' => 'post_category', 'operator' => $operator, 'value' => $value );
			}
			$slug = false !== strpos( $value, ':' ) ? substr( $value, strpos( $value, ':' ) + 1 ) : $value;
			$id   = null !== $term_by_slug ? $term_by_slug( $slug ) : null;
			return null === $id ? sprintf( 'the category "%s" does not exist on this site.', $slug ) : array( 'param' => 'post_category', 'operator' => $operator, 'value' => (string) $id );
		}
		if ( 'user_form' === $param && 'register' === $value ) {
			return 'the "register" user form is a front end form and has no equivalent.';
		}
		if ( ! isset( self::DIRECT[ $param ] ) ) {
			return sprintf( 'the rule "%s" is not known.', $param );
		}
		return array( 'param' => self::DIRECT[ $param ], 'operator' => $operator, 'value' => $value );
	}
}
