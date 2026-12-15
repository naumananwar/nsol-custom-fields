<?php
/**
 * Markup for the row list used by repeater and flexible content.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

use Nsol\CustomFields\Admin\FieldRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Behaviour lives in assets/src/js/fields/rows.js. New rows are cloned from <template> elements that carry a
 * unique token in every input name and id (`__NSOLROW_{field key}__`); the template content is inert, so its
 * inputs are never submitted.
 */
final class RowsRenderer {

	public static function token( array $field ): string {
		return '__NSOLROW_' . $field['key'] . '__';
	}

	/**
	 * Echo one row.
	 *
	 * @param array<string,mixed>            $field      Container field.
	 * @param string                         $row_id     Row identifier used in input names (e.g. "row-0" or the token).
	 * @param array<int,array<string,mixed>> $subs       Sub fields of this row.
	 * @param mixed                          $row        Logical row values or null for a blank row.
	 * @param string|null                    $layout_name Layout name (flexible content only).
	 * @param string                         $layout_label Layout label.
	 * @param string                         $display      Layout display: block, table or row (flexible content).
	 */
	public static function row( array $field, string $row_id, array $subs, $row, ?string $layout_name = null, string $layout_label = '', string $display = '' ): void {
		$name = $field['_input_name'] . '[' . $row_id . ']';
		printf(
			'<div class="nsol-rows__row%s" data-row-id="%s"%s>',
			'' === $display ? '' : ' nsol-layout--' . esc_attr( $display ),
			esc_attr( $row_id ),
			null === $layout_name ? '' : ' data-layout="' . esc_attr( $layout_name ) . '"'
		);
		echo '<div class="nsol-rows__header">';
		echo '<span class="nsol-rows__handle dashicons dashicons-menu" draggable="true" aria-hidden="true" title="' . esc_attr__( 'Drag to reorder', 'nsol-custom-fields' ) . '"></span>';
		printf(
			'<button type="button" class="nsol-rows__toggle" aria-expanded="true"><span class="nsol-rows__index">1</span>%s<span class="nsol-rows__summary"></span></button>',
			'' === $layout_label ? '' : ' <span class="nsol-rows__layout">' . esc_html( $layout_label ) . '</span>'
		);
		echo '<span class="nsol-rows__actions">';
		printf( '<button type="button" class="button-link nsol-rows__up" aria-label="%s">&uarr;</button>', esc_attr__( 'Move row up', 'nsol-custom-fields' ) );
		printf( '<button type="button" class="button-link nsol-rows__down" aria-label="%s">&darr;</button>', esc_attr__( 'Move row down', 'nsol-custom-fields' ) );
		printf( '<button type="button" class="button-link nsol-rows__duplicate">%s</button>', esc_html__( 'Duplicate', 'nsol-custom-fields' ) );
		printf( '<button type="button" class="button-link button-link-delete nsol-rows__remove">%s</button>', esc_html__( 'Remove', 'nsol-custom-fields' ) );
		echo '</span></div>';

		echo '<div class="nsol-rows__body">';
		if ( null !== $layout_name ) {
			printf( '<input type="hidden" name="%s[_layout]" value="%s" />', esc_attr( $name ), esc_attr( $layout_name ) );
		}
		printf( '<div class="nsol-cf-fields nsol-cf-labels-%s">', esc_attr( $field['_label_placement'] ?? 'top' ) );
		FieldRenderer::render_fields(
			$subs,
			FieldRenderer::values_by_key( $subs, $row ),
			array(
				'name'                  => $name,
				'label_placement'       => $field['_label_placement'] ?? 'top',
				'instruction_placement' => $field['_instruction_placement'] ?? 'label',
				'nested'                => true,
			)
		);
		echo '</div></div></div>';
	}

	/**
	 * Echo an inert template for blank rows.
	 *
	 * @param array<string,mixed>            $field       Container field.
	 * @param array<int,array<string,mixed>> $subs        Sub fields.
	 * @param string|null                    $layout_name Layout name (flexible content).
	 * @param string                         $layout_label Layout label.
	 * @param array<string,string>           $attrs       Extra data attributes.
	 */
	public static function template( array $field, array $subs, ?string $layout_name = null, string $layout_label = '', array $attrs = array(), string $display = '' ): void {
		$extra = '';
		foreach ( $attrs as $key => $value ) {
			$extra .= sprintf( ' data-%s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}
		printf( '<template class="nsol-rows__template"%s>', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		self::row( $field, self::token( $field ), $subs, null, $layout_name, $layout_label, $display );
		echo '</template>';
	}
}
