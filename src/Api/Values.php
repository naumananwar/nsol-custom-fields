<?php
/**
 * Field value API (the engine behind the public nsol_* functions added in Phase 6).
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\FieldValueIO;
use Nsol\CustomFields\Storage\MetaKeyResolver;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\ValueStore;

defined( 'ABSPATH' ) || exit;

final class Values {

	/**
	 * Resolve a reference, defaulting to the current post.
	 *
	 * @param mixed $ref Post ID, "user_5", "term_3", "option", objects, or null for the current post.
	 */
	public static function resolve_ref( $ref = null ): ?ObjectRef {
		if ( null === $ref || false === $ref ) {
			// Inside a block template the current block's own fields are the default subject.
			$block_ref = \Nsol\CustomFields\Blocks\BlockContext::current_ref();
			if ( null !== $block_ref ) {
				return $block_ref;
			}
			$id = (int) get_the_ID();
			if ( $id <= 0 ) {
				$queried = get_queried_object_id();
				$id      = $queried > 0 && is_singular() ? (int) $queried : 0;
			}
			return $id > 0 ? new ObjectRef( ObjectRef::POST, $id ) : null;
		}
		return ObjectRef::from( $ref );
	}

	/**
	 * Find the field definition for a name on an object: first through the stored reference, then by name.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find_field( ObjectRef $ref, string $name ): ?array {
		$key = ValueStore::get_reference( $ref, $name );
		if ( null !== $key ) {
			$field = Registry::field_by_key( $key );
			if ( null !== $field ) {
				return $field;
			}
		}
		return MetaKeyResolver::is_valid_name( $name ) ? Registry::field_by_name( $name ) : null;
	}

	/**
	 * Get a value.
	 *
	 * @param string $name   Field name.
	 * @param mixed  $ref    Object reference (null = current post).
	 * @param bool   $format Apply the field type's return format.
	 * @return mixed Null when the object cannot be resolved.
	 */
	public static function get( string $name, $ref = null, bool $format = true ) {
		$object = self::resolve_ref( $ref );
		if ( null === $object || ! MetaKeyResolver::is_valid_name( $name ) ) {
			return null;
		}

		$field = self::find_field( $object, $name );

		if ( null === $field ) {
			return ValueStore::get( $object, $name );
		}
		$raw = FieldValueIO::read( $object, $field );
		$type = FieldTypeRegistry::instance()->get( $field['type'] );
		if ( null !== $type && ! $type->stores_value() ) {
			return null;
		}
		if ( null === $raw && null !== $type ) {
			$raw = $type->default_value( $field );
		}
		if ( null !== $type ) {
			$raw = $type->load_value( $raw, $field, $object );
		}
		$raw = apply_filters( 'nsol/load_value', $raw, $object, $field );
		if ( ! $format || null === $raw ) {
			return $raw;
		}

		$value = null === $type ? $raw : $type->format( $raw, $field );
		return apply_filters( 'nsol/format_value', $value, $object, $field );
	}

	/**
	 * Update a value. Known fields are normalised by their type (no required/length validation here;
	 * validation belongs to user input, see FieldValidator).
	 *
	 * @param mixed $value Value.
	 * @param mixed $ref   Object reference (null = current post).
	 */
	public static function update( string $name, $value, $ref = null ): bool {
		$object = self::resolve_ref( $ref );
		if ( null === $object || ! MetaKeyResolver::is_valid_name( $name ) ) {
			return false;
		}
		$field = self::find_field( $object, $name );
		$key   = null;
		$type  = null;
		if ( null !== $field ) {
			$key  = $field['key'];
			$type = FieldTypeRegistry::instance()->get( $field['type'] );
			if ( null !== $type ) {
				$value = $type->prepare_save( $value, $field );
			}
			$value = apply_filters( 'nsol/update_value', $value, $object, $field );
		}
		if ( null !== $field ) {
			FieldValueIO::write( $object, $field, $value );
			$ok = true;
		} else {
			$ok = ValueStore::update( $object, $name, $value, $key );
		}
		if ( $ok && null !== $type ) {
			$type->after_save( $value, $field, $object );
		}
		return $ok;
	}

	/**
	 * Delete a value and its reference.
	 *
	 * @param mixed $ref Object reference (null = current post).
	 */
	public static function delete( string $name, $ref = null ): bool {
		$object = self::resolve_ref( $ref );
		if ( null === $object || ! MetaKeyResolver::is_valid_name( $name ) ) {
			return false;
		}
		$field = self::find_field( $object, $name );
		if ( null !== $field ) {
			FieldValueIO::delete( $object, $field );
			return true;
		}
		return ValueStore::delete( $object, $name );
	}

	/**
	 * All fields that have a stored reference on an object (works for any object type).
	 *
	 * @param mixed $ref    Object reference (null = current post).
	 * @param bool  $format Apply return formats.
	 * @return array<string,mixed>
	 */
	public static function get_all( $ref = null, bool $format = true ): array {
		$object = self::resolve_ref( $ref );
		if ( null === $object ) {
			return array();
		}
		$out = array();
		foreach ( ValueStore::references( $object ) as $name => $field_key ) {
			// Nested values (rows of a repeater, members of a group) are part of their container's value.
			$known = Registry::field_by_key( $field_key );
			if ( null !== $known && ! Registry::is_top_level_key( $field_key ) ) {
				continue;
			}
			$out[ $name ] = self::get( $name, $object, $format );
		}
		return $out;
	}
}
