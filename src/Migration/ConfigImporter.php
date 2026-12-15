<?php
/**
 * Imports ACF field groups, post types, taxonomies and options pages as this plugin's own definitions.
 *
 * plan() decides what would happen to every item and validates it (the same checks a real save runs), without
 * writing anything: that is the dry run and the preview. apply() carries a plan item out and records what it changed
 * in the ledger so the run can be rolled back.
 *
 * Field keys and names are kept exactly, which is what lets existing values keep working in place.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Migration\Mapper\DefinitionMapper;
use Nsol\CustomFields\Migration\Mapper\FieldMapper;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\GroupNormalizer;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

final class ConfigImporter {

	public const SKIP      = 'skip';
	public const UPDATE    = 'update';
	public const DUPLICATE = 'duplicate';

	public const CONFLICT_MODES = array( self::SKIP, self::UPDATE, self::DUPLICATE );

	/** Definition list name in a bundle => kind slug. */
	public const DEFINITION_KINDS = array(
		'post_types'    => 'post-types',
		'taxonomies'    => 'taxonomies',
		'options_pages' => 'options-pages',
	);

	private FieldGroupRepository $groups;

	private FieldMapper $mapper;

	public function __construct( ?FieldGroupRepository $groups = null, ?FieldMapper $mapper = null ) {
		$this->groups = $groups ?? new FieldGroupRepository();
		$this->mapper = $mapper ?? new FieldMapper();
	}

	/* ------------------------------------------------------------------------------------------ planning */

	/**
	 * Plan every field group of a bundle.
	 *
	 * @param array<string,mixed> $bundle Source bundle.
	 * @param array<string,mixed> $opts   conflict, selected_groups (keys or null for all).
	 * @return array<int,array<string,mixed>> Plan items.
	 */
	public function plan_groups( array $bundle, array $opts ): array {
		$conflict = self::conflict( $opts );
		$wanted   = isset( $opts['selected_groups'] ) && is_array( $opts['selected_groups'] ) ? array_map( 'strval', $opts['selected_groups'] ) : null;
		$owners   = $this->field_owners();
		$items    = array();
		foreach ( $bundle['groups'] ?? array() as $acf ) {
			if ( null !== $wanted && ! in_array( (string) ( $acf['key'] ?? '' ), $wanted, true ) ) {
				continue;
			}
			$items[] = $this->plan_group( $acf, $conflict, $owners );
		}
		return $items;
	}

	/**
	 * Plan importing chosen top level fields into one group.
	 *
	 * @param array<string,mixed> $bundle Source bundle.
	 * @param array<string,mixed> $opts   conflict, selected_fields (field keys), target_group (an existing Nsol group key) or new_group_title.
	 * @return array<int,array<string,mixed>> One plan item, or none when nothing matched.
	 */
	public function plan_fields( array $bundle, array $opts ): array {
		$wanted = isset( $opts['selected_fields'] ) && is_array( $opts['selected_fields'] ) ? array_map( 'strval', $opts['selected_fields'] ) : array();
		if ( ! $wanted ) {
			return array();
		}
		$picked = array();
		foreach ( $bundle['groups'] ?? array() as $acf ) {
			foreach ( is_array( $acf['fields'] ?? null ) ? $acf['fields'] : array() as $field ) {
				if ( in_array( (string) ( $field['key'] ?? '' ), $wanted, true ) ) {
					$picked[] = $field;
				}
			}
		}
		if ( ! $picked ) {
			return array();
		}
		$target = (string) ( $opts['target_group'] ?? '' );
		$title  = trim( (string) ( $opts['new_group_title'] ?? '' ) );
		$synthetic = array(
			'key'      => '' !== $target ? $target : MetaKeyResolver::generate_key( 'group' ),
			'title'    => '' !== $title ? $title : __( 'Imported ACF fields', 'nsol-custom-fields' ),
			'fields'   => $picked,
			'location' => array(),
			'active'   => false,
		);
		$existing = '' !== $target ? $this->groups->find_by_key( $target ) : null;
		if ( '' !== $target && null === $existing ) {
			return array( $this->failed_item( $synthetic, sprintf( 'The target field group "%s" does not exist.', $target ), 'fields' ) );
		}
		$item = $this->plan_group( $synthetic, self::conflict( $opts ), $this->field_owners(), 'fields', $existing );
		if ( null !== $existing ) {
			// Individual fields go INTO the existing group: never change its title, location or settings.
			$item['merge_only'] = true;
		}
		return array( $item );
	}

	/**
	 * Plan post types, taxonomies or options pages.
	 *
	 * @param string              $list   post_types, taxonomies or options_pages.
	 * @param array<string,mixed> $bundle Bundle.
	 * @param array<string,mixed> $opts   conflict and selected_{list}.
	 * @return array<int,array<string,mixed>>
	 */
	public function plan_definitions( string $list, array $bundle, array $opts ): array {
		$kind_slug = self::DEFINITION_KINDS[ $list ];
		$kind      = KindRegistry::get( $kind_slug );
		$repo      = new DefinitionRepository( $kind );
		$conflict  = self::conflict( $opts );
		$wanted    = isset( $opts[ 'selected_' . $list ] ) && is_array( $opts[ 'selected_' . $list ] ) ? array_map( 'strval', $opts[ 'selected_' . $list ] ) : null;
		$items     = array();

		foreach ( $bundle[ $list ] ?? array() as $acf ) {
			$mapped = 'post_types' === $list ? DefinitionMapper::post_type( $acf ) : ( 'taxonomies' === $list ? DefinitionMapper::taxonomy( $acf ) : DefinitionMapper::options_page( $acf ) );
			$def    = $mapped['def'];
			$id     = (string) $def[ $kind->identifier() ];
			if ( null !== $wanted && ! in_array( $id, $wanted, true ) ) {
				continue;
			}
			$item = array(
				'kind'       => $kind_slug,
				'list'       => $list,
				'identifier' => $id,
				'title'      => $kind->title_of( $def ) ?: $id,
				'notes'      => $mapped['notes'],
				'raw'        => $def,
				'action'     => 'create',
				'reason'     => '',
				'existing_id' => 0,
				// ACF registers its own post types and taxonomies while it is active, so "already registered" is expected
				// for these and is not a clash with another plugin.
				'acf_registered' => 'database' === ( $acf['_origin'] ?? '' ) && ( class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' ) ),
			);
			$existing = '' === $id ? null : $repo->find_by_identifier( $id );
			$in_code  = '' !== $id && null !== \Nsol\CustomFields\Content\LocalRegistry::get( $kind_slug, $id );
			if ( $in_code ) {
				$item['action'] = 'skip';
				$item['reason'] = 'It is registered in code (nsol_register_*) and code registrations cannot be replaced here.';
			} elseif ( null !== $existing ) {
				$item['existing_id'] = (int) $existing['id'];
				$item = $this->resolve_definition_conflict( $item, $conflict, $repo, $kind );
			}
			$items[] = $this->validate_definition( $item, $kind );
		}
		return $items;
	}

	/* ------------------------------------------------------------------------------------------ applying */

	/**
	 * Carry out one planned group.
	 *
	 * @param array<string,mixed> $item   Plan item.
	 * @param int                 $run_id Run (for the ledger).
	 * @param bool                $dry    True: change nothing.
	 * @return array<string,mixed> The item with `result` set.
	 */
	public function apply_group( array $item, int $run_id, bool $dry ): array {
		$item['result'] = array( 'status' => $item['action'], 'message' => (string) ( $item['reason'] ?? '' ), 'imported_fields' => 0 );
		if ( in_array( $item['action'], array( 'skip', 'fail' ), true ) ) {
			return $item;
		}
		if ( $dry ) {
			$item['result']['imported_fields'] = $item['fields_mapped'];
			return $item;
		}

		$raw = $item['raw'];
		$id  = null;
		if ( 'update' === $item['action'] && ! empty( $item['existing_id'] ) ) {
			$id       = (int) $item['existing_id'];
			$existing = $this->groups->find( $id );
			if ( null === $existing ) {
				$item['result'] = array( 'status' => 'fail', 'message' => 'The existing group disappeared before it could be updated.', 'imported_fields' => 0 );
				return $item;
			}
			$raw = $this->merged( $existing, $raw, ! empty( $item['merge_only'] ) );
		}

		$saved = $this->groups->save( $raw, $id );
		if ( is_wp_error( $saved ) ) {
			Logger::error( 'ACF migration: group not imported', array( 'group' => $item['key'], 'error' => $saved->get_error_message() ) );
			$item['result'] = array( 'status' => 'fail', 'message' => $saved->get_error_message(), 'imported_fields' => 0 );
			return $item;
		}
		if ( null === $id ) {
			Ledger::record( $run_id, 'field_group', (int) $saved['id'], (string) $saved['key'], Ledger::GROUP_CREATED );
		} else {
			Ledger::record( $run_id, 'field_group', $id, (string) $saved['key'], Ledger::GROUP_UPDATED, $item['snapshot'] ?? null );
		}
		// How many of the incoming fields are now stored (read back, not assumed).
		$incoming = array_column( FieldTree::flatten( $item['raw']['fields'] ), 'key' );
		$stored   = array_column( FieldTree::flatten( $saved['fields'] ), 'key' );
		$item['result'] = array(
			'status'          => 'update' === $item['action'] ? 'updated' : ( 'duplicate' === $item['action'] ? 'duplicated' : 'created' ),
			'message'         => '',
			'group_id'        => (int) $saved['id'],
			'group_key'       => (string) $saved['key'],
			'imported_fields' => count( array_intersect( $incoming, $stored ) ),
		);
		return $item;
	}

	/**
	 * Carry out one planned definition (post type, taxonomy, options page).
	 *
	 * @param array<string,mixed> $item   Plan item.
	 * @return array<string,mixed> The item with `result`.
	 */
	public function apply_definition( array $item, int $run_id, bool $dry ): array {
		$item['result'] = array( 'status' => $item['action'], 'message' => (string) ( $item['reason'] ?? '' ) );
		if ( in_array( $item['action'], array( 'skip', 'fail' ), true ) || $dry ) {
			return $item;
		}
		$kind = KindRegistry::get( $item['kind'] );
		$repo = new DefinitionRepository( $kind );
		$id   = null;
		if ( 'update' === $item['action'] && ! empty( $item['existing_id'] ) ) {
			$id = (int) $item['existing_id'];
		}
		$saved = $repo->save( $item['raw'], $id, ! empty( $item['acf_registered'] ) ? array( 'local' => true ) : array() );
		if ( is_wp_error( $saved ) ) {
			Logger::error( 'ACF migration: definition not imported', array( 'kind' => $item['kind'], 'id' => $item['identifier'], 'error' => $saved->get_error_message() ) );
			$item['result'] = array( 'status' => 'fail', 'message' => $saved->get_error_message() );
			return $item;
		}
		if ( null === $id ) {
			Ledger::record( $run_id, $item['kind'], (int) $saved['id'], (string) $item['identifier'], Ledger::DEF_CREATED );
		} else {
			Ledger::record( $run_id, $item['kind'], $id, (string) $item['identifier'], Ledger::DEF_UPDATED, $item['snapshot'] ?? null );
		}
		$notes = array();
		foreach ( array( 'post_types' => 'taxonomies', 'taxonomies' => 'post_types' ) as $list => $link ) {
			$wanted = $item['raw'][ $link ] ?? null;
			if ( $item['list'] === ( 'post_types' === $list ? 'post_types' : 'taxonomies' ) && is_array( $wanted ) && isset( $saved[ $link ] ) ) {
				$missing = array_diff( $wanted, (array) $saved[ $link ] );
				if ( $missing ) {
					$notes[] = sprintf( '%s that do not exist on this site were not linked: %s.', 'taxonomies' === $link ? 'Taxonomies' : 'Post types', implode( ', ', $missing ) );
				}
			}
		}
		$item['result'] = array( 'status' => null === $id ? ( 'duplicate' === $item['action'] ? 'duplicated' : 'created' ) : 'updated', 'message' => '', 'definition_id' => (int) $saved['id'], 'notes' => $notes );
		return $item;
	}

	/* ------------------------------------------------------------------------------------------ internals */

	/**
	 * @param array<string,mixed> $opts Options.
	 */
	private static function conflict( array $opts ): string {
		return in_array( $opts['conflict'] ?? '', self::CONFLICT_MODES, true ) ? (string) $opts['conflict'] : self::SKIP;
	}

	/**
	 * Which stored group owns each field key.
	 *
	 * @return array<string,string> field key => group key
	 */
	private function field_owners(): array {
		$owners = array();
		foreach ( $this->groups->all() as $group ) {
			foreach ( FieldTree::flatten( $group['fields'] ) as $field ) {
				$owners[ $field['key'] ] = $group['key'];
			}
		}
		return $owners;
	}

	/**
	 * @param array<string,mixed>       $acf       ACF group.
	 * @param array<string,string>      $owners    Field key => owning group key.
	 * @param array<string,mixed>|null  $existing  Existing target group (individual field import).
	 * @return array<string,mixed>
	 */
	private function plan_group( array $acf, string $conflict, array $owners, string $origin = 'groups', ?array $existing = null ): array {
		$term_by_slug = static function ( string $slug ): ?int {
			$term = function_exists( 'get_term_by' ) ? get_term_by( 'slug', $slug, 'category' ) : false;
			return $term ? (int) $term->term_id : null;
		};
		$mapped = $this->mapper->map_group( $acf, $term_by_slug );
		$item   = array(
			'kind'          => 'group',
			'origin'        => $origin,
			'key'           => (string) ( $acf['key'] ?? '' ),
			'title'         => (string) ( $acf['title'] ?? '' ),
			'action'        => 'create',
			'reason'        => '',
			'existing_id'   => 0,
			'fields_source' => $mapped['source_fields'],
			'fields_mapped' => $mapped['mapped_fields'],
			'unsupported'   => $mapped['unsupported'],
			'notes'         => $mapped['notes'],
			'collisions'    => array(),
			'raw'           => $mapped['group'],
		);
		if ( null !== $mapped['error'] || null === $mapped['group'] ) {
			return $this->failed_item( $acf, (string) $mapped['error'], $origin, $item );
		}

		$existing = $existing ?? $this->groups->find_by_key( $item['key'] );
		$clashes  = array();
		foreach ( FieldTree::flatten( $mapped['group']['fields'] ) as $field ) {
			if ( isset( $owners[ $field['key'] ] ) && $owners[ $field['key'] ] !== $item['key'] ) {
				$clashes[ $field['key'] ] = $owners[ $field['key'] ];
			}
		}
		$item['collisions'] = $clashes;

		if ( null !== $existing ) {
			$item['existing_id'] = (int) $existing['id'];
			if ( self::SKIP === $conflict ) {
				$item['action'] = 'skip';
				$item['reason'] = 'A group with this key already exists (conflict mode: skip).';
				return $item;
			}
			if ( self::UPDATE === $conflict ) {
				$item['action']   = $clashes ? 'fail' : 'update';
				$item['reason']   = $clashes ? sprintf( 'Fields of this group already belong to another group: %s.', implode( ', ', array_unique( array_values( $clashes ) ) ) ) : '';
				$item['snapshot'] = $existing;
				return $clashes ? $item : $this->validate_group( $item, $existing );
			}
			return $this->as_duplicate( $item );
		}
		if ( $clashes ) {
			if ( self::DUPLICATE === $conflict ) {
				return $this->as_duplicate( $item );
			}
			// Updating would take fields away from another group, so it is refused; skipping leaves everything as it is.
			$item['action'] = self::UPDATE === $conflict ? 'fail' : 'skip';
			$item['reason'] = sprintf( 'Fields of this group already belong to another group (%s).', implode( ', ', array_unique( array_values( $clashes ) ) ) );
			return $item;
		}
		return $this->validate_group( $item, null );
	}

	/**
	 * Turn an item into a copy with new identifiers (inactive, so two groups never define the same field name live).
	 *
	 * @param array<string,mixed> $item Plan item.
	 * @return array<string,mixed>
	 */
	private function as_duplicate( array $item ): array {
		$raw           = $item['raw'];
		$raw['key']    = MetaKeyResolver::generate_key( 'group' );
		/* translators: %s: group title */
		$raw['title']  = sprintf( __( '%s (ACF import)', 'nsol-custom-fields' ), $raw['title'] );
		$raw['active'] = false;
		$raw['fields'] = $this->groups->with_fresh_keys( $raw['fields'] );
		$item['raw']          = $raw;
		$item['action']       = 'duplicate';
		$item['existing_id']  = 0;
		$item['reason']       = 'Imported as a new inactive group with new keys (conflict mode: duplicate).';
		$item['duplicate_of'] = $item['key'];
		return $this->validate_group( $item, null );
	}

	/**
	 * Run the real validation (without saving) so a preview shows exactly what would fail.
	 *
	 * @param array<string,mixed>      $item     Plan item.
	 * @param array<string,mixed>|null $existing Existing group (update).
	 * @return array<string,mixed>
	 */
	private function validate_group( array $item, ?array $existing ): array {
		$raw = null === $existing ? $item['raw'] : $this->merged( $existing, $item['raw'], ! empty( $item['merge_only'] ) );
		$res = ( new GroupNormalizer() )->normalize( $raw );
		if ( is_wp_error( $res ) ) {
			$item['action'] = 'fail';
			$item['reason'] = $res->get_error_message();
		}
		return $item;
	}

	/**
	 * For an update: the incoming fields replace the ones with the same key; fields that exist only here are kept.
	 *
	 * @param array<string,mixed> $existing Stored group.
	 * @param array<string,mixed> $incoming Mapped group.
	 * @param bool                $merge_only Keep the stored group's own settings (individual field import).
	 * @return array<string,mixed>
	 */
	private function merged( array $existing, array $incoming, bool $merge_only ): array {
		$incoming_keys = array_column( $incoming['fields'], 'key' );
		$kept          = array_values( array_filter( $existing['fields'], static fn( $f ) => ! in_array( $f['key'], $incoming_keys, true ) ) );
		$base          = $merge_only ? $existing : $incoming;
		$base['key']    = $existing['key'];
		$base['fields'] = array_merge( $incoming['fields'], $kept );
		unset( $base['id'] );
		return $base;
	}

	/**
	 * @param array<string,mixed> $acf    Source (for the key and title).
	 * @param array<string,mixed>|null $item Plan item to fill in.
	 * @return array<string,mixed>
	 */
	private function failed_item( array $acf, string $reason, string $origin, ?array $item = null ): array {
		$base = $item ?? array(
			'kind'          => 'group',
			'origin'        => $origin,
			'key'           => (string) ( $acf['key'] ?? '' ),
			'title'         => (string) ( $acf['title'] ?? '' ),
			'existing_id'   => 0,
			'fields_source' => 0,
			'fields_mapped' => 0,
			'unsupported'   => array(),
			'notes'         => array(),
			'collisions'    => array(),
			'raw'           => null,
		);
		$base['action'] = 'fail';
		$base['reason'] = $reason;
		return $base;
	}

	/**
	 * @param array<string,mixed> $item Definition plan item.
	 * @return array<string,mixed>
	 */
	private function resolve_definition_conflict( array $item, string $conflict, DefinitionRepository $repo, $kind ): array {
		if ( self::SKIP === $conflict ) {
			$item['action'] = 'skip';
			$item['reason'] = 'It already exists (conflict mode: skip).';
		} elseif ( self::UPDATE === $conflict ) {
			$item['action']   = 'update';
			$item['snapshot'] = $repo->find( $item['existing_id'] );
		} else {
			$base  = $item['raw'][ $kind->identifier() ];
			$limit = array( 'key' => 'post-types' === $kind->slug() ? 20 : 32, 'slug' => 64 )[ $kind->identifier() ] ?? 40;
			$cand  = substr( $base, 0, $limit - 4 ) . '_acf';
			for ( $n = 2; null !== $repo->find_by_identifier( $cand ); $n++ ) {
				$cand = substr( $base, 0, $limit - 5 ) . '_acf' . $n;
			}
			$item['raw'][ $kind->identifier() ] = $cand;
			foreach ( array( 'plural', 'page_title', 'menu_title' ) as $label ) {
				if ( isset( $item['raw'][ $label ] ) && '' !== $item['raw'][ $label ] ) {
					/* translators: %s: label */
					$item['raw'][ $label ] = sprintf( __( '%s (ACF import)', 'nsol-custom-fields' ), $item['raw'][ $label ] );
				}
			}
			$item['action']       = 'duplicate';
			$item['existing_id']  = 0;
			$item['identifier']   = $cand;
			$item['reason']       = 'Imported under a new identifier (conflict mode: duplicate).';
			$item['duplicate_of'] = $base;
		}
		return $item;
	}

	/**
	 * @param array<string,mixed> $item Definition plan item.
	 * @return array<string,mixed>
	 */
	private function validate_definition( array $item, $kind ): array {
		if ( in_array( $item['action'], array( 'skip', 'fail' ), true ) ) {
			return $item;
		}
		$res = $kind->normalize( $item['raw'], array( 'is_new' => 'update' !== $item['action'] ) + ( ! empty( $item['acf_registered'] ) ? array( 'local' => true ) : array() ) );
		if ( is_wp_error( $res ) ) {
			$item['action'] = 'fail';
			$item['reason'] = $res->get_error_message();
		}
		return $item;
	}
}
