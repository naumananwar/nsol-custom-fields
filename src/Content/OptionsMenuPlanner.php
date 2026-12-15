<?php
/**
 * Works out where each options page goes in the admin menu (pure).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Content\Kinds\OptionsPageKind;

defined( 'ABSPATH' ) || exit;

final class OptionsMenuPlanner {

	/**
	 * Turn definitions into an ordered list of menu entries: top level pages first (by position, then slug), each
	 * followed by its sub pages (in the order they were defined).
	 *
	 * A parent that is another options page nests the page below it; a core admin menu (or a post type menu) adds it
	 * as a sub item there; an unknown parent or a parent chain that loops turns the page into a top level page rather
	 * than hiding it.
	 *
	 * @param array<string,array<string,mixed>> $defs Active definitions keyed by slug.
	 * @return array<int,array{slug:string,def:array,parent:?string,placement:string,redirect_to:?string,orphan:bool}>
	 */
	public static function plan( array $defs ): array {
		$entries = array();
		foreach ( $defs as $slug => $def ) {
			$parent    = (string) $def['parent_slug'];
			$orphan    = false;
			$placement = 'top';

			if ( '' !== $parent ) {
				if ( isset( $defs[ $parent ] ) && ! self::loops( $slug, $defs ) ) {
					$placement = 'page';
				} elseif ( self::is_core_parent( $parent ) ) {
					$placement = 'core';
				} else {
					$orphan = true; // Unknown parent: show it at the top level instead of losing it.
				}
			}
			$entries[ $slug ] = array(
				'slug'        => $slug,
				'def'         => $def,
				'parent'      => 'top' === $placement ? null : $parent,
				'placement'   => $placement,
				'redirect_to' => null,
				'orphan'      => $orphan,
			);
		}

		$tops = array_filter( $entries, static fn( $e ) => 'top' === $e['placement'] );
		uasort(
			$tops,
			static fn( $a, $b ) => array( '' === $a['def']['menu_position'] ? PHP_INT_MAX : (int) $a['def']['menu_position'], $a['slug'] ) <=> array( '' === $b['def']['menu_position'] ? PHP_INT_MAX : (int) $b['def']['menu_position'], $b['slug'] )
		);

		$out = array();
		foreach ( $tops as $slug => $top ) {
			$children = array_values( array_filter( $entries, static fn( $e ) => 'page' === $e['placement'] && $e['parent'] === $slug ) );
			if ( $top['def']['redirect'] && $children ) {
				$top['redirect_to'] = $children[0]['slug'];
			}
			$out[] = $top;
			foreach ( $children as $child ) {
				$out[] = $child;
			}
		}
		// Sub pages of core menus, then nested pages whose parent is itself nested (a third level collapses to its
		// parent's menu, since WordPress menus have only two levels).
		foreach ( $entries as $entry ) {
			if ( 'core' === $entry['placement'] ) {
				$out[] = $entry;
			}
		}
		foreach ( $entries as $entry ) {
			if ( 'page' === $entry['placement'] && 'top' !== $entries[ $entry['parent'] ]['placement'] ) {
				$entry['parent'] = self::root_of( $entry['slug'], $entries );
				$out[]           = $entry;
			}
		}
		return $out;
	}

	/** Whether a menu slug is an admin menu a page can be placed under. */
	public static function is_core_parent( string $slug ): bool {
		return isset( OptionsPageKind::CORE_PARENTS[ $slug ] ) || 1 === preg_match( '/^edit\.php\?post_type=[a-z0-9_-]+$/', $slug );
	}

	/**
	 * @param array<string,array<string,mixed>> $defs Definitions.
	 */
	private static function loops( string $slug, array $defs ): bool {
		$seen = array( $slug => true );
		$cur  = $slug;
		while ( isset( $defs[ $cur ] ) && '' !== $defs[ $cur ]['parent_slug'] && isset( $defs[ $defs[ $cur ]['parent_slug'] ] ) ) {
			$cur = $defs[ $cur ]['parent_slug'];
			if ( isset( $seen[ $cur ] ) ) {
				return true;
			}
			$seen[ $cur ] = true;
		}
		return false;
	}

	/**
	 * @param array<string,array<string,mixed>> $entries Planned entries.
	 */
	private static function root_of( string $slug, array $entries ): string {
		$cur = $slug;
		for ( $i = 0; $i < 20; $i++ ) {
			$parent = $entries[ $cur ]['parent'] ?? null;
			if ( null === $parent || ! isset( $entries[ $parent ] ) ) {
				return (string) ( $parent ?? $cur );
			}
			if ( 'top' === $entries[ $parent ]['placement'] ) {
				return $parent;
			}
			$cur = $parent;
		}
		return $cur;
	}
}
