<?php
/**
 * A kind of content definition (post type, taxonomy, options page, block) described by one settings schema.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content\Kinds;

defined( 'ABSPATH' ) || exit;

/**
 * The schema drives three things at once: the generic builder form, input sanitising, and defaults. Kind specific
 * rules (reserved names, cross field checks) live in validate().
 *
 * Schema: list of sections {id, label, fields[]}; field {name, label, kind, default, ...} where kind is one of
 * text, slug, textarea, number, checkbox, select, multiselect, labels, icon, csv.
 * Optional on a field: choices (select/multiselect), instructions, placeholder, required, max (text length / number),
 * show_if {field, in[]} (the builder hides the input; the value is still stored).
 */
abstract class AbstractKind {

	/** REST/URL segment, e.g. "post-types". */
	abstract public function slug(): string;

	/** Internal storage post type. */
	abstract public function post_type(): string;

	/** Singular label, e.g. "Post Type". */
	abstract public function label(): string;

	/** Plural label, e.g. "Post Types". */
	abstract public function plural_label(): string;

	/** Name of the setting that identifies a definition (post type key, taxonomy key, page slug, block name). */
	abstract public function identifier(): string;

	/**
	 * @return array<int,array{id:string,label:string,fields:array<int,array<string,mixed>>}>
	 */
	abstract public function sections(): array;

	/**
	 * Kind specific validation of a coerced definition.
	 *
	 * @param array<string,mixed> $def     Coerced definition.
	 * @param array<string,mixed> $context `is_new` bool, `local` bool (registered from code).
	 */
	protected function validate( array $def, array $context ): ?\WP_Error {
		return null;
	}

	/** Human readable title of a definition (shown in lists). */
	public function title_of( array $def ): string {
		return (string) ( $def['plural'] ?? $def['title'] ?? $def['page_title'] ?? $def[ $this->identifier() ] ?? '' );
	}

	/**
	 * Flat list of every field in the schema.
	 *
	 * @return array<string,array<string,mixed>> name => field
	 */
	public function fields(): array {
		$out = array();
		foreach ( $this->sections() as $section ) {
			foreach ( $section['fields'] as $field ) {
				$out[ $field['name'] ] = $field;
			}
		}
		return $out;
	}

	/** @return array<string,mixed> */
	public function defaults(): array {
		$out = array();
		foreach ( $this->fields() as $name => $field ) {
			$out[ $name ] = $field['default'] ?? ( in_array( $field['kind'], array( 'multiselect', 'labels' ), true ) ? array() : '' );
		}
		return $out;
	}

	/**
	 * Coerce untrusted input to the schema, then validate.
	 *
	 * @param array<string,mixed> $raw     Raw definition.
	 * @param array<string,mixed> $context See validate().
	 * @return array<string,mixed>|\WP_Error
	 */
	public function normalize( array $raw, array $context = array() ) {
		$out = array();
		foreach ( $this->fields() as $name => $field ) {
			$out[ $name ] = $this->coerce( $field, $raw[ $name ] ?? ( $field['default'] ?? null ) );
		}

		$id_name = $this->identifier();
		$id_field = $this->fields()[ $id_name ];
		if ( '' === $out[ $id_name ] ) {
			/* translators: %s: setting label */
			return new \WP_Error( 'nsol_def_identifier', sprintf( __( '%s is required.', 'nsol-custom-fields' ), $id_field['label'] ), array( 'status' => 400 ) );
		}
		foreach ( $this->fields() as $name => $field ) {
			if ( ! empty( $field['required'] ) && '' === $out[ $name ] ) {
				/* translators: %s: setting label */
				return new \WP_Error( 'nsol_def_required', sprintf( __( '%s is required.', 'nsol-custom-fields' ), $field['label'] ), array( 'status' => 400 ) );
			}
		}

		$error = $this->validate( $out, $context );
		return $error ?? $out;
	}

	/**
	 * @param array<string,mixed> $field Schema entry.
	 * @param mixed               $value Raw value.
	 * @return mixed
	 */
	protected function coerce( array $field, $value ) {
		$default = $field['default'] ?? ( in_array( $field['kind'], array( 'multiselect', 'labels' ), true ) ? array() : '' );
		$value   = null === $value ? $default : $value;
		$max     = isset( $field['max'] ) ? (int) $field['max'] : 0;

		switch ( $field['kind'] ) {
			case 'checkbox':
				return (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );

			case 'number':
				return ( is_numeric( $value ) && '' !== $value ) ? (int) $value : '';

			case 'slug':
				$slug = strtolower( is_scalar( $value ) ? trim( (string) $value ) : '' );
				$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', $slug );
				// Identifiers are never silently shortened (the validator rejects a too long one); other slugs are cut to size.
				if ( ! empty( $field['reject_long'] ) ) {
					return substr( $slug, 0, 200 );
				}
				return $max > 0 ? substr( $slug, 0, $max ) : $slug;

			case 'select':
				$choices = array_map( 'strval', array_keys( $field['choices'] ?? array() ) );
				return in_array( (string) $value, $choices, true ) ? (string) $value : (string) $default;

			case 'multiselect':
				$choices = array_map( 'strval', array_keys( $field['choices'] ?? array() ) );
				$picked  = is_array( $value ) ? $value : array();
				return array_values( array_unique( array_filter( array_map( 'strval', array_filter( $picked, 'is_scalar' ) ), static fn( $v ) => in_array( $v, $choices, true ) ) ) );

			case 'labels':
				$allowed = array_keys( $field['choices'] ?? array() );
				$out     = array();
				foreach ( is_array( $value ) ? $value : array() as $key => $label ) {
					if ( in_array( $key, $allowed, true ) && is_scalar( $label ) && '' !== trim( (string) $label ) ) {
						$out[ $key ] = sanitize_text_field( (string) $label );
					}
				}
				return $out;

			case 'textarea':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';

			case 'csv':
				$parts = preg_split( '/\s*,\s*/', is_scalar( $value ) ? trim( (string) $value ) : '' ) ?: array();
				return implode( ', ', array_filter( array_map( 'sanitize_text_field', $parts ), static fn( $p ) => '' !== $p ) );

			case 'icon':
			case 'text':
			default:
				$text = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
				return $max > 0 ? mb_substr( $text, 0, $max ) : $text;
		}
	}
}
