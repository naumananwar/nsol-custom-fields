<?php
/**
 * Renders a list of fields (label, input, instructions, errors, wrapper attributes).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;

defined( 'ABSPATH' ) || exit;

/**
 * Used by the post metabox for top level fields and by container fields (group, repeater, flexible content)
 * for their sub fields, so a field looks and behaves the same at any depth.
 */
final class FieldRenderer {

	/**
	 * Echo fields.
	 *
	 * @param array<int,array<string,mixed>> $fields Field definitions.
	 * @param array<string,mixed>            $values Current values keyed by field KEY.
	 * @param array{
	 *   name:string,label_placement?:string,instruction_placement?:string,errors?:array<string,string>,nested?:bool
	 * } $ctx `name` is the input name prefix, e.g. "nsol_cf" or "nsol_cf[field_x][row-0]".
	 */
	public static function render_fields( array $fields, array $values, array $ctx ): void {
		$types       = FieldTypeRegistry::instance();
		$errors      = $ctx['errors'] ?? array();
		$label_place = $ctx['label_placement'] ?? 'top';
		$instr_place = $ctx['instruction_placement'] ?? 'label';
		$visibility  = FieldValidator::visibility( $fields, $values );

		foreach ( $fields as $field ) {
			$type = $types->get( $field['type'] );
			if ( null === $type ) {
				continue;
			}

			$field['_input_name']            = $ctx['name'] . '[' . $field['key'] . ']';
			$field['_input_id']              = 'nsol-cf-' . trim( (string) preg_replace( '/[^A-Za-z0-9_-]+/', '-', $field['_input_name'] ), '-' );
			$field['_nested']                = ! empty( $ctx['nested'] );
			$field['_label_placement']       = $label_place;
			$field['_instruction_placement'] = $instr_place;

			$value   = $values[ $field['key'] ] ?? null;
			$wrapper = $field['wrapper'] ?? array( 'width' => '', 'class' => '', 'id' => '' );
			$classes = trim(
				'nsol-cf-field nsol-cf-field--' . $field['type'] . ' ' . ( $wrapper['class'] ?? '' )
				. ( isset( $errors[ $field['key'] ] ) ? ' has-error' : '' )
				. ( empty( $visibility[ $field['key'] ] ) ? ' nsol-cf-hidden' : '' )
				. ( $type->show_label() ? '' : ' nsol-cf-no-label' )
				. ( $type->has_sub_fields() ? ' nsol-cf-container' : '' )
			);
			$style   = '' !== (string) ( $wrapper['width'] ?? '' ) ? ' style="width:' . (int) $wrapper['width'] . '%"' : '';
			$id_attr = '' !== (string) ( $wrapper['id'] ?? '' ) ? ' id="' . esc_attr( $wrapper['id'] ) . '"' : '';

			$data = array(
				'key'  => $field['key'],
				'type' => $field['type'],
			);
			if ( ! empty( $field['conditional_logic'] ) ) {
				$data['conditions'] = (string) wp_json_encode( $field['conditional_logic'] );
			}
			$data  = array_merge( $data, $type->wrapper_data( $field ) );
			$attrs = '';
			foreach ( $data as $name => $attr_value ) {
				$attrs .= sprintf( ' data-%s="%s"', esc_attr( $name ), esc_attr( $attr_value ) );
			}

			printf( '<div class="%s"%s%s%s>', esc_attr( $classes ), $id_attr, $style, $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.

			if ( $type->show_label() ) {
				echo '<div class="nsol-cf-label"><label for="' . esc_attr( $field['_input_id'] ) . '">' . esc_html( $field['label'] );
				if ( ! empty( $field['required'] ) ) {
					echo ' <span class="nsol-cf-required" aria-hidden="true">*</span>';
				}
				echo '</label>';
				if ( '' !== (string) ( $field['instructions'] ?? '' ) && 'label' === $instr_place ) {
					echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>';
				}
				echo '</div>';
			}
			echo '<div class="nsol-cf-input">';
			$type->render( $field, $value );
			if ( '' !== (string) ( $field['instructions'] ?? '' ) && ( 'field' === $instr_place || ! $type->show_label() ) ) {
				echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>';
			}
			if ( isset( $errors[ $field['key'] ] ) ) {
				echo '<div class="nsol-cf-error" role="alert">';
				foreach ( explode( "\n", $errors[ $field['key'] ] ) as $line ) {
					echo '<p>' . esc_html( $line ) . '</p>';
				}
				echo '</div>';
			}
			echo '</div></div>';
		}
	}

	/**
	 * Re-key a logical row (keyed by sub field NAME) by sub field KEY, falling back to defaults.
	 *
	 * @param array<int,array<string,mixed>> $fields Sub fields.
	 * @param mixed                          $row    Logical row or null.
	 * @return array<string,mixed>
	 */
	public static function values_by_key( array $fields, $row ): array {
		$types = FieldTypeRegistry::instance();
		$row   = is_array( $row ) ? $row : array();
		$out   = array();
		foreach ( $fields as $field ) {
			$type = $types->get( $field['type'] );
			if ( null === $type || ! $type->stores_value() ) {
				continue;
			}
			$value = array_key_exists( $field['name'], $row ) ? $row[ $field['name'] ] : null;
			$out[ $field['key'] ] = null === $value ? $type->default_value( $field ) : $value;
		}
		return $out;
	}
}
