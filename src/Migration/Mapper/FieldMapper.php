<?php
/**
 * ACF field groups and fields -> the raw configuration the field group repository saves.
 *
 * What it keeps: field keys, names, labels, instructions, required, wrapper, conditional logic, nesting (sub fields,
 * flexible content layouts and their keys) and every setting this plugin has an equivalent for. Keys and names are
 * never changed, because they are what ties existing values to their definitions (`name` / `_name` = field key).
 *
 * What it reports instead of hiding: field types this plugin does not have (the field is left out, its values stay
 * where they are), settings with no equivalent, and conditional logic that pointed at a field that was left out.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Migration\Mapper;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

final class FieldMapper {

	/** Settings that are bookkeeping or runtime state, never worth a note. */
	private const IGNORED = array(
		'key', 'label', 'name', 'type', 'instructions', 'required', 'conditional_logic', 'wrapper', 'sub_fields', 'layouts',
		'ID', 'id', 'parent', 'parent_layout', 'menu_order', '_name', '_prepare', '_valid', 'prefix', 'value', 'class',
		'aria-label', 'local', '_origin', 'modified', 'default_value', 'placeholder',
	);

	/** Group settings handled explicitly (the rest are reported when set). */
	private const GROUP_KNOWN = array( 'key', 'title', 'fields', 'location', 'position', 'style', 'label_placement', 'instruction_placement', 'description', 'active', 'menu_order', 'ID', 'id', 'modified', 'local', '_origin', 'show_in_rest', 'hide_on_screen', 'parent' );

	private FieldTypeRegistry $types;

	public function __construct( ?FieldTypeRegistry $types = null ) {
		$this->types = $types ?? FieldTypeRegistry::instance();
	}

	/**
	 * @param array<string,mixed>        $acf          ACF group (export shape).
	 * @param callable(string):?int|null $term_by_slug Resolves category slugs for location rules.
	 * @return array{group:?array,notes:string[],unsupported:array,source_fields:int,mapped_fields:int,error:?string}
	 */
	public function map_group( array $acf, ?callable $term_by_slug = null ): array {
		$key   = (string) ( $acf['key'] ?? '' );
		$title = trim( (string) ( $acf['title'] ?? '' ) );
		$out   = array( 'group' => null, 'notes' => array(), 'unsupported' => array(), 'source_fields' => 0, 'mapped_fields' => 0, 'error' => null );

		if ( 0 !== strpos( $key, MetaKeyResolver::GROUP_KEY_PREFIX ) || ! MetaKeyResolver::is_valid_key( $key ) ) {
			$out['error'] = sprintf( 'The group key "%s" is not a valid key (letters, numbers and underscores after "group_").', $key );
			return $out;
		}
		$source_fields        = is_array( $acf['fields'] ?? null ) ? $acf['fields'] : array();
		$out['source_fields'] = count( Bundle::flatten_fields( $source_fields ) );

		$mapped_fields = $this->map_fields( $source_fields, $out );
		$out['mapped_fields'] = count( Bundle::flatten_fields( $mapped_fields ) );

		$location = LocationMapper::map( $acf['location'] ?? array(), $term_by_slug );
		foreach ( $location['notes'] as $note ) {
			$out['notes'][] = $note;
		}

		$position = (string) ( $acf['position'] ?? 'normal' );
		if ( 'acf_after_title' === $position ) {
			$out['notes'][] = 'The position "after the title" does not exist here; the group is shown below the editor.';
		}
		if ( ! empty( $acf['hide_on_screen'] ) ) {
			$out['notes'][] = 'The "hide on screen" setting is not supported and was not imported.';
		}
		foreach ( $acf as $setting => $value ) {
			if ( ! in_array( $setting, self::GROUP_KNOWN, true ) && '' !== $value && null !== $value && array() !== $value && 0 !== $value && '0' !== $value && false !== $value ) {
				$out['notes'][] = sprintf( 'The group setting "%s" is not supported and was not imported.', $setting );
			}
		}

		$active = ! array_key_exists( 'active', $acf ) || (bool) filter_var( $acf['active'], FILTER_VALIDATE_BOOLEAN );
		$out['group'] = array(
			'key'                   => $key,
			'title'                 => '' !== $title ? $title : $key,
			'description'           => is_scalar( $acf['description'] ?? null ) ? (string) $acf['description'] : '',
			'active'                => $active && (bool) $location['location'],
			'menu_order'            => (int) ( $acf['menu_order'] ?? 0 ),
			'location'              => $location['location'],
			'position'              => 'side' === $position ? 'side' : 'normal',
			'style'                 => 'seamless' === ( $acf['style'] ?? '' ) ? 'seamless' : 'default',
			'label_placement'       => 'left' === ( $acf['label_placement'] ?? '' ) ? 'left' : 'top',
			'instruction_placement' => 'field' === ( $acf['instruction_placement'] ?? '' ) ? 'field' : 'label',
			'fields'                => $mapped_fields,
		);
		return $out;
	}

	/**
	 * Map a list of sibling fields.
	 *
	 * @param array<int,mixed>   $acf_fields ACF fields.
	 * @param array<string,mixed> $report    Result being built: `notes` and `unsupported` are appended to.
	 * @return array<int,array<string,mixed>>
	 */
	public function map_fields( array $acf_fields, array &$report ): array {
		$out = array();
		foreach ( $acf_fields as $acf ) {
			if ( ! is_array( $acf ) ) {
				continue;
			}
			$type = (string) ( $acf['type'] ?? '' );
			if ( ! $this->types->has( $type ) ) {
				$report['unsupported'][] = array(
					'key'   => (string) ( $acf['key'] ?? '' ),
					'name'  => (string) ( $acf['name'] ?? '' ),
					'label' => (string) ( $acf['label'] ?? '' ),
					'type'  => $type,
				);
				$report['notes'][] = sprintf( 'The field "%s" (%s) has the type "%s", which this plugin does not have. It was left out; its saved values are untouched.', $acf['label'] ?? '', $acf['name'] ?? '', $type );
				continue;
			}
			$out[] = $this->map_field( $acf, $type, $report );
		}
		return $this->clean_conditional_logic( $out, $report );
	}

	/**
	 * @param array<string,mixed> $acf    ACF field.
	 * @param array<string,mixed> $report Report being built.
	 * @return array<string,mixed>
	 */
	private function map_field( array $acf, string $type, array &$report ): array {
		$handler  = $this->types->get( $type );
		$label    = (string) ( $acf['label'] ?? '' );
		$name     = (string) ( $acf['name'] ?? '' );
		$consumed = array();

		$field = array(
			'key'               => (string) ( $acf['key'] ?? '' ),
			'label'             => '' !== $label ? $label : $name,
			'name'              => $name,
			'type'              => $type,
			'instructions'      => is_scalar( $acf['instructions'] ?? null ) ? (string) $acf['instructions'] : '',
			'required'          => (bool) filter_var( $acf['required'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			'wrapper'           => is_array( $acf['wrapper'] ?? null ) ? $acf['wrapper'] : array(),
			'conditional_logic' => self::logic( $acf['conditional_logic'] ?? array() ),
		);

		foreach ( $handler->settings_schema() as $entry ) {
			$setting = $entry['name'];
			if ( ! array_key_exists( $setting, $acf ) ) {
				continue;
			}
			$field[ $setting ] = self::convert( $setting, (string) $entry['kind'], $acf[ $setting ], $type, $report, $label );
			$consumed[]        = $setting;
		}
		$this->type_specific( $type, $acf, $field, $consumed, $report, $label );

		foreach ( array( 'default_value', 'placeholder' ) as $common ) {
			if ( ! array_key_exists( $common, $acf ) ) {
				continue;
			}
			if ( $handler->supports( $common ) && ! isset( $field[ $common ] ) ) {
				$field[ $common ] = self::text_value( $acf[ $common ] );
			} elseif ( ! $handler->supports( $common ) && self::is_set( $acf[ $common ] ) && ! in_array( $common, $consumed, true ) ) {
				$report['notes'][] = sprintf( 'The field "%s": the setting "%s" is not supported for this type and was not imported.', $label, $common );
			}
		}

		foreach ( $acf as $setting => $value ) {
			if ( ! in_array( $setting, self::IGNORED, true ) && ! in_array( $setting, $consumed, true ) && self::is_set( $value ) ) {
				$report['notes'][] = sprintf( 'The field "%s": the setting "%s" is not supported and was not imported.', $label, $setting );
			}
		}

		if ( is_array( $acf['sub_fields'] ?? null ) && $handler->has_sub_fields() && ! $handler->uses_layouts() ) {
			$field['sub_fields'] = $this->map_fields( $acf['sub_fields'], $report );
		}
		if ( $handler->uses_layouts() ) {
			$field['layouts'] = array();
			foreach ( is_array( $acf['layouts'] ?? null ) ? $acf['layouts'] : array() as $layout ) {
				if ( ! is_array( $layout ) ) {
					continue;
				}
				$field['layouts'][] = array(
					'key'        => (string) ( $layout['key'] ?? '' ),
					'name'       => (string) ( $layout['name'] ?? '' ),
					'label'      => '' !== trim( (string) ( $layout['label'] ?? '' ) ) ? (string) $layout['label'] : (string) ( $layout['name'] ?? '' ),
					'display'    => (string) ( $layout['display'] ?? 'block' ),
					'min'        => $layout['min'] ?? '',
					'max'        => $layout['max'] ?? '',
					'sub_fields' => $this->map_fields( is_array( $layout['sub_fields'] ?? null ) ? $layout['sub_fields'] : array(), $report ),
				);
			}
		}
		return $field;
	}

	/**
	 * Settings that need more than a copy.
	 *
	 * @param array<string,mixed> $acf      ACF field.
	 * @param array<string,mixed> $field    Field being built.
	 * @param string[]            $consumed Settings that have been handled (by reference).
	 * @param array<string,mixed> $report   Report.
	 */
	private function type_specific( string $type, array $acf, array &$field, array &$consumed, array &$report, string $label ): void {
		if ( in_array( $type, array( 'select', 'checkbox', 'radio', 'button_group' ), true ) ) {
			$field['choices'] = self::choices_text( $acf['choices'] ?? array(), $report, $label );
			$consumed[]       = 'choices';
			$default          = $acf['default_value'] ?? '';
			$field['default_value'] = self::text_value( $default );
			$consumed[]       = 'default_value';
		}
		if ( 'true_false' === $type ) {
			$field['default_on'] = (bool) filter_var( $acf['default_value'] ?? false, FILTER_VALIDATE_BOOLEAN );
			$consumed[]          = 'default_value';
		}
		foreach ( array( 'min_size', 'max_size' ) as $size ) {
			if ( isset( $field[ $size ] ) || array_key_exists( $size, $acf ) ) {
				$field[ $size ] = self::megabytes( $acf[ $size ] ?? '', $report, $label, $size );
				$consumed[]     = $size;
			}
		}
		if ( in_array( $type, array( 'date_picker', 'date_time_picker', 'time_picker' ), true ) ) {
			foreach ( array( 'display_format', 'first_day' ) as $unsupported ) {
				if ( self::is_set( $acf[ $unsupported ] ?? null ) ) {
					$report['notes'][] = sprintf( 'The field "%s": "%s" is not supported (dates use the browser\'s own date input) and was not imported.', $label, $unsupported );
				}
				$consumed[] = $unsupported;
			}
		}
		if ( 'clone' === $type ) {
			$field['clone'] = array_values( array_filter( array_map( 'strval', (array) ( $acf['clone'] ?? array() ) ), 'is_string' ) );
			$consumed[]     = 'clone';
		}
	}

	/**
	 * One setting, converted for its kind.
	 *
	 * @param mixed               $value  ACF value.
	 * @param array<string,mixed> $report Report.
	 * @return mixed
	 */
	private static function convert( string $setting, string $kind, $value, string $type, array &$report, string $label ) {
		switch ( $kind ) {
			case 'checkbox':
				return (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			case 'number':
				return is_numeric( $value ) ? $value + 0 : '';
			case 'multiselect':
				return array_values( array_map( 'strval', array_filter( is_array( $value ) ? $value : ( '' === $value || null === $value ? array() : array( $value ) ), 'is_scalar' ) ) );
			default:
				return self::text_value( $value );
		}
	}

	/**
	 * @param mixed $value ACF value.
	 */
	private static function text_value( $value ): string {
		if ( is_array( $value ) ) {
			return implode( "\n", array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * ACF choices (value => label) as the "value : label" lines this plugin stores.
	 *
	 * @param mixed               $choices ACF choices.
	 * @param array<string,mixed> $report  Report.
	 */
	private static function choices_text( $choices, array &$report, string $label ): string {
		if ( is_string( $choices ) ) {
			return $choices; // Already text (some exports keep ACF's textarea form).
		}
		$lines = array();
		foreach ( is_array( $choices ) ? $choices : array() as $value => $text ) {
			$value = (string) $value;
			$text  = is_scalar( $text ) ? (string) $text : $value;
			if ( false !== strpos( $value, ':' ) ) {
				$report['notes'][] = sprintf( 'The field "%s": the choice value "%s" contains a colon, which this plugin\'s choice list cannot hold; check it after the import.', $label, $value );
			}
			$lines[] = $value === $text ? $value : $value . ' : ' . $text;
		}
		return implode( "\n", $lines );
	}

	/**
	 * A file size limit ("2", "2MB", "512 KB") as megabytes.
	 *
	 * @param mixed               $value  ACF value.
	 * @param array<string,mixed> $report Report.
	 * @return int|float|string
	 */
	private static function megabytes( $value, array &$report, string $label, string $setting ) {
		if ( '' === $value || null === $value ) {
			return '';
		}
		if ( is_numeric( $value ) ) {
			return $value + 0;
		}
		if ( is_string( $value ) && preg_match( '/^\s*([\d.]+)\s*(kb|mb|gb)?\s*$/i', $value, $m ) ) {
			$n    = (float) $m[1];
			$unit = strtolower( $m[2] ?? 'mb' );
			return 'kb' === $unit ? round( $n / 1024, 3 ) : ( 'gb' === $unit ? $n * 1024 : $n );
		}
		$report['notes'][] = sprintf( 'The field "%s": the size "%s" for "%s" could not be read and was not imported.', $label, (string) $value, $setting );
		return '';
	}

	/**
	 * @param mixed $logic ACF conditional logic (0 / false / list of AND groups).
	 * @return array<int,array<int,array<string,string>>>
	 */
	private static function logic( $logic ): array {
		$out = array();
		foreach ( is_array( $logic ) ? $logic : array() as $and_group ) {
			$rules = array();
			foreach ( is_array( $and_group ) ? $and_group : array() as $rule ) {
				if ( is_array( $rule ) && isset( $rule['field'], $rule['operator'] ) ) {
					$rules[] = array( 'field' => (string) $rule['field'], 'operator' => (string) $rule['operator'], 'value' => is_scalar( $rule['value'] ?? null ) ? (string) $rule['value'] : '' );
				}
			}
			if ( $rules ) {
				$out[] = $rules;
			}
		}
		return $out;
	}

	/**
	 * Conditional logic may only point at a sibling that stores a single value. Rules pointing at a field that was left
	 * out, or at something that cannot be compared, would make the whole group fail to import; leave the AND group out
	 * instead and say so.
	 *
	 * @param array<int,array<string,mixed>> $fields Mapped siblings.
	 * @param array<string,mixed>            $report Report.
	 * @return array<int,array<string,mixed>>
	 */
	private function clean_conditional_logic( array $fields, array &$report ): array {
		$usable = array();
		foreach ( $fields as $field ) {
			$type = $this->types->get( $field['type'] );
			if ( null !== $type && $type->stores_value() && ! $type->has_sub_fields() ) {
				$usable[ $field['key'] ] = true;
			}
		}
		foreach ( $fields as $i => $field ) {
			$kept = array();
			foreach ( $field['conditional_logic'] ?? array() as $and_group ) {
				$ok = true;
				foreach ( $and_group as $rule ) {
					if ( ! isset( $usable[ $rule['field'] ] ) || $rule['field'] === $field['key'] || ! in_array( $rule['operator'], \Nsol\CustomFields\Fields\ConditionalLogic::OPERATORS, true ) ) {
						$ok = false;
						break;
					}
				}
				if ( $ok ) {
					$kept[] = $and_group;
				} else {
					$report['notes'][] = sprintf( 'The field "%s": a conditional logic rule refers to a field that is not available here (left out, or not comparable); that rule group was left out.', $field['label'] );
				}
			}
			$fields[ $i ]['conditional_logic'] = $kept;
		}
		return $fields;
	}

	/**
	 * Whether a setting carries information (not empty, zero or false).
	 *
	 * @param mixed $value Value.
	 */
	private static function is_set( $value ): bool {
		return null !== $value && '' !== $value && array() !== $value && 0 !== $value && '0' !== $value && false !== $value;
	}
}
