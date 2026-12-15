<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\Support\ContainerSupport;
use Nsol\CustomFields\Fields\Support\RowsRenderer;
use Nsol\CustomFields\Storage\FieldValueIO;

defined( 'ABSPATH' ) || exit;

/**
 * Rows of sub fields, stored as `{name}` = row count and `{name}_{i}_{sub}` values.
 */
final class RepeaterField extends AbstractField {

	public function type(): string {
		return 'repeater';
	}

	public function label(): string {
		return __( 'Repeater', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-editor-table';
	}

	public function category(): string {
		return 'layout';
	}

	public function has_sub_fields(): bool {
		return true;
	}

	public function storage_kind(): string {
		return 'repeater';
	}

	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'required', 'instructions' ), true );
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum rows', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max', 'label' => __( 'Maximum rows', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0, 'instructions' => __( 'Leave blank for no limit.', 'nsol-custom-fields' ) ),
			array(
				'name'    => 'layout',
				'label'   => __( 'Layout', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'block',
				'choices' => array(
					'block' => __( 'Block (stacked)', 'nsol-custom-fields' ),
					'table' => __( 'Table (columns)', 'nsol-custom-fields' ),
					'row'   => __( 'Row (labels beside fields)', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'button_label', 'label' => __( 'Add button label', 'nsol-custom-fields' ), 'kind' => 'text', 'default' => '' ),
			array( 'name' => 'collapsed', 'label' => __( 'Collapsed row title', 'nsol-custom-fields' ), 'kind' => 'subfield', 'default' => '', 'instructions' => __( 'The sub field whose value is shown when a row is collapsed. Defaults to the first text field.', 'nsol-custom-fields' ) ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		if ( '' !== $out['min'] && '' !== $out['max'] && $out['max'] > 0 && $out['min'] > $out['max'] ) {
			list( $out['min'], $out['max'] ) = array( $out['max'], $out['min'] );
		}
		return $out;
	}

	public function finalize( array $field ) {
		$keys = array_column( $field['sub_fields'] ?? array(), 'key' );
		if ( '' !== (string) ( $field['collapsed'] ?? '' ) && ! in_array( $field['collapsed'], $keys, true ) ) {
			$field['collapsed'] = ''; // The sub field was removed; fall back to the automatic title.
		}
		return $field;
	}

	public function is_empty( $value ): bool {
		return ! is_array( $value ) || array() === $value;
	}

	public function sanitize( $value, array $field ) {
		$rows = array();
		if ( ! is_array( $value ) ) {
			return $rows;
		}
		foreach ( $value as $row_input ) {
			if ( is_array( $row_input ) && count( $rows ) < FieldValueIO::MAX_ROWS ) {
				$rows[] = ContainerSupport::sanitize_row( $field['sub_fields'] ?? array(), $row_input );
			}
		}
		return $rows;
	}

	public function validate( $value, array $field ) {
		$rows  = is_array( $value ) ? $value : array();
		$count = count( $rows );
		$min   = (int) ( $field['min'] ?? 0 );
		$max   = (int) ( $field['max'] ?? 0 );

		if ( ! empty( $field['required'] ) && 0 === $count ) {
			/* translators: %s: field label */
			return sprintf( __( '%s needs at least one row.', 'nsol-custom-fields' ), $field['label'] );
		}
		if ( $min > 0 && $count < $min ) {
			/* translators: 1: field label, 2: minimum rows */
			return sprintf( _n( '%1$s needs at least %2$d row.', '%1$s needs at least %2$d rows.', $min, 'nsol-custom-fields' ), $field['label'], $min );
		}
		if ( $max > 0 && $count > $max ) {
			/* translators: 1: field label, 2: maximum rows */
			return sprintf( _n( '%1$s allows at most %2$d row.', '%1$s allows at most %2$d rows.', $max, 'nsol-custom-fields' ), $field['label'], $max );
		}

		$messages = array();
		foreach ( array_values( $rows ) as $i => $row ) {
			foreach ( ContainerSupport::validate_row( $field['sub_fields'] ?? array(), is_array( $row ) ? $row : array() ) as $message ) {
				/* translators: 1: field label, 2: row number, 3: message */
				$messages[] = sprintf( __( '%1$s, row %2$d: %3$s', 'nsol-custom-fields' ), $field['label'], $i + 1, $message );
			}
		}
		return ContainerSupport::result( $messages );
	}

	public function prepare_save( $value, array $field ) {
		$out = array();
		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
			$out[] = ContainerSupport::prepare_row( $field['sub_fields'] ?? array(), is_array( $row ) ? $row : array() );
		}
		return $out;
	}

	public function default_value( array $field ) {
		return null;
	}

	public function render( array $field, $value ): void {
		$subs = $field['sub_fields'] ?? array();
		$rows = is_array( $value ) ? array_values( $value ) : array();
		$min  = (int) ( $field['min'] ?? 0 );
		while ( count( $rows ) < $min ) {
			$rows[] = null; // Blank rows so the minimum is visible from the start.
		}

		printf(
			'<div class="nsol-repeater nsol-rows nsol-rows--%1$s" data-token="%2$s" data-min="%3$d" data-max="%4$d" data-summary="%5$s">',
			esc_attr( $field['layout'] ?? 'block' ),
			esc_attr( RowsRenderer::token( $field ) ),
			$min,
			(int) ( $field['max'] ?? 0 ),
			esc_attr( (string) ( $field['collapsed'] ?? '' ) )
		);
		// Present even with zero rows, so removing every row is saved as "no rows".
		printf( '<input type="hidden" name="%s[__marker__]" value="1" />', esc_attr( $field['_input_name'] ) );
		echo '<div class="nsol-rows__list">';
		foreach ( $rows as $i => $row ) {
			RowsRenderer::row( $field, 'row-' . $i, $subs, $row );
		}
		echo '</div>';
		RowsRenderer::template( $field, $subs );
		printf(
			'<p class="nsol-rows__footer"><button type="button" class="button button-primary nsol-rows__add">%s</button></p>',
			esc_html( '' !== (string) ( $field['button_label'] ?? '' ) ? $field['button_label'] : __( 'Add Row', 'nsol-custom-fields' ) )
		);
		echo '</div>';
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
			$out[] = ContainerSupport::format_row( $field['sub_fields'] ?? array(), $row );
		}
		return $out;
	}
}
