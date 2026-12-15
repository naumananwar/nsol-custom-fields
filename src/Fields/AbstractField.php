<?php
/**
 * Base class for every field type.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field type owns: its settings schema, input rendering, sanitising, validation and value formatting.
 *
 * Settings schema entries: array{name:string,label:string,kind:string,default:mixed,choices?:array,instructions?:string,min?:number,max?:number}
 * where kind is one of: text, textarea, number, checkbox, select.
 */
abstract class AbstractField {

	/** Unique slug, e.g. "text". */
	abstract public function type(): string;

	/** Translated label shown in the builder. */
	abstract public function label(): string;

	/** Group in the type picker. */
	public function category(): string {
		return 'basic';
	}

	/** Dashicons class for the type picker. */
	public function icon(): string {
		return 'dashicons-edit';
	}

	/**
	 * Whether this type contains sub fields (repeater, group, flexible content, clone).
	 */
	public function has_sub_fields(): bool {
		return false;
	}

	/**
	 * Whether the children live in `layouts[].sub_fields` (flexible content) instead of `sub_fields`.
	 */
	public function uses_layouts(): bool {
		return false;
	}

	/**
	 * How the value maps onto stored meta: single (one key), group, repeater or flexible (nested keys).
	 */
	public function storage_kind(): string {
		return 'single';
	}

	/**
	 * Cross-checks that need the finished sub fields (for example a "collapsed" setting naming a sub field).
	 * Return the possibly adjusted field, or a WP_Error.
	 *
	 * @param array<string,mixed> $field Normalised field including its sub fields.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function finalize( array $field ) {
		return $field;
	}

	/**
	 * Whether the builder offers a common setting for this type.
	 * Features: default_value, placeholder, required, instructions.
	 */
	public function supports( string $feature ): bool {
		return true;
	}

	/**
	 * False for presentational types (message, tab, accordion) that never store a value.
	 */
	public function stores_value(): bool {
		return true;
	}

	/**
	 * Value used when nothing is stored yet. Types with structured values override this.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @return mixed
	 */
	public function default_value( array $field ) {
		$value = $field['default_value'] ?? '';
		return '' === $value ? null : $value;
	}

	/**
	 * Whether the field label is shown in the usual label column.
	 */
	public function show_label(): bool {
		return true;
	}

	/**
	 * Asset groups needed on edit screens: media, color, editor, picker, map.
	 *
	 * @return string[]
	 */
	public function assets(): array {
		return array();
	}

	/**
	 * Extra data attributes for the field wrapper (name => value, values are escaped on output).
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @return array<string,string>
	 */
	public function wrapper_data( array $field ): array {
		return array();
	}

	/**
	 * Adjust a stored value as it is loaded (e.g. read terms from the object).
	 *
	 * @param mixed                                  $value Stored value or null.
	 * @param array<string,mixed>                    $field Field definition.
	 * @param \Nsol\CustomFields\Storage\ObjectRef   $ref   Object being read.
	 * @return mixed
	 */
	public function load_value( $value, array $field, $ref ) {
		return $value;
	}

	/**
	 * Called after a value was stored (e.g. to assign taxonomy terms).
	 *
	 * @param mixed                                  $value Stored value.
	 * @param array<string,mixed>                    $field Field definition.
	 * @param \Nsol\CustomFields\Storage\ObjectRef   $ref   Object written to.
	 */
	public function after_save( $value, array $field, $ref ): void {}

	/**
	 * Type specific settings the builder shows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function settings_schema(): array {
		return array();
	}

	/**
	 * Default value of every setting, including the common `default_value` and `placeholder` unless overridden.
	 *
	 * @return array<string,mixed>
	 */
	public function defaults(): array {
		$defaults = array();
		foreach ( array( 'default_value', 'placeholder' ) as $common ) {
			if ( $this->supports( $common ) ) {
				$defaults[ $common ] = '';
			}
		}
		foreach ( $this->settings_schema() as $entry ) {
			$defaults[ $entry['name'] ] = $entry['default'] ?? '';
		}
		return $defaults;
	}

	/**
	 * Sanitise type specific settings coming from the builder. Unknown keys are dropped.
	 *
	 * @param array<string,mixed> $settings Raw settings.
	 * @return array<string,mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$out = array();
		foreach ( $this->defaults() as $name => $default ) {
			$entry = $this->schema_entry( $name );
			$raw   = $settings[ $name ] ?? $default;
			$kind  = $entry['kind'] ?? 'text';

			switch ( $kind ) {
				case 'number':
					$out[ $name ] = ( '' === $raw || null === $raw || ! is_numeric( $raw ) ) ? '' : $raw + 0;
					break;
				case 'checkbox':
					$out[ $name ] = (bool) filter_var( $raw, FILTER_VALIDATE_BOOLEAN );
					break;
				case 'select':
					$choices      = array_map( 'strval', array_keys( $entry['choices'] ?? array() ) );
					$out[ $name ] = in_array( (string) $raw, $choices, true ) ? (string) $raw : (string) $default;
					break;
				case 'multiselect':
					$choices = array_map( 'strval', array_keys( $entry['choices'] ?? array() ) );
					$picked  = is_array( $raw ) ? $raw : array();
					$out[ $name ] = array_values( array_unique( array_filter( array_map( 'strval', array_filter( $picked, 'is_scalar' ) ), static fn( $v ) => in_array( $v, $choices, true ) ) ) );
					break;
				case 'textarea':
					$out[ $name ] = is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
					break;
				case 'html':
					// Rich text that editors may format; always passed through the post content allow-list.
					$out[ $name ] = is_scalar( $raw ) ? wp_kses_post( (string) $raw ) : '';
					break;
				default:
					$out[ $name ] = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
			}
		}
		return $out;
	}

	/**
	 * Turn submitted input into the value that will be stored.
	 *
	 * @param mixed               $value Raw (unslashed) input.
	 * @param array<string,mixed> $field Field definition.
	 * @return mixed
	 */
	abstract public function sanitize( $value, array $field );

	/**
	 * Validate a sanitised value.
	 *
	 * @param mixed               $value Sanitised value.
	 * @param array<string,mixed> $field Field definition.
	 * @return true|string True when valid, otherwise a translated error message.
	 */
	public function validate( $value, array $field ) {
		if ( ! empty( $field['required'] ) && $this->is_empty( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is required.', 'nsol-custom-fields' ), $field['label'] );
		}
		return true;
	}

	/**
	 * Whether a value counts as empty for the required check.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Echo the input control.
	 *
	 * @param array<string,mixed> $field Field definition (includes `_input_name` and `_input_id`).
	 * @param mixed               $value Stored raw value.
	 */
	abstract public function render( array $field, $value ): void;

	/**
	 * Convert a stored value for return to theme code.
	 *
	 * @param mixed               $value Stored raw value.
	 * @param array<string,mixed> $field Field definition.
	 * @return mixed
	 */
	public function format( $value, array $field ) {
		return $value;
	}

	/**
	 * Last chance to normalise a value before it is written (also used by programmatic updates).
	 *
	 * @param mixed               $value Value.
	 * @param array<string,mixed> $field Field definition.
	 * @return mixed
	 */
	public function prepare_save( $value, array $field ) {
		return $value;
	}

	/**
	 * Schema entry for a setting name.
	 *
	 * @param string $name Setting name.
	 * @return array<string,mixed>
	 */
	protected function schema_entry( string $name ): array {
		foreach ( $this->settings_schema() as $entry ) {
			if ( $entry['name'] === $name ) {
				return $entry;
			}
		}
		return array();
	}

	/**
	 * Attributes shared by simple inputs.
	 *
	 * @param array<string,mixed> $field Field definition.
	 */
	protected function common_attributes( array $field ): string {
		$attrs  = sprintf( ' id="%s" name="%s"', esc_attr( $field['_input_id'] ), esc_attr( $field['_input_name'] ) );
		$attrs .= ! empty( $field['required'] ) ? ' aria-required="true"' : '';
		if ( ! empty( $field['_autocomplete'] ) ) {
			$attrs .= ' autocomplete="' . esc_attr( $field['_autocomplete'] ) . '"';
		}
		if ( '' !== (string) ( $field['placeholder'] ?? '' ) ) {
			$attrs .= ' placeholder="' . esc_attr( $field['placeholder'] ) . '"';
		}
		return $attrs;
	}
}
