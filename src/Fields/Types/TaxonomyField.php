<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

/**
 * Choose terms of one taxonomy. Optionally mirrors the selection to the post's real terms
 * (save_terms) and reads from them (load_terms).
 */
final class TaxonomyField extends AbstractField {

	public function type(): string {
		return 'taxonomy';
	}

	public function label(): string {
		return __( 'Taxonomy', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-tag';
	}

	public function category(): string {
		return 'relational';
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		$taxonomies = array();
		if ( function_exists( 'get_taxonomies' ) ) {
			foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
				$taxonomies[ $tax->name ] = $tax->labels->singular_name . ' (' . $tax->name . ')';
			}
		}
		return array(
			array( 'name' => 'taxonomy', 'label' => __( 'Taxonomy', 'nsol-custom-fields' ), 'kind' => 'select', 'default' => 'category', 'choices' => $taxonomies ),
			array(
				'name'    => 'field_type',
				'label'   => __( 'Appearance', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'checkbox',
				'choices' => array(
					'checkbox'     => __( 'Checkboxes', 'nsol-custom-fields' ),
					'multi_select' => __( 'Multi select', 'nsol-custom-fields' ),
					'radio'        => __( 'Radio buttons', 'nsol-custom-fields' ),
					'select'       => __( 'Select', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'allow_null', 'label' => __( 'Allow no selection (radio and select)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'save_terms', 'label' => __( 'Also assign the selected terms to the post', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'load_terms', 'label' => __( 'Load the value from the post\'s terms', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array(
				'name'    => 'return_format',
				'label'   => __( 'Return value', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'object',
				'choices' => array(
					'object' => __( 'Term objects', 'nsol-custom-fields' ),
					'id'     => __( 'Term IDs', 'nsol-custom-fields' ),
				),
			),
		);
	}

	private function is_multiple( array $field ): bool {
		return in_array( $field['field_type'] ?? 'checkbox', array( 'checkbox', 'multi_select' ), true );
	}

	/**
	 * @param mixed $value Stored value.
	 * @return int[]
	 */
	private function ids( $value ): array {
		$items = is_array( $value ) ? $value : ( '' === $value || null === $value ? array() : array( $value ) );
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && ctype_digit( trim( (string) $item ) ) && (int) $item > 0 ) {
				$out[] = (int) $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function is_empty( $value ): bool {
		return array() === $this->ids( $value );
	}

	public function sanitize( $value, array $field ) {
		$ids = $this->ids( $value );
		return $this->is_multiple( $field ) ? $ids : ( $ids[0] ?? '' );
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$taxonomy = (string) ( $field['taxonomy'] ?? 'category' );
		foreach ( $this->ids( $value ) as $id ) {
			if ( ! get_term( $id, $taxonomy ) instanceof \WP_Term ) {
				/* translators: 1: field label, 2: term ID */
				return sprintf( __( '%1$s: term %2$d does not exist in this taxonomy.', 'nsol-custom-fields' ), $field['label'], $id );
			}
		}
		return true;
	}

	public function load_value( $value, array $field, $ref ) {
		if ( ! empty( $field['load_terms'] ) && $ref instanceof ObjectRef && ObjectRef::POST === $ref->type ) {
			$terms = wp_get_object_terms( $ref->id, (string) ( $field['taxonomy'] ?? 'category' ), array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				return $this->is_multiple( $field ) ? array_map( 'intval', $terms ) : ( $terms ? (int) $terms[0] : '' );
			}
		}
		return $value;
	}

	public function after_save( $value, array $field, $ref ): void {
		if ( empty( $field['save_terms'] ) || ! $ref instanceof ObjectRef || ObjectRef::POST !== $ref->type ) {
			return;
		}
		$taxonomy = get_taxonomy( (string) ( $field['taxonomy'] ?? 'category' ) );
		if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) || ! is_object_in_taxonomy( get_post_type( $ref->id ), $taxonomy->name ) ) {
			return;
		}
		wp_set_object_terms( $ref->id, $this->ids( $value ), $taxonomy->name, false );
	}

	/**
	 * Terms as id => indented label.
	 *
	 * @return array<int,string>
	 */
	private function term_choices( array $field ): array {
		$terms = get_terms( array( 'taxonomy' => (string) ( $field['taxonomy'] ?? 'category' ), 'hide_empty' => false, 'number' => 1000 ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$by_id = array();
		foreach ( $terms as $term ) {
			$by_id[ $term->term_id ] = $term;
		}
		$depth = static function ( \WP_Term $term ) use ( $by_id ): int {
			$d = 0;
			$guard = 0;
			while ( $term->parent && isset( $by_id[ $term->parent ] ) && $guard++ < 20 ) {
				$term = $by_id[ $term->parent ];
				++$d;
			}
			return $d;
		};
		$out = array();
		foreach ( $terms as $term ) {
			$out[ (int) $term->term_id ] = str_repeat( '— ', $depth( $term ) ) . $term->name;
		}
		return $out;
	}

	public function render( array $field, $value ): void {
		$choices  = $this->term_choices( $field );
		$selected = $this->ids( $value );
		$name     = $field['_input_name'];
		$type     = $field['field_type'] ?? 'checkbox';

		if ( in_array( $type, array( 'select', 'multi_select' ), true ) ) {
			$multi = 'multi_select' === $type;
			printf( '<select id="%1$s" name="%2$s%3$s"%4$s>', esc_attr( $field['_input_id'] ), esc_attr( $name ), $multi ? '[]' : '', $multi ? ' multiple size="8"' : '' );
			if ( ! $multi && ! empty( $field['allow_null'] ) ) {
				echo '<option value="">' . esc_html__( '— Select —', 'nsol-custom-fields' ) . '</option>';
			}
			foreach ( $choices as $id => $label ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $id, selected( in_array( $id, $selected, true ), true, false ), esc_html( $label ) );
			}
			echo '</select>';
			if ( $multi ) {
				printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( $name ) );
			}
			return;
		}

		$multi = 'checkbox' === $type;
		printf( '<ul class="nsol-cf-choices is-vertical" id="%s">', esc_attr( $field['_input_id'] ) );
		printf( '<li hidden><input type="hidden" name="%s%s" value="" /></li>', esc_attr( $name ), $multi ? '[]' : '' );
		if ( ! $multi && ! empty( $field['allow_null'] ) ) {
			printf( '<li><label><input type="radio" name="%1$s" value=""%2$s /> %3$s</label></li>', esc_attr( $name ), checked( array(), $selected, false ), esc_html__( 'None', 'nsol-custom-fields' ) );
		}
		foreach ( $choices as $id => $label ) {
			printf(
				'<li><label><input type="%1$s" name="%2$s%3$s" value="%4$d"%5$s /> %6$s</label></li>',
				$multi ? 'checkbox' : 'radio',
				esc_attr( $name ),
				$multi ? '[]' : '',
				(int) $id,
				checked( in_array( $id, $selected, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</ul>';
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( $this->ids( $value ) as $id ) {
			$term = get_term( $id, (string) ( $field['taxonomy'] ?? 'category' ) );
			if ( $term instanceof \WP_Term ) {
				$out[] = 'id' === ( $field['return_format'] ?? 'object' ) ? $id : $term;
			}
		}
		return $this->is_multiple( $field ) ? $out : ( $out[0] ?? null );
	}
}
