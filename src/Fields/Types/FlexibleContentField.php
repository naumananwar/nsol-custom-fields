<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\Support\ContainerSupport;
use Nsol\CustomFields\Fields\Support\RowsRenderer;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\FieldValueIO;

defined( 'ABSPATH' ) || exit;

/**
 * An ordered list of rows, each built from one of several layouts. Stored as `{name}` = list of layout names and
 * `{name}_{i}_{sub}` values. Rows read back as `['acf_fc_layout' => name, sub => value, ...]`.
 */
final class FlexibleContentField extends AbstractField {

	public function type(): string {
		return 'flexible_content';
	}

	public function label(): string {
		return __( 'Flexible Content', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-layout';
	}

	public function category(): string {
		return 'layout';
	}

	public function has_sub_fields(): bool {
		return true;
	}

	public function uses_layouts(): bool {
		return true;
	}

	public function storage_kind(): string {
		return 'flexible';
	}

	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'required', 'instructions' ), true );
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum layouts', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max', 'label' => __( 'Maximum layouts', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0, 'instructions' => __( 'Leave blank for no limit.', 'nsol-custom-fields' ) ),
			array( 'name' => 'button_label', 'label' => __( 'Add button label', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		if ( '' !== $out['min'] && '' !== $out['max'] && $out['max'] > 0 && $out['min'] > $out['max'] ) {
			list( $out['min'], $out['max'] ) = array( $out['max'], $out['min'] );
		}
		return $out;
	}

	public function is_empty( $value ): bool {
		return ! is_array( $value ) || array() === $value;
	}

	public function default_value( array $field ) {
		return null;
	}

	public function sanitize( $value, array $field ) {
		$rows = array();
		if ( ! is_array( $value ) ) {
			return $rows;
		}
		foreach ( $value as $row_input ) {
			if ( ! is_array( $row_input ) || count( $rows ) >= FieldValueIO::MAX_ROWS ) {
				continue;
			}
			$layout = FieldTree::layout_by_name( $field, isset( $row_input['_layout'] ) && is_scalar( $row_input['_layout'] ) ? (string) $row_input['_layout'] : '' );
			if ( null === $layout ) {
				continue; // Unknown layouts are dropped, never stored.
			}
			$rows[] = array( FieldValueIO::LAYOUT_KEY => $layout['name'] ) + ContainerSupport::sanitize_row( $layout['sub_fields'] ?? array(), $row_input );
		}
		return $rows;
	}

	public function validate( $value, array $field ) {
		$rows  = is_array( $value ) ? array_values( $value ) : array();
		$count = count( $rows );
		$min   = (int) ( $field['min'] ?? 0 );
		$max   = (int) ( $field['max'] ?? 0 );

		if ( ! empty( $field['required'] ) && 0 === $count ) {
			/* translators: %s: field label */
			return sprintf( __( '%s needs at least one layout.', 'nsol-custom-fields' ), $field['label'] );
		}
		if ( $min > 0 && $count < $min ) {
			/* translators: 1: field label, 2: minimum */
			return sprintf( _n( '%1$s needs at least %2$d layout.', '%1$s needs at least %2$d layouts.', $min, 'nsol-custom-fields' ), $field['label'], $min );
		}
		if ( $max > 0 && $count > $max ) {
			/* translators: 1: field label, 2: maximum */
			return sprintf( _n( '%1$s allows at most %2$d layout.', '%1$s allows at most %2$d layouts.', $max, 'nsol-custom-fields' ), $field['label'], $max );
		}

		$per_layout = array();
		$messages   = array();
		foreach ( $rows as $i => $row ) {
			$layout = FieldTree::layout_by_name( $field, (string) ( $row[ FieldValueIO::LAYOUT_KEY ] ?? '' ) );
			if ( null === $layout ) {
				continue;
			}
			$per_layout[ $layout['name'] ] = ( $per_layout[ $layout['name'] ] ?? 0 ) + 1;
			foreach ( ContainerSupport::validate_row( $layout['sub_fields'] ?? array(), $row ) as $message ) {
				/* translators: 1: field label, 2: row number, 3: layout label, 4: message */
				$messages[] = sprintf( __( '%1$s, row %2$d (%3$s): %4$s', 'nsol-custom-fields' ), $field['label'], $i + 1, $layout['label'], $message );
			}
		}
		foreach ( $field['layouts'] ?? array() as $layout ) {
			$n   = $per_layout[ $layout['name'] ] ?? 0;
			$lmx = (int) ( $layout['max'] ?? 0 );
			$lmn = (int) ( $layout['min'] ?? 0 );
			if ( $lmx > 0 && $n > $lmx ) {
				/* translators: 1: layout label, 2: maximum */
				$messages[] = sprintf( __( 'The "%1$s" layout can be used at most %2$d times.', 'nsol-custom-fields' ), $layout['label'], $lmx );
			}
			if ( $lmn > 0 && $n < $lmn ) {
				/* translators: 1: layout label, 2: minimum */
				$messages[] = sprintf( __( 'The "%1$s" layout must be used at least %2$d times.', 'nsol-custom-fields' ), $layout['label'], $lmn );
			}
		}
		return ContainerSupport::result( $messages );
	}

	public function prepare_save( $value, array $field ) {
		$out = array();
		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
			$layout = FieldTree::layout_by_name( $field, (string) ( $row[ FieldValueIO::LAYOUT_KEY ] ?? '' ) );
			if ( null !== $layout ) {
				$out[] = array( FieldValueIO::LAYOUT_KEY => $layout['name'] ) + ContainerSupport::prepare_row( $layout['sub_fields'] ?? array(), $row );
			}
		}
		return $out;
	}

	public function render( array $field, $value ): void {
		$layouts = $field['layouts'] ?? array();
		$rows    = is_array( $value ) ? array_values( $value ) : array();

		printf(
			'<div class="nsol-flexible nsol-rows" data-token="%1$s" data-min="%2$d" data-max="%3$d">',
			esc_attr( RowsRenderer::token( $field ) ),
			(int) ( $field['min'] ?? 0 ),
			(int) ( $field['max'] ?? 0 )
		);
		printf( '<input type="hidden" name="%s[__marker__]" value="1" />', esc_attr( $field['_input_name'] ) );

		echo '<div class="nsol-rows__list">';
		foreach ( $rows as $i => $row ) {
			$layout = FieldTree::layout_by_name( $field, (string) ( $row[ FieldValueIO::LAYOUT_KEY ] ?? '' ) );
			if ( null !== $layout ) {
				RowsRenderer::row( $field, 'row-' . $i, $layout['sub_fields'] ?? array(), $row, $layout['name'], $layout['label'], (string) ( $layout['display'] ?? 'block' ) );
			}
		}
		echo '</div>';

		foreach ( $layouts as $layout ) {
			RowsRenderer::template(
				$field,
				$layout['sub_fields'] ?? array(),
				$layout['name'],
				$layout['label'],
				array(
					'layout' => $layout['name'],
					'label'  => $layout['label'],
					'max'    => (string) (int) ( $layout['max'] ?? 0 ),
				),
				(string) ( $layout['display'] ?? 'block' )
			);
		}

		echo '<div class="nsol-rows__footer nsol-flexible__footer">';
		if ( $layouts ) {
			printf(
				'<button type="button" class="button button-primary nsol-flexible__add" aria-haspopup="true" aria-expanded="false">%s</button>',
				esc_html( '' !== (string) ( $field['button_label'] ?? '' ) ? $field['button_label'] : __( 'Add Row', 'nsol-custom-fields' ) )
			);
			echo '<ul class="nsol-flexible__layouts" role="menu" hidden>';
			foreach ( $layouts as $layout ) {
				printf( '<li role="none"><button type="button" role="menuitem" data-layout="%s">%s</button></li>', esc_attr( $layout['name'] ), esc_html( $layout['label'] ) );
			}
			echo '</ul>';
		} else {
			echo '<p class="description">' . esc_html__( 'This field has no layouts yet. Add layouts in the field group.', 'nsol-custom-fields' ) . '</p>';
		}
		echo '</div></div>';
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
			$layout = FieldTree::layout_by_name( $field, (string) ( $row[ FieldValueIO::LAYOUT_KEY ] ?? '' ) );
			if ( null !== $layout ) {
				$out[] = array( FieldValueIO::LAYOUT_KEY => $layout['name'] ) + ContainerSupport::format_row( $layout['sub_fields'] ?? array(), $row );
			}
		}
		return $out;
	}
}
