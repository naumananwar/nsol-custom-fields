<?php
/**
 * What may be read and written through REST for an object, and how: shared by the values API and the WooCommerce
 * REST integration so both expose the same fields and run the same checks.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Rest;

use Nsol\CustomFields\Api\InputMapper;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\ObjectSaver;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\ValueStore;

defined( 'ABSPATH' ) || exit;

final class FieldAccess {

	/** Largest update body accepted (bytes of JSON). */
	public const MAX_BYTES = 1048576;

	/**
	 * Top level fields of the groups that apply in a context, keyed by name. Password and presentational fields are
	 * left out, and `nsol/rest_field_visible` can hide more.
	 *
	 * @param array<string,mixed> $context Screen context.
	 * @return array<string,array<string,mixed>>
	 */
	public static function exposed_fields( array $context, ?ObjectRef $ref ): array {
		$types = FieldTypeRegistry::instance();
		$out   = array();
		foreach ( Registry::groups_for_context( $context ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				$type = $types->get( $field['type'] );
				if ( null === $type || ! $type->stores_value() || 'password' === $field['type'] ) {
					continue;
				}
				if ( ! apply_filters( 'nsol/rest_field_visible', true, $field, $ref ) ) {
					continue;
				}
				$out[ $field['name'] ] = $field;
			}
		}
		return $out;
	}

	/**
	 * Values of some fields, safe for JSON.
	 *
	 * @param string[] $names  Field names.
	 * @param bool     $format Apply return formats.
	 * @return array<string,mixed>
	 */
	public static function values( ObjectRef $ref, array $names, bool $format = true ): array {
		$values = array();
		foreach ( $names as $name ) {
			$values[ $name ] = self::plain( Values::get( $name, $ref, $format ) );
		}
		return $values;
	}

	/**
	 * Check a set of name-keyed values against the groups that apply, without saving anything.
	 *
	 * @param array<string,mixed> $context Screen context.
	 * @param mixed               $posted  Name => value.
	 * @return array{input:array<string,mixed>,groups:array}|\WP_Error Key-keyed input ready for ObjectSaver, or the error.
	 */
	public static function validate( ?ObjectRef $ref, array $context, $posted ) {
		if ( ! is_array( $posted ) || array() === $posted ) {
			return new \WP_Error( 'nsol_no_fields', __( 'Send the values to save in "fields", for example {"fields":{"name":"value"}}.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( strlen( (string) wp_json_encode( $posted ) ) > self::MAX_BYTES ) {
			return new \WP_Error( 'nsol_too_large', __( 'The submitted values are too large.', 'nsol-custom-fields' ), array( 'status' => 413 ) );
		}

		$exposed = self::exposed_fields( $context, $ref );
		$unknown = array();
		$input   = array();
		foreach ( $posted as $name => $value ) {
			if ( ! is_string( $name ) || ! isset( $exposed[ $name ] ) ) {
				$unknown[] = (string) $name;
				continue;
			}
			$input[ $exposed[ $name ]['key'] ] = InputMapper::to_input( $exposed[ $name ], $value );
		}
		if ( $unknown ) {
			return new \WP_Error(
				'nsol_unknown_fields',
				/* translators: %s: comma separated field names */
				sprintf( __( 'These fields do not exist or cannot be set here: %s', 'nsol-custom-fields' ), implode( ', ', $unknown ) ),
				array( 'status' => 400, 'fields' => $unknown )
			);
		}

		$groups = Registry::groups_for_context( $context );
		$all    = self::flat( $groups );
		$types  = FieldTypeRegistry::instance();
		$check  = FieldValidator::process(
			$all,
			$input,
			$types,
			static function ( array $field ) use ( $ref, $types ) {
				$type = $types->get( $field['type'] );
				return ( null === $ref || null === $type || $type->has_sub_fields() || ! $type->stores_value() ) ? null : ValueStore::get( $ref, $field['name'] );
			}
		);
		if ( $check['errors'] ) {
			$names  = self::names_by_key( $all );
			$errors = array();
			foreach ( $check['errors'] as $key => $message ) {
				$errors[ $names[ $key ] ?? $key ] = $message;
			}
			return new \WP_Error( 'nsol_invalid_values', __( 'Some values are not valid; nothing was saved.', 'nsol-custom-fields' ), array( 'status' => 422, 'errors' => $errors ) );
		}
		return array( 'input' => $input, 'groups' => $groups );
	}

	/**
	 * Validate and save (all or nothing).
	 *
	 * @param array<string,mixed> $context Screen context.
	 * @param mixed               $posted  Name => value.
	 * @return array{saved:string[],skipped:string[]}|\WP_Error
	 */
	public static function write( ObjectRef $ref, array $context, $posted ) {
		$checked = self::validate( $ref, $context, $posted );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		return self::save_checked( $ref, $checked, $posted );
	}

	/**
	 * Save input that validate() accepted.
	 *
	 * @param array{input:array<string,mixed>,groups:array} $checked Result of validate().
	 * @param array<string,mixed>                           $posted  The original name-keyed values.
	 * @return array{saved:string[],skipped:string[]}|\WP_Error
	 */
	public static function save_checked( ObjectRef $ref, array $checked, array $posted ) {
		$result = ObjectSaver::save( $ref, $checked['groups'], $checked['input'] );
		$names  = self::names_by_key( self::flat( $checked['groups'] ) );
		if ( $result['errors'] ) {
			$errors = array();
			foreach ( $result['errors'] as $key => $message ) {
				$errors[ $names[ $key ] ?? $key ] = $message;
			}
			return new \WP_Error( 'nsol_invalid_values', __( 'Some values are not valid.', 'nsol-custom-fields' ), array( 'status' => 422, 'errors' => $errors ) );
		}
		$saved = array_values( array_map( static fn( $key ) => $names[ $key ] ?? $key, $result['saved'] ) );
		return array( 'saved' => $saved, 'skipped' => array_values( array_diff( array_keys( $posted ), $saved ) ) );
	}

	/**
	 * Make a value safe to put in JSON: WordPress objects become a few public properties (never the raw object, which
	 * can carry password hashes or emails), everything else is kept.
	 *
	 * @param mixed $value Formatted value.
	 * @return mixed
	 */
	public static function plain( $value ) {
		if ( $value instanceof \WP_Post ) {
			return array( 'id' => (int) $value->ID, 'type' => $value->post_type, 'title' => get_the_title( $value ), 'link' => get_permalink( $value ) ?: null );
		}
		if ( $value instanceof \WP_Term ) {
			return array( 'id' => (int) $value->term_id, 'name' => $value->name, 'slug' => $value->slug, 'taxonomy' => $value->taxonomy );
		}
		if ( $value instanceof \WP_User ) {
			return array( 'id' => (int) $value->ID, 'display_name' => $value->display_name );
		}
		if ( $value instanceof \WP_Comment ) {
			return array( 'id' => (int) $value->comment_ID );
		}
		if ( is_array( $value ) ) {
			return array_map( array( self::class, 'plain' ), $value );
		}
		return is_object( $value ) ? null : $value;
	}

	/**
	 * @param array<int,array<string,mixed>> $groups Groups.
	 * @return array<int,array<string,mixed>>
	 */
	private static function flat( array $groups ): array {
		$all = array();
		foreach ( $groups as $group ) {
			$all = array_merge( $all, $group['fields'] );
		}
		return $all;
	}

	/**
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<string,string> key => name
	 */
	private static function names_by_key( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$out[ $field['key'] ] = $field['name'];
		}
		return $out;
	}
}
