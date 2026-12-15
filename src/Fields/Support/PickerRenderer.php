<?php
/**
 * Markup for the searchable picker widget used by select (searchable), post object, relationship, page link, user.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Behaviour lives in assets/src/js/fields/picker.js. The markup works as a plain form without JavaScript for
 * already selected items: every selected item carries its own hidden input.
 */
final class PickerRenderer {

	/**
	 * Echo the widget.
	 *
	 * @param array{
	 *   id:string,name:string,multiple:bool,items:array<int,array{id:string|int,label:string}>,
	 *   source:string,choices?:array<int,array{id:string,label:string}>,field?:string,
	 *   sortable?:bool,max?:int,placeholder?:string,allow_null?:bool
	 * } $args Widget arguments. `source` is "static" (choices embedded) or "rest" (searched through the REST API).
	 */
	public static function render( array $args ): void {
		$multiple = ! empty( $args['multiple'] );
		$data     = array(
			'multiple'   => $multiple ? '1' : '0',
			'source'     => $args['source'],
			'name'       => $args['name'],
			'field'      => $args['field'] ?? '',
			'max'        => (string) (int) ( $args['max'] ?? 0 ),
			'sortable'   => ! empty( $args['sortable'] ) ? '1' : '0',
			'allow-null' => ! empty( $args['allow_null'] ) ? '1' : '0',
		);
		if ( 'static' === $args['source'] ) {
			$data['choices'] = (string) wp_json_encode( array_values( $args['choices'] ?? array() ) );
		}

		$attrs = '';
		foreach ( $data as $key => $value ) {
			$attrs .= sprintf( ' data-%s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}

		printf( '<div class="nsol-picker" id="%s"%s>', esc_attr( $args['id'] ), $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput -- attributes escaped above.

		if ( $multiple ) {
			printf( '<input type="hidden" class="nsol-picker__marker" name="%s[]" value="" />', esc_attr( $args['name'] ) );
			echo '<ul class="nsol-picker__selected">';
			foreach ( $args['items'] as $item ) {
				self::item( (string) $item['id'], (string) $item['label'], $args['name'] );
			}
			echo '</ul>';
		} else {
			$current = $args['items'][0] ?? null;
			printf( '<input type="hidden" class="nsol-picker__value" name="%s" value="%s" />', esc_attr( $args['name'] ), esc_attr( null === $current ? '' : (string) $current['id'] ) );
			printf(
				'<div class="nsol-picker__current"%s><span class="nsol-picker__label">%s</span> <button type="button" class="nsol-picker__remove" aria-label="%s">&times;</button></div>',
				null === $current ? ' hidden' : '',
				null === $current ? '' : esc_html( (string) $current['label'] ),
				esc_attr__( 'Remove', 'nsol-custom-fields' )
			);
		}

		printf(
			'<input type="search" class="nsol-picker__search" role="combobox" aria-expanded="false" aria-autocomplete="list" autocomplete="off" placeholder="%s" aria-label="%s" />',
			esc_attr( $args['placeholder'] ?? __( 'Search…', 'nsol-custom-fields' ) ),
			esc_attr__( 'Search', 'nsol-custom-fields' )
		);
		echo '<ul class="nsol-picker__results" role="listbox" hidden></ul>';
		echo '</div>';
	}

	private static function item( string $id, string $label, string $name ): void {
		printf(
			'<li data-id="%1$s"><span class="nsol-picker__label">%2$s</span><input type="hidden" name="%3$s[]" value="%1$s" /><button type="button" class="nsol-picker__remove" aria-label="%4$s">&times;</button></li>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $name ),
			/* translators: %s: item label */
			esc_attr( sprintf( __( 'Remove %s', 'nsol-custom-fields' ), $label ) )
		);
	}
}
