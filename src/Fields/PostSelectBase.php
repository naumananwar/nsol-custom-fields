<?php
/**
 * Base for fields that pick posts: post object, page link, relationship.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Support\PickerRenderer;
use Nsol\CustomFields\Fields\Support\PostQuery;

defined( 'ABSPATH' ) || exit;

/**
 * The stored value is a post ID (single) or a list of IDs (multiple, order preserved).
 */
abstract class PostSelectBase extends AbstractField {

	abstract protected function is_multiple( array $field ): bool;

	/** Return format choices for this type. @return array<string,string> */
	abstract protected function return_choices(): array;

	/** Default post types preselected in the builder. @return string[] */
	protected function default_post_types(): array {
		return array();
	}

	protected function extra_settings(): array {
		return array();
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function assets(): array {
		return array( 'picker' );
	}

	public function settings_schema(): array {
		$types = array();
		if ( function_exists( 'get_post_types' ) ) {
			foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $t ) {
				$types[ $t->name ] = $t->labels->singular_name;
			}
		}
		$terms = array();
		if ( function_exists( 'get_taxonomies' ) ) {
			foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
				$list = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 100 ) );
				foreach ( is_wp_error( $list ) ? array() : $list as $term ) {
					$terms[ $tax->name . ':' . $term->slug ] = $tax->labels->singular_name . ': ' . $term->name;
				}
			}
		}
		$statuses = function_exists( 'get_post_stati' ) ? array_map( static fn( $s ) => $s->label, get_post_stati( array( 'show_in_admin_all_list' => true ), 'objects' ) ) : array();

		return array_merge(
			array(
				array( 'name' => 'post_type', 'label' => __( 'Filter by post type', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'default' => $this->default_post_types(), 'choices' => $types, 'instructions' => __( 'Leave empty to allow all.', 'nsol-custom-fields' ) ),
				array( 'name' => 'taxonomy', 'label' => __( 'Filter by taxonomy term', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'default' => array(), 'choices' => $terms ),
				array( 'name' => 'post_status', 'label' => __( 'Filter by post status', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'default' => array(), 'choices' => $statuses, 'instructions' => __( 'Leave empty to allow all statuses except trash.', 'nsol-custom-fields' ) ),
			),
			$this->extra_settings(),
			array(
				array( 'name' => 'return_format', 'label' => __( 'Return value', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => (string) array_key_first( $this->return_choices() ), 'choices' => $this->return_choices() ),
			)
		);
	}

	/**
	 * Post types a query may use when the field sets none.
	 *
	 * @return string[]
	 */
	public static function all_post_types(): array {
		$types = array_keys( get_post_types( array( 'show_ui' => true ) ) );
		return array_values( array_diff( $types, array( 'attachment', 'nsol_field', 'nsol_field_group' ) ) );
	}

	/**
	 * Restrictions as WP_Query args (without search/paging) for validation and search.
	 *
	 * @param array<string,mixed> $field Field.
	 * @return array<string,mixed>
	 */
	public static function query_args( array $field, string $search = '', int $page = 1 ): array {
		return PostQuery::args( $field, self::all_post_types(), $search, $page );
	}

	public function is_empty( $value ): bool {
		return array() === $this->ids( $value );
	}

	/**
	 * @param mixed $value Stored value.
	 * @return int[]
	 */
	protected function ids( $value ): array {
		$items = is_array( $value ) ? $value : ( '' === $value || null === $value ? array() : array( $value ) );
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && ctype_digit( trim( (string) $item ) ) && (int) $item > 0 ) {
				$out[] = (int) $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function sanitize( $value, array $field ) {
		$ids = $this->ids( $value );
		if ( $this->is_multiple( $field ) ) {
			return $ids;
		}
		return $ids[0] ?? '';
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$ids = $this->ids( $value );
		$min = (int) ( $field['min'] ?? 0 );
		$max = (int) ( $field['max'] ?? 0 );
		if ( $min > 0 && count( $ids ) < $min ) {
			/* translators: 1: field label, 2: minimum number of posts */
			return sprintf( __( '%1$s needs at least %2$d selected.', 'nsol-custom-fields' ), $field['label'], $min );
		}
		if ( $max > 0 && count( $ids ) > $max ) {
			/* translators: 1: field label, 2: maximum number of posts */
			return sprintf( __( '%1$s allows at most %2$d selected.', 'nsol-custom-fields' ), $field['label'], $max );
		}

		$allowed = PostQuery::args( $field, self::all_post_types() )['post_type'];
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status || ! in_array( $post->post_type, (array) $allowed, true ) ) {
				/* translators: 1: field label, 2: post ID */
				return sprintf( __( '%1$s: post %2$d is not available.', 'nsol-custom-fields' ), $field['label'], $id );
			}
		}
		return true;
	}

	/** Label shown for a post in the picker. */
	public static function post_label( \WP_Post $post ): string {
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'nsol-custom-fields' );
		return 'publish' === $post->post_status ? $title : sprintf( '%s (%s)', $title, $post->post_status );
	}

	public function render( array $field, $value ): void {
		$items = array();
		foreach ( $this->ids( $value ) as $id ) {
			$post = get_post( $id );
			if ( $post && 'trash' !== $post->post_status ) {
				$items[] = array( 'id' => $id, 'label' => self::post_label( $post ) );
			}
		}
		PickerRenderer::render(
			array(
				'id'         => $field['_input_id'],
				'name'       => $field['_input_name'],
				'multiple'   => $this->is_multiple( $field ),
				'items'      => $items,
				'source'     => 'rest',
				'field'      => $field['key'],
				'sortable'   => $this->is_multiple( $field ),
				'max'        => (int) ( $field['max'] ?? 0 ),
				'placeholder' => __( 'Search posts…', 'nsol-custom-fields' ),
			)
		);
	}
}
