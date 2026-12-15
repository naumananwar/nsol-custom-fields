<?php
/**
 * Validates and stores submitted field input for any kind of object.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;

defined( 'ABSPATH' ) || exit;

/**
 * The one save pipeline behind posts, users, terms, comments, menu items, options pages and blocks: sanitise,
 * validate (honouring conditional logic), write through FieldValueIO, then run after-save hooks. Fields that fail
 * validation are not written and are reported by field key.
 */
final class ObjectSaver {

	/**
	 * @param ObjectRef                        $ref    Where to store the values.
	 * @param array<int,array<string,mixed>>   $groups Field groups that apply to the object.
	 * @param array<string,mixed>              $input  Unslashed input keyed by field key.
	 * @return array{saved:string[],errors:array<string,string>}
	 */
	public static function save( ObjectRef $ref, array $groups, array $input ): array {
		$fields = array();
		foreach ( $groups as $group ) {
			$fields = array_merge( $fields, $group['fields'] );
		}

		$types  = FieldTypeRegistry::instance();
		$result = FieldValidator::process(
			$fields,
			$input,
			$types,
			static function ( array $field ) use ( $ref, $types ) {
				$type = $types->get( $field['type'] );
				// Containers cannot be the subject of a condition, so they are not read here.
				return ( null === $type || $type->has_sub_fields() || ! $type->stores_value() ) ? null : ValueStore::get( $ref, $field['name'] );
			}
		);

		$saved = array();
		foreach ( $result['values'] as $key => $item ) {
			FieldValueIO::write( $ref, $item['field'], $item['value'] );
			$type = $types->get( $item['field']['type'] );
			if ( null !== $type ) {
				$type->after_save( $item['value'], $item['field'], $ref );
			}
			$saved[] = $key;
		}
		if ( $result['errors'] ) {
			Logger::debug( 'Field validation failed on save', array( 'object' => (string) $ref, 'errors' => $result['errors'] ) );
		}
		return array( 'saved' => $saved, 'errors' => $result['errors'] );
	}
}
