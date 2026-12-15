<?php
/**
 * Persistence of field groups and fields.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * A group is an `nsol_field_group` post: post_title = title, post_name = key, post_status publish/draft = active/inactive,
 * menu_order = order, post_content = JSON {description, location, position, style, label_placement, instruction_placement, wc_panel, wc_output}.
 * A field is an `nsol_field` post: post_title = label, post_name = key, post_excerpt = name, post_parent = group or parent field,
 * menu_order = position among siblings, post_content = JSON of every other setting.
 */
final class FieldGroupRepository {

	private GroupNormalizer $normalizer;

	public function __construct( ?GroupNormalizer $normalizer = null ) {
		$this->normalizer = $normalizer ?? new GroupNormalizer();
	}

	/**
	 * All stored groups (active and inactive) with their field trees, ordered by menu_order then title.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all(): array {
		return Cache::remember( 'groups_all', fn() => $this->load_all(), 0, true );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		foreach ( $this->all() as $group ) {
			if ( $group['id'] === $id ) {
				return $group;
			}
		}
		return null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find_by_key( string $key ): ?array {
		foreach ( $this->all() as $group ) {
			if ( $group['key'] === $key ) {
				return $group;
			}
		}
		return null;
	}

	/**
	 * Create (id null) or update a group and sync its fields.
	 *
	 * @param array<string,mixed> $raw Untrusted input.
	 * @param int|null            $id  Existing group ID.
	 * @return array<string,mixed>|\WP_Error The saved group.
	 */
	public function save( array $raw, ?int $id = null ) {
		if ( null !== $id ) {
			$existing = get_post( $id );
			if ( ! $existing || PostTypes::FIELD_GROUP !== $existing->post_type ) {
				return new \WP_Error( 'nsol_group_not_found', __( 'Field group not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
			}
			// Updating without a key keeps the existing one.
			if ( empty( $raw['key'] ) ) {
				$raw['key'] = $existing->post_name;
			}
		}

		$group = $this->normalizer->normalize( $raw );
		if ( is_wp_error( $group ) ) {
			return $group;
		}

		$cycle = CloneGuard::check( $group, $this->all() );
		if ( null !== $cycle ) {
			return new \WP_Error( 'nsol_clone_cycle', $cycle, array( 'status' => 400 ) );
		}

		$other = $this->post_ids_by_key( array( $group['key'] ), PostTypes::FIELD_GROUP );
		if ( $other && ( null === $id || array_values( $other ) !== array( $id ) ) ) {
			return new \WP_Error( 'nsol_group_key_exists', __( 'A field group with this key already exists.', 'nsol-custom-fields' ), array( 'status' => 409 ) );
		}

		$existing_fields = null === $id ? array() : $this->descendant_map( $id );
		$keys            = $this->flatten_keys( $group['fields'] );
		$clash           = array_diff_key( $this->post_ids_by_key( $keys, PostTypes::FIELD ), $existing_fields );
		if ( $clash ) {
			/* translators: %s: field key */
			return new \WP_Error( 'nsol_field_key_exists', sprintf( __( 'The field key "%s" already belongs to another field group.', 'nsol-custom-fields' ), (string) array_key_first( $clash ) ), array( 'status' => 409 ) );
		}

		$content = array(
			'description'           => $group['description'],
			'location'              => $group['location'],
			'position'              => $group['position'],
			'style'                 => $group['style'],
			'label_placement'       => $group['label_placement'],
			'instruction_placement' => $group['instruction_placement'],
			'wc_panel'              => $group['wc_panel'],
			'wc_output'             => $group['wc_output'],
		);

		$post_id = $this->insert(
			array(
				'ID'           => $id ?? 0,
				'post_type'    => PostTypes::FIELD_GROUP,
				'post_title'   => $group['title'],
				'post_name'    => $group['key'],
				'post_status'  => $group['active'] ? 'publish' : 'draft',
				'post_content' => wp_json_encode( $content ),
				'menu_order'   => $group['menu_order'],
			)
		);
		if ( is_wp_error( $post_id ) ) {
			Logger::error( 'Saving field group failed', array( 'error' => $post_id->get_error_message() ) );
			return $post_id;
		}

		$kept = $this->sync_fields( $post_id, $group['fields'], $existing_fields );
		if ( is_wp_error( $kept ) ) {
			return $kept;
		}
		foreach ( array_diff( $existing_fields, $kept ) as $stale_id ) {
			wp_delete_post( (int) $stale_id, true );
		}

		Cache::flush();
		return $this->find( $post_id ) ?? new \WP_Error( 'nsol_group_missing', __( 'The field group could not be read back after saving.', 'nsol-custom-fields' ), array( 'status' => 500 ) );
	}

	/**
	 * Permanently delete a group and all its fields.
	 */
	public function delete( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post || PostTypes::FIELD_GROUP !== $post->post_type ) {
			return false;
		}
		foreach ( $this->descendant_map( $id ) as $field_id ) {
			wp_delete_post( (int) $field_id, true );
		}
		$deleted = (bool) wp_delete_post( $id, true );
		Cache::flush();
		return $deleted;
	}

	/**
	 * Copy a group (new keys, inactive, title suffixed).
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public function duplicate( int $id ) {
		$source = $this->find( $id );
		if ( null === $source ) {
			return new \WP_Error( 'nsol_group_not_found', __( 'Field group not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		$copy           = $source;
		$copy['key']    = MetaKeyResolver::generate_key( 'group' );
		/* translators: %s: original group title */
		$copy['title']  = sprintf( __( '%s (copy)', 'nsol-custom-fields' ), $source['title'] );
		$copy['active'] = false;
		$copy['fields'] = $this->rekey( $source['fields'] );
		unset( $copy['id'] );
		return $this->save( $copy );
	}

	public function set_active( int $id, bool $active ): bool {
		$post = get_post( $id );
		if ( ! $post || PostTypes::FIELD_GROUP !== $post->post_type ) {
			return false;
		}
		$result = $this->insert(
			array(
				'ID'          => $id,
				'post_status' => $active ? 'publish' : 'draft',
			)
		);
		Cache::flush();
		return ! is_wp_error( $result );
	}

	/**
	 * Persist a new group order.
	 *
	 * @param int[] $ids Group IDs in the desired order.
	 */
	public function reorder( array $ids ): void {
		global $wpdb;
		foreach ( array_values( array_map( 'intval', $ids ) ) as $position => $id ) {
			$wpdb->update( $wpdb->posts, array( 'menu_order' => $position ), array( 'ID' => $id, 'post_type' => PostTypes::FIELD_GROUP ), array( '%d' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bulk order update; cache flushed below.
			clean_post_cache( $id );
		}
		Cache::flush();
	}

	/* ---------------------------------------------------------------- internals */

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function load_all(): array {
		$group_posts = get_posts(
			array(
				'post_type'        => PostTypes::FIELD_GROUP,
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => -1,
				'orderby'          => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		if ( ! $group_posts ) {
			return array();
		}
		$field_posts = get_posts(
			array(
				'post_type'        => PostTypes::FIELD,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'orderby'          => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		$children = array();
		foreach ( $field_posts as $post ) {
			$children[ (int) $post->post_parent ][] = $post;
		}

		$groups = array();
		foreach ( $group_posts as $post ) {
			$data     = json_decode( $post->post_content, true );
			$data     = is_array( $data ) ? $data : array();
			$groups[] = array(
				'id'                    => (int) $post->ID,
				'key'                   => $post->post_name,
				'title'                 => $post->post_title,
				'description'           => (string) ( $data['description'] ?? '' ),
				'active'                => 'publish' === $post->post_status,
				'menu_order'            => (int) $post->menu_order,
				'modified'              => $post->post_modified_gmt,
				'location'              => is_array( $data['location'] ?? null ) ? $data['location'] : array(),
				'position'              => (string) ( $data['position'] ?? 'normal' ),
				'style'                 => (string) ( $data['style'] ?? 'default' ),
				'label_placement'       => (string) ( $data['label_placement'] ?? 'top' ),
				'instruction_placement' => (string) ( $data['instruction_placement'] ?? 'label' ),
				'wc_panel'              => (string) ( $data['wc_panel'] ?? 'metabox' ),
				'wc_output'             => (string) ( $data['wc_output'] ?? 'none' ),
				'fields'                => $this->build_fields( (int) $post->ID, $children ),
			);
		}
		return $groups;
	}

	/**
	 * @param int                                   $parent_id Parent post ID.
	 * @param array<int,array<int,\WP_Post>>        $children  Posts grouped by parent.
	 * @return array<int,array<string,mixed>>
	 */
	private function build_fields( int $parent_id, array $children ): array {
		$out = array();
		foreach ( $children[ $parent_id ] ?? array() as $post ) {
			$data  = json_decode( $post->post_content, true );
			$data  = is_array( $data ) ? $data : array();
			$field = array(
				'id'    => (int) $post->ID,
				'key'   => $post->post_name,
				'label' => $post->post_title,
				'name'  => $post->post_excerpt,
			) + $data;
			$sub = $this->build_fields( (int) $post->ID, $children );
			if ( isset( $data['layouts'] ) && is_array( $data['layouts'] ) ) {
				// Flexible content: every child names the layout it belongs to.
				unset( $field['sub_fields'] );
				foreach ( $data['layouts'] as $i => $layout ) {
					$members = array();
					foreach ( $sub as $child ) {
						if ( ( $child['parent_layout'] ?? '' ) === ( $layout['key'] ?? null ) ) {
							unset( $child['parent_layout'] );
							$members[] = $child;
						}
					}
					$data['layouts'][ $i ]['sub_fields'] = $members;
				}
				$field['layouts'] = $data['layouts'];
			} elseif ( $sub || isset( $data['sub_fields'] ) ) {
				$field['sub_fields'] = $sub;
			}
			$out[] = $field;
		}
		return $out;
	}

	/**
	 * Create or update the field posts below $parent_id. Returns the IDs that are kept.
	 *
	 * @param int                           $parent_id Group or parent field post ID.
	 * @param array<int,array<string,mixed>> $fields    Normalised fields.
	 * @param array<string,int>             $existing  key => post ID of existing descendants.
	 * @return int[]|\WP_Error
	 */
	private function sync_fields( int $parent_id, array $fields, array $existing ) {
		$kept = array();
		foreach ( $fields as $order => $field ) {
			$content = $field;
			unset( $content['key'], $content['label'], $content['name'], $content['id'], $content['sub_fields'] );
			$children = null;
			if ( isset( $field['layouts'] ) ) {
				// Layout definitions live in the field; their sub fields are child posts tagged with the layout key.
				$children = array();
				foreach ( $field['layouts'] as $i => $layout ) {
					foreach ( $layout['sub_fields'] ?? array() as $child ) {
						$child['parent_layout'] = $layout['key'];
						$children[]             = $child;
					}
					$content['layouts'][ $i ] = array_diff_key( $layout, array( 'sub_fields' => 1 ) );
				}
			} elseif ( isset( $field['sub_fields'] ) ) {
				$children               = $field['sub_fields'];
				$content['sub_fields'] = array(); // Children are stored as posts; the marker keeps the container shape.
			}

			$post_id = $this->insert(
				array(
					'ID'           => $existing[ $field['key'] ] ?? 0,
					'post_type'    => PostTypes::FIELD,
					'post_title'   => $field['label'],
					'post_name'    => $field['key'],
					'post_excerpt' => $field['name'],
					'post_parent'  => $parent_id,
					'post_status'  => 'publish',
					'post_content' => wp_json_encode( $content ),
					'menu_order'   => $order,
				)
			);
			if ( is_wp_error( $post_id ) ) {
				Logger::error( 'Saving field failed', array( 'key' => $field['key'], 'error' => $post_id->get_error_message() ) );
				return $post_id;
			}
			$kept[] = $post_id;

			if ( null !== $children ) {
				$saved = $this->sync_fields( $post_id, $children, $existing );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$kept = array_merge( $kept, $saved );
			}
		}
		return $kept;
	}

	/**
	 * wp_insert_post without KSES mangling our JSON for users lacking unfiltered_html.
	 *
	 * @param array<string,mixed> $postarr Unslashed post data.
	 * @return int|\WP_Error
	 */
	private function insert( array $postarr ) {
		$had_kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had_kses ) {
			kses_remove_filters();
		}
		$result = empty( $postarr['ID'] ) ? wp_insert_post( wp_slash( $postarr ), true ) : wp_update_post( wp_slash( $postarr ), true );
		if ( $had_kses ) {
			kses_init_filters();
		}
		return $result;
	}

	/**
	 * @param string[] $keys Post names.
	 * @param string   $type Post type.
	 * @return array<string,int> key => post ID
	 */
	private function post_ids_by_key( array $keys, string $type ): array {
		if ( ! $keys ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'any',
				'post_name__in'    => $keys,
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$map   = array();
		foreach ( $posts as $post ) {
			$map[ $post->post_name ] = (int) $post->ID;
		}
		return $map;
	}

	/**
	 * key => post ID of every field below a group (all depths).
	 *
	 * @return array<string,int>
	 */
	private function descendant_map( int $group_id ): array {
		$map     = array();
		$parents = array( $group_id );
		while ( $parents ) {
			$posts   = get_posts(
				array(
					'post_type'        => PostTypes::FIELD,
					'post_status'      => 'any',
					'post_parent__in'  => $parents,
					'posts_per_page'   => -1,
					'no_found_rows'    => true,
					'suppress_filters' => true,
				)
			);
			$parents = array();
			foreach ( $posts as $post ) {
				$map[ $post->post_name ] = (int) $post->ID;
				$parents[]               = (int) $post->ID;
			}
		}
		return $map;
	}

	/**
	 * @param array<int,array<string,mixed>> $fields Field tree.
	 * @return string[]
	 */
	private function flatten_keys( array $fields ): array {
		return array_column( FieldTree::flatten( $fields ), 'key' );
	}

	/**
	 * A copy of a field tree with new keys for every field and layout (conditional logic follows the renamed siblings).
	 *
	 * @param array<int,array<string,mixed>> $fields Field tree.
	 * @return array<int,array<string,mixed>>
	 */
	public function with_fresh_keys( array $fields ): array {
		return $this->rekey( $fields );
	}

	/**
	 * Give a field tree fresh keys, keeping conditional logic pointed at the renamed siblings and giving layouts new keys.
	 *
	 * @param array<int,array<string,mixed>> $fields Field tree.
	 * @return array<int,array<string,mixed>>
	 */
	private function rekey( array $fields ): array {
		$map = array();
		foreach ( FieldTree::flatten( $fields ) as $field ) {
			$map[ $field['key'] ] = MetaKeyResolver::generate_key( 'field' );
		}
		return $this->rekey_layouts( FieldTree::remap_keys( $fields, $map ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<int,array<string,mixed>>
	 */
	private function rekey_layouts( array $fields ): array {
		foreach ( $fields as $i => $field ) {
			foreach ( $field['layouts'] ?? array() as $l => $layout ) {
				$field['layouts'][ $l ]['key'] = MetaKeyResolver::generate_key( 'layout' );
			}
			$fields[ $i ] = FieldTree::map_lists( $field, fn( array $list ) => $this->rekey_layouts( $list ) );
		}
		return $fields;
	}
}
