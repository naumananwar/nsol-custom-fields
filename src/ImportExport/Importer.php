<?php
/**
 * Brings a native export file (see Bundle) into this site.
 *
 * plan() says what would happen to every item and validates it with the same rules a normal save uses, writing
 * nothing. apply() plans again (so what runs is always what was checked against the current state) and carries it out
 * item by item: one item failing never stops or undoes the others.
 *
 * If something already exists (same group key, same post type key ...), `mode` decides:
 *   skip      leave it exactly as it is (default)
 *   update    replace its definition with the file's. Fields of an existing group that are not in the file are kept.
 *   duplicate import a second, inactive copy with new keys
 *
 * Imported items are validated as untrusted input; nothing in a file is run or included. Values are never imported.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\ImportExport;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Storage\CloneGuard;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\GroupNormalizer;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

final class Importer {

	public const MODES = array( 'skip', 'update', 'duplicate' );

	private FieldGroupRepository $groups;

	public function __construct( ?FieldGroupRepository $groups = null ) {
		$this->groups = $groups ?? new FieldGroupRepository();
	}

	/**
	 * What would happen.
	 *
	 * @param array<string,mixed> $bundle A bundle from Bundle::parse().
	 * @param array<string,mixed> $opts   mode, select (section => list of item ids, absent = all), target_group (key,
	 *                                    for individual fields).
	 * @return array{items:array<int,array<string,mixed>>,counts:array<string,int>,mode:string}
	 */
	public function plan( array $bundle, array $opts = array() ): array {
		/**
		 * Filter a bundle before it is planned (migrate an older shape, drop items).
		 *
		 * @param array<string,mixed> $bundle Parsed bundle.
		 * @param array<string,mixed> $opts   Options.
		 */
		$bundle = (array) apply_filters( 'nsol/import_bundle', $bundle, $opts );
		$mode   = isset( $opts['mode'] ) && in_array( $opts['mode'], self::MODES, true ) ? (string) $opts['mode'] : 'skip';
		$select = is_array( $opts['select'] ?? null ) ? $opts['select'] : array();

		$existing_groups = $this->groups->all();
		$items           = array();

		foreach ( $bundle['field_groups'] ?? array() as $raw ) {
			$item = $this->plan_group( $raw, $mode, $existing_groups );
			if ( $this->selected( $select, 'field_groups', $item['id'] ) ) {
				$items[] = $item;
			}
		}
		foreach ( $bundle['fields'] ?? array() as $entry ) {
			$item = $this->plan_field( $entry, $mode, (string) ( $opts['target_group'] ?? '' ), $existing_groups );
			if ( $this->selected( $select, 'fields', $item['id'] ) ) {
				$items[] = $item;
			}
		}
		foreach ( Bundle::DEFINITION_SECTIONS as $section => $slug ) {
			foreach ( $bundle[ $section ] ?? array() as $raw ) {
				$item = $this->plan_definition( $section, $slug, $raw, $mode );
				if ( $this->selected( $select, $section, $item['id'] ) ) {
					$items[] = $item;
				}
			}
		}

		$counts = array( 'create' => 0, 'update' => 0, 'duplicate' => 0, 'skip' => 0, 'fail' => 0 );
		foreach ( $items as $item ) {
			++$counts[ $item['action'] ];
		}
		return array( 'items' => $items, 'counts' => $counts, 'mode' => $mode );
	}

	/**
	 * Do it.
	 *
	 * @param array<string,mixed> $bundle Bundle.
	 * @param array<string,mixed> $opts   As plan().
	 * @return array{results:array<int,array<string,mixed>>,counts:array<string,int>}
	 */
	public function apply( array $bundle, array $opts = array() ): array {
		$plan    = $this->plan( $bundle, $opts );
		$results = array();
		$counts  = array( 'created' => 0, 'updated' => 0, 'duplicated' => 0, 'skipped' => 0, 'failed' => 0 );
		foreach ( $plan['items'] as $item ) {
			$outcome = $this->apply_item( $item, $bundle, $opts );
			++$counts[ $outcome['outcome'] ];
			$results[] = array( 'section' => $item['section'], 'id' => $item['id'], 'title' => $item['title'] ) + $outcome;
		}
		/**
		 * Fires after an import finished.
		 *
		 * @param array<int,array<string,mixed>> $results One entry per item: section, id, title, outcome, message.
		 * @param array<string,int>              $counts  created, updated, duplicated, skipped, failed.
		 */
		do_action( 'nsol/imported', $results, $counts );
		return array( 'results' => $results, 'counts' => $counts );
	}

	/* ---------------------------------------------------------------- planning */

	/** @param array<string,mixed> $select */
	private function selected( array $select, string $section, string $id ): bool {
		return ! array_key_exists( $section, $select ) || in_array( $id, array_map( 'strval', (array) $select[ $section ] ), true );
	}

	/**
	 * @param array<string,mixed>            $raw      Group from the file.
	 * @param array<int,array<string,mixed>> $existing Groups on this site.
	 * @return array<string,mixed>
	 */
	private function plan_group( array $raw, string $mode, array $existing ): array {
		$key   = is_string( $raw['key'] ?? null ) ? $raw['key'] : '';
		$title = is_string( $raw['title'] ?? null ) ? $raw['title'] : $key;
		$item  = array( 'section' => 'field_groups', 'id' => $key, 'title' => $title, 'action' => 'create', 'reason' => '', 'fields' => count( FieldTree::flatten( is_array( $raw['fields'] ?? null ) ? $raw['fields'] : array() ) ), 'raw' => $raw );
		if ( ! MetaKeyResolver::is_valid_key( $key ) ) {
			return $this->fail( $item, __( 'The group has no valid key.', 'nsol-custom-fields' ) );
		}
		$normalized = ( new GroupNormalizer() )->normalize( $raw );
		if ( is_wp_error( $normalized ) ) {
			return $this->fail( $item, $normalized->get_error_message() );
		}

		$current = null;
		foreach ( $existing as $group ) {
			if ( $group['key'] === $key ) {
				$current = $group;
			}
		}

		if ( null !== $current && 'duplicate' !== $mode ) {
			if ( 'skip' === $mode ) {
				$item['action'] = 'skip';
				$item['reason'] = __( 'A group with this key already exists (it is left as it is).', 'nsol-custom-fields' );
				return $item;
			}
			$item['action'] = 'update';
			$normalized['fields'] = $this->merge_fields( $normalized['fields'], $current['fields'] );
		} elseif ( null !== $current ) {
			$item['action'] = 'duplicate';
			$item['reason'] = __( 'Imported as a new, inactive copy.', 'nsol-custom-fields' );
			return $item;
		}

		// A field key that belongs to a different group here would move that field out of its group.
		$owner = array();
		foreach ( $existing as $group ) {
			foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
				$owner[ $field['key'] ] = $group;
			}
		}
		foreach ( FieldTree::flatten( $normalized['fields'] ) as $field ) {
			if ( isset( $owner[ $field['key'] ] ) && $owner[ $field['key'] ]['key'] !== $key ) {
				/* translators: 1: field key, 2: group title */
				return $this->fail( $item, sprintf( __( 'The field "%1$s" already belongs to the group "%2$s" on this site.', 'nsol-custom-fields' ), $field['key'], $owner[ $field['key'] ]['title'] ) );
			}
		}
		$others = array_values( array_filter( $existing, static fn( $g ) => $g['key'] !== $key ) );
		$cycle  = CloneGuard::check( $normalized, $others );
		if ( null !== $cycle ) {
			return $this->fail( $item, $cycle );
		}
		return $item;
	}

	/**
	 * @param array<string,mixed>            $entry    {group, field} from the file.
	 * @param array<int,array<string,mixed>> $existing Groups on this site.
	 * @return array<string,mixed>
	 */
	private function plan_field( array $entry, string $mode, string $target, array $existing ): array {
		$field = is_array( $entry['field'] ?? null ) ? $entry['field'] : array();
		$key   = is_string( $field['key'] ?? null ) ? $field['key'] : '';
		$title = ( is_string( $field['label'] ?? null ) ? $field['label'] : $key );
		$item  = array( 'section' => 'fields', 'id' => $key, 'title' => $title, 'action' => 'create', 'reason' => '', 'fields' => count( FieldTree::flatten( array( $field ) ) ), 'raw' => $entry, 'target_group' => '' );
		if ( ! MetaKeyResolver::is_valid_key( $key ) ) {
			return $this->fail( $item, __( 'The field has no valid key.', 'nsol-custom-fields' ) );
		}
		$group_key = '' !== $target ? $target : ( is_string( $entry['group'] ?? null ) ? $entry['group'] : '' );
		$group     = null;
		foreach ( $existing as $g ) {
			if ( $g['key'] === $group_key ) {
				$group = $g;
			}
		}
		if ( null === $group ) {
			return $this->fail( $item, '' === $group_key ? __( 'Choose the group to add this field to.', 'nsol-custom-fields' ) : __( 'The group this field should go into does not exist on this site.', 'nsol-custom-fields' ) );
		}
		$item['target_group'] = $group['key'];
		$item['reason']       = sprintf( /* translators: %s: group title */ __( 'Into the group "%s".', 'nsol-custom-fields' ), $group['title'] );

		// A field key that belongs to another group here would move that field out of its group.
		$field_keys = array_column( FieldTree::flatten( array( $field ) ), 'key' );
		if ( 'duplicate' !== $mode ) {
			foreach ( $existing as $g ) {
				if ( $g['key'] === $group['key'] ) {
					continue;
				}
				foreach ( FieldTree::flatten( $g['fields'] ) as $f ) {
					if ( in_array( $f['key'], $field_keys, true ) ) {
						/* translators: %s: group title */
						return $this->fail( $item, sprintf( __( 'This field already belongs to the group "%s".', 'nsol-custom-fields' ), $g['title'] ) );
					}
				}
			}
		}

		$merged = $this->merged_group_with_field( $group, $field, $mode, $action );
		if ( is_wp_error( $merged ) ) {
			return $this->fail( $item, $merged->get_error_message() );
		}
		$item['action'] = $action;
		if ( 'skip' === $action ) {
			$item['reason'] = __( 'This group already has a field with this key (it is left as it is).', 'nsol-custom-fields' );
			return $item;
		}
		$normalized = ( new GroupNormalizer() )->normalize( $merged );
		if ( is_wp_error( $normalized ) ) {
			return $this->fail( $item, $normalized->get_error_message() );
		}
		return $item;
	}

	/**
	 * The target group with the field added, replaced or copied in. $action receives create, update, duplicate or skip.
	 *
	 * @param array<string,mixed> $group  Group on this site.
	 * @param array<string,mixed> $field  Field from the file.
	 * @param string              $action Out: what happens.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function merged_group_with_field( array $group, array $field, string $mode, ?string &$action ) {
		$fields  = $group['fields'];
		$present = null;
		foreach ( $fields as $i => $f ) {
			if ( $f['key'] === ( $field['key'] ?? '' ) ) {
				$present = $i;
			}
		}
		if ( null !== $present ) {
			if ( 'skip' === $mode ) {
				$action = 'skip';
				return $group;
			}
			if ( 'update' === $mode ) {
				$action          = 'update';
				$fields[ $present ] = Bundle::clean_fields( array( $field ) )[0];
				$group['fields'] = $fields;
				return $group;
			}
		}
		$copy = ( null !== $present || 'duplicate' === $mode ) ? $this->groups->with_fresh_keys( array( Bundle::clean_fields( array( $field ) )[0] ) )[0] : Bundle::clean_fields( array( $field ) )[0];
		$action = ( null !== $present || 'duplicate' === $mode ) ? 'duplicate' : 'create';
		$names  = array_column( $fields, 'name' );
		$name   = (string) ( $copy['name'] ?? '' );
		if ( in_array( $name, $names, true ) ) {
			if ( 'duplicate' !== $action ) {
				/* translators: %s: field name */
				return new \WP_Error( 'nsol_import_name_clash', sprintf( __( 'This group already has a different field named "%s".', 'nsol-custom-fields' ), $name ) );
			}
			for ( $n = 2, $base = $name . '_copy', $candidate = $base; in_array( $candidate, $names, true ); $n++ ) {
				$candidate = $base . $n;
			}
			$copy['name'] = $candidate;
			if ( isset( $copy['label'] ) ) {
				/* translators: %s: label */
				$copy['label'] = sprintf( __( '%s (copy)', 'nsol-custom-fields' ), $copy['label'] );
			}
		}
		$fields[]        = $copy;
		$group['fields'] = $fields;
		return $group;
	}

	/**
	 * @param array<string,mixed> $raw Definition from the file.
	 * @return array<string,mixed>
	 */
	private function plan_definition( string $section, string $slug, array $raw, string $mode ): array {
		$kind = KindRegistry::get( $slug );
		$ident = null !== $kind && is_string( $raw[ $kind->identifier() ] ?? null ) ? $raw[ $kind->identifier() ] : '';
		$item  = array( 'section' => $section, 'id' => $ident, 'title' => $ident, 'action' => 'create', 'reason' => '', 'fields' => 0, 'raw' => $raw );
		if ( null === $kind ) {
			return $this->fail( $item, __( 'This kind of item is not available on this site.', 'nsol-custom-fields' ) );
		}
		$normalized = $kind->normalize( $raw, array( 'is_new' => true ) );
		if ( is_wp_error( $normalized ) ) {
			return $this->fail( $item, $normalized->get_error_message() );
		}
		$item['id']    = $normalized[ $kind->identifier() ];
		$item['title'] = $kind->title_of( $normalized );
		$repo          = new DefinitionRepository( $kind );
		if ( null !== LocalRegistry::get( $slug, $item['id'] ) ) {
			return $this->fail( $item, __( 'This is registered in code on this site and cannot be redefined here.', 'nsol-custom-fields' ) );
		}
		$current = $repo->find_by_identifier( $item['id'] );
		if ( null === $current ) {
			return $item;
		}
		if ( 'skip' === $mode ) {
			$item['action'] = 'skip';
			$item['reason'] = __( 'This already exists (it is left as it is).', 'nsol-custom-fields' );
		} elseif ( 'update' === $mode ) {
			$item['action'] = 'update';
		} else {
			$item['action'] = 'duplicate';
			$item['reason'] = __( 'Imported as a new, inactive copy.', 'nsol-custom-fields' );
		}
		return $item;
	}

	/**
	 * @param array<string,mixed> $item Plan item.
	 * @return array<string,mixed>
	 */
	private function fail( array $item, string $reason ): array {
		$item['action'] = 'fail';
		$item['reason'] = $reason;
		return $item;
	}

	/**
	 * Imported top-level fields, then the fields only the site has (so updating never deletes a field definition).
	 *
	 * @param array<int,array<string,mixed>> $imported Imported (normalized) fields.
	 * @param array<int,array<string,mixed>> $current  Fields on this site.
	 * @return array<int,array<string,mixed>>
	 */
	private function merge_fields( array $imported, array $current ): array {
		$keys = array_column( $imported, 'key' );
		$names = array_column( $imported, 'name' );
		foreach ( $current as $field ) {
			if ( ! in_array( $field['key'], $keys, true ) && ! in_array( $field['name'] ?? '', $names, true ) ) {
				$imported[] = $field;
			}
		}
		return $imported;
	}

	/* ---------------------------------------------------------------- applying */

	/**
	 * @param array<string,mixed> $item   Plan item.
	 * @param array<string,mixed> $bundle Bundle.
	 * @param array<string,mixed> $opts   Options.
	 * @return array{outcome:string,message:string,id?:int}
	 */
	private function apply_item( array $item, array $bundle, array $opts ): array {
		if ( 'fail' === $item['action'] ) {
			return array( 'outcome' => 'failed', 'message' => $item['reason'] );
		}
		if ( 'skip' === $item['action'] ) {
			return array( 'outcome' => 'skipped', 'message' => $item['reason'] );
		}
		try {
			$saved = match ( $item['section'] ) {
				'field_groups' => $this->apply_group( $item ),
				'fields'       => $this->apply_field( $item ),
				default        => $this->apply_definition( $item ),
			};
		} catch ( \Throwable $e ) {
			return array( 'outcome' => 'failed', 'message' => $e->getMessage() );
		}
		if ( is_wp_error( $saved ) ) {
			return array( 'outcome' => 'failed', 'message' => $saved->get_error_message() );
		}
		$outcome = array( 'create' => 'created', 'update' => 'updated', 'duplicate' => 'duplicated' )[ $item['action'] ];
		return array( 'outcome' => $outcome, 'message' => '', 'id' => (int) ( $saved['id'] ?? 0 ) );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function apply_group( array $item ) {
		$raw = $item['raw'];
		unset( $raw['id'] );
		$raw['fields'] = Bundle::clean_fields( is_array( $raw['fields'] ?? null ) ? $raw['fields'] : array() );
		$current       = $this->groups->find_by_key( (string) $item['id'] );
		if ( 'duplicate' === $item['action'] ) {
			$raw['key']    = MetaKeyResolver::generate_key( 'group' );
			/* translators: %s: group title */
			$raw['title']  = sprintf( __( '%s (copy)', 'nsol-custom-fields' ), (string) ( $raw['title'] ?? '' ) );
			$raw['active'] = false;
			$raw['fields'] = $this->groups->with_fresh_keys( $raw['fields'] );
			return $this->groups->save( $raw );
		}
		if ( 'update' === $item['action'] && null !== $current ) {
			$normalized    = ( new GroupNormalizer() )->normalize( $raw );
			if ( is_wp_error( $normalized ) ) {
				return $normalized;
			}
			$raw['fields'] = $this->merge_fields( $normalized['fields'], $current['fields'] );
			return $this->groups->save( $raw, (int) $current['id'] );
		}
		return $this->groups->save( $raw );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function apply_field( array $item ) {
		$group = $this->groups->find_by_key( (string) $item['target_group'] );
		if ( null === $group ) {
			return new \WP_Error( 'nsol_import_no_group', __( 'The group this field should go into does not exist on this site.', 'nsol-custom-fields' ) );
		}
		$field  = is_array( $item['raw']['field'] ?? null ) ? $item['raw']['field'] : array();
		$mode   = 'update' === $item['action'] ? 'update' : ( 'duplicate' === $item['action'] ? 'duplicate' : 'skip' );
		$merged = $this->merged_group_with_field( $group, $field, $mode, $action );
		if ( is_wp_error( $merged ) ) {
			return $merged;
		}
		return $this->groups->save( $merged, (int) $group['id'] );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function apply_definition( array $item ) {
		$slug = Bundle::DEFINITION_SECTIONS[ $item['section'] ];
		$kind = KindRegistry::get( $slug );
		if ( null === $kind ) {
			return new \WP_Error( 'nsol_import_no_kind', __( 'This kind of item is not available on this site.', 'nsol-custom-fields' ) );
		}
		$repo = new DefinitionRepository( $kind );
		$raw  = $item['raw'];
		unset( $raw['id'] );
		$identifier = $kind->identifier();
		if ( 'duplicate' === $item['action'] ) {
			$raw[ $identifier ] = $repo->unused_identifier( (string) $item['id'] );
			$raw['active']      = false;
			foreach ( array( 'plural', 'title', 'page_title' ) as $label_key ) {
				if ( isset( $raw[ $label_key ] ) && is_string( $raw[ $label_key ] ) && '' !== $raw[ $label_key ] ) {
					/* translators: %s: original title */
					$raw[ $label_key ] = sprintf( __( '%s (copy)', 'nsol-custom-fields' ), $raw[ $label_key ] );
				}
			}
			return $repo->save( $raw );
		}
		if ( 'update' === $item['action'] ) {
			$current = $repo->find_by_identifier( (string) $item['id'] );
			return $repo->save( $raw, null === $current ? null : (int) $current['id'] );
		}
		return $repo->save( $raw );
	}
}
