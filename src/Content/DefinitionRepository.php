<?php
/**
 * Persistence of content definitions (post types, taxonomies, options pages, blocks).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Content\Kinds\AbstractKind;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * One record per definition in the kind's internal post type: post_name = identifier, post_status publish/draft =
 * active/inactive, post_content = the definition as JSON.
 */
final class DefinitionRepository {

	private AbstractKind $kind;

	public function __construct( AbstractKind $kind ) {
		$this->kind = $kind;
	}

	public function kind(): AbstractKind {
		return $this->kind;
	}

	/**
	 * Stored definitions (active and inactive), oldest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all(): array {
		return Cache::remember( 'defs:' . $this->kind->slug(), fn() => $this->load(), 0, true );
	}

	/**
	 * Definitions that apply at runtime: active stored ones plus code registrations (which win on a clash).
	 *
	 * @return array<string,array<string,mixed>> identifier => definition
	 */
	public function active(): array {
		$out = array();
		foreach ( $this->all() as $def ) {
			if ( $def['active'] ) {
				$out[ $def[ $this->kind->identifier() ] ] = $def;
			}
		}
		foreach ( LocalRegistry::all( $this->kind->slug() ) as $identifier => $def ) {
			if ( $def['active'] ) {
				$out[ $identifier ] = $def;
			} else {
				unset( $out[ $identifier ] );
			}
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		foreach ( $this->all() as $def ) {
			if ( $def['id'] === $id ) {
				return $def;
			}
		}
		return null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find_by_identifier( string $identifier ): ?array {
		foreach ( $this->all() as $def ) {
			if ( $def[ $this->kind->identifier() ] === $identifier ) {
				return $def;
			}
		}
		return null;
	}

	/**
	 * Create (id null) or update a definition.
	 *
	 * @param array<string,mixed> $raw Untrusted input.
	 * @param int|null            $id  Existing record.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function save( array $raw, ?int $id = null, array $context = array() ) {
		if ( null !== $id ) {
			$existing = get_post( $id );
			if ( ! $existing || $existing->post_type !== $this->kind->post_type() ) {
				return new \WP_Error( 'nsol_def_not_found', __( 'Definition not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
			}
		}

		$def = $this->kind->normalize( $raw, array( 'is_new' => null === $id ) + $context );
		if ( is_wp_error( $def ) ) {
			return $def;
		}
		$identifier = $def[ $this->kind->identifier() ];

		$clash = $this->find_by_identifier( $identifier );
		if ( null !== $clash && $clash['id'] !== $id ) {
			/* translators: %s: identifier */
			return new \WP_Error( 'nsol_def_duplicate', sprintf( __( '"%s" is already defined.', 'nsol-custom-fields' ), $identifier ), array( 'status' => 409 ) );
		}
		if ( null !== LocalRegistry::get( $this->kind->slug(), $identifier ) ) {
			/* translators: %s: identifier */
			return new \WP_Error( 'nsol_def_local', sprintf( __( '"%s" is registered in code and cannot be redefined here.', 'nsol-custom-fields' ), $identifier ), array( 'status' => 409 ) );
		}

		$active = ! array_key_exists( 'active', $raw ) || (bool) filter_var( $raw['active'], FILTER_VALIDATE_BOOLEAN );
		$post_id = $this->insert(
			array(
				'ID'           => $id ?? 0,
				'post_type'    => $this->kind->post_type(),
				'post_title'   => $this->kind->title_of( $def ),
				'post_name'    => $identifier,
				'post_status'  => $active ? 'publish' : 'draft',
				'post_content' => wp_json_encode( $def ),
			)
		);
		if ( is_wp_error( $post_id ) ) {
			Logger::error( 'Saving definition failed', array( 'kind' => $this->kind->slug(), 'error' => $post_id->get_error_message() ) );
			return $post_id;
		}
		$this->changed();
		return $this->find( $post_id ) ?? new \WP_Error( 'nsol_def_missing', __( 'The definition could not be read back after saving.', 'nsol-custom-fields' ), array( 'status' => 500 ) );
	}

	public function delete( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== $this->kind->post_type() ) {
			return false;
		}
		$deleted = (bool) wp_delete_post( $id, true );
		$this->changed();
		return $deleted;
	}

	public function set_active( int $id, bool $active ): bool {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== $this->kind->post_type() ) {
			return false;
		}
		$result = $this->insert( array( 'ID' => $id, 'post_status' => $active ? 'publish' : 'draft' ) );
		$this->changed();
		return ! is_wp_error( $result );
	}

	/**
	 * Copy a definition (inactive, with a new identifier).
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public function duplicate( int $id ) {
		$source = $this->find( $id );
		if ( null === $source ) {
			return new \WP_Error( 'nsol_def_not_found', __( 'Definition not found.', 'nsol-custom-fields' ), array( 'status' => 404 ) );
		}
		$identifier = $this->kind->identifier();
		$candidate  = $this->unused_identifier( $source[ $identifier ] );
		$copy                = $source;
		$copy[ $identifier ] = $candidate;
		$copy['active']      = false;
		foreach ( array( 'plural', 'title', 'page_title' ) as $label_key ) {
			if ( isset( $copy[ $label_key ] ) && '' !== $copy[ $label_key ] ) {
				/* translators: %s: original title */
				$copy[ $label_key ] = sprintf( __( '%s (copy)', 'nsol-custom-fields' ), $copy[ $label_key ] );
			}
		}
		unset( $copy['id'] );
		return $this->save( $copy );
	}

	/**
	 * An identifier based on `$base` that no stored definition and no code registration uses ("book" -> "book_copy",
	 * "book_copy2", ...). Respects the kind's length limit.
	 */
	public function unused_identifier( string $base ): string {
		$identifier = $this->kind->identifier();
		$max        = array( 'key' => 'post-types' === $this->kind->slug() ? 20 : 32, 'slug' => 64, 'name' => 60 )[ $identifier ] ?? 40;
		$base       = substr( $base, 0, $max - 5 );
		$candidate  = $base . '_copy';
		if ( 'name' === $identifier ) {
			$candidate = str_replace( '_', '-', $candidate );
		}
		for ( $n = 2; null !== $this->find_by_identifier( $candidate ) || null !== LocalRegistry::get( $this->kind->slug(), $candidate ); $n++ ) {
			$candidate = $base . ( 'name' === $identifier ? '-copy' : '_copy' ) . $n;
		}
		return $candidate;
	}

	/* ---------------------------------------------------------------- internals */

	private function changed(): void {
		Cache::flush();
		RewriteFlusher::schedule();
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function load(): array {
		$posts = get_posts(
			array(
				'post_type'        => $this->kind->post_type(),
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => -1,
				'orderby'          => array( 'ID' => 'ASC' ),
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			$data = json_decode( $post->post_content, true );
			if ( ! is_array( $data ) ) {
				Logger::warning( 'Unreadable definition skipped', array( 'kind' => $this->kind->slug(), 'id' => $post->ID ) );
				continue;
			}
			// Settings added to the schema after this was saved fall back to their defaults.
			$def           = array_merge( $this->kind->defaults(), array_intersect_key( $data, $this->kind->defaults() ) );
			$def['id']     = (int) $post->ID;
			$def['active'] = 'publish' === $post->post_status;
			$def['source'] = 'db';
			$def['modified'] = $post->post_modified_gmt;
			$def['title']  = $def['title'] ?? $this->kind->title_of( $def );
			$out[]         = $def;
		}
		return $out;
	}

	/**
	 * wp_insert_post without KSES mangling the JSON for users lacking unfiltered_html.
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
}
