<?php
/**
 * Validates and normalises field group and field arrays from untrusted input.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Storage;

use Nsol\CustomFields\Fields\ConditionalLogic;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Location\Matcher;

defined( 'ABSPATH' ) || exit;

final class GroupNormalizer {

	/** Where a group's fields appear on the WooCommerce product screen ("metabox" = a normal box under the editor). */
	public const WC_PANELS = array( 'metabox', 'general', 'pricing', 'inventory', 'shipping', 'advanced', 'tab' );

	/** Where a group's fields are shown on the product page of the shop. */
	public const WC_OUTPUTS = array( 'none', 'additional_information', 'tab', 'after_summary', 'after_cart' );

	public const MAX_FIELDS = 1000;
	public const MAX_DEPTH  = 8;

	private FieldTypeRegistry $types;

	public function __construct( ?FieldTypeRegistry $types = null ) {
		$this->types = $types ?? FieldTypeRegistry::instance();
	}

	/**
	 * Normalise a field group.
	 *
	 * @param array<string,mixed> $raw Raw group.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function normalize( array $raw ) {
		$title = isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? trim( sanitize_text_field( (string) $raw['title'] ) ) : '';
		if ( '' === $title ) {
			return new \WP_Error( 'nsol_group_title', __( 'A field group needs a title.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}

		$key = isset( $raw['key'] ) && is_string( $raw['key'] ) && '' !== $raw['key'] ? $raw['key'] : MetaKeyResolver::generate_key( 'group' );
		if ( 0 !== strpos( $key, MetaKeyResolver::GROUP_KEY_PREFIX ) || ! MetaKeyResolver::is_valid_key( $key ) ) {
			return new \WP_Error( 'nsol_group_key', __( 'Invalid field group key.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}

		list( $location, $error ) = Matcher::normalize( $raw['location'] ?? array() );
		if ( null !== $error ) {
			return new \WP_Error( 'nsol_group_location', $error, array( 'status' => 400 ) );
		}

		$counter = 0;
		$keys    = array();
		$fields  = $this->normalize_fields( is_array( $raw['fields'] ?? null ) ? $raw['fields'] : array(), 0, $counter, $keys );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		return array(
			'key'                   => $key,
			'title'                 => $title,
			'description'           => isset( $raw['description'] ) && is_scalar( $raw['description'] ) ? sanitize_textarea_field( (string) $raw['description'] ) : '',
			'active'                => ! array_key_exists( 'active', $raw ) || (bool) filter_var( $raw['active'], FILTER_VALIDATE_BOOLEAN ),
			'menu_order'            => isset( $raw['menu_order'] ) ? (int) $raw['menu_order'] : 0,
			'location'              => $location,
			'position'              => $this->one_of( $raw['position'] ?? '', array( 'normal', 'side' ), 'normal' ),
			'style'                 => $this->one_of( $raw['style'] ?? '', array( 'default', 'seamless' ), 'default' ),
			'label_placement'       => $this->one_of( $raw['label_placement'] ?? '', array( 'top', 'left' ), 'top' ),
			'instruction_placement' => $this->one_of( $raw['instruction_placement'] ?? '', array( 'label', 'field' ), 'label' ),
			'wc_panel'              => $this->one_of( $raw['wc_panel'] ?? '', self::WC_PANELS, 'metabox' ),
			'wc_output'             => $this->one_of( $raw['wc_output'] ?? '', self::WC_OUTPUTS, 'none' ),
			'fields'                => $fields,
		);
	}

	/**
	 * @param array<int,mixed>  $raw_fields Raw sibling fields.
	 * @param int               $depth      Nesting depth.
	 * @param int               $counter    Running field count (by reference).
	 * @param array<string,int> $keys       Keys seen so far (by reference).
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	private function normalize_fields( array $raw_fields, int $depth, int &$counter, array &$keys ) {
		if ( $depth > self::MAX_DEPTH ) {
			return new \WP_Error( 'nsol_field_depth', __( 'Fields are nested too deeply.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}

		$out   = array();
		$names = array();
		foreach ( array_values( $raw_fields ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			if ( ++$counter > self::MAX_FIELDS ) {
				return new \WP_Error( 'nsol_field_limit', __( 'Too many fields in one group.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
			}
			$field = $this->normalize_field( $raw, $depth, $counter, $keys );
			if ( is_wp_error( $field ) ) {
				return $field;
			}
			if ( isset( $names[ $field['name'] ] ) ) {
				/* translators: %s: field name */
				return new \WP_Error( 'nsol_field_name_duplicate', sprintf( __( 'The field name "%s" is used more than once at the same level.', 'nsol-custom-fields' ), $field['name'] ), array( 'status' => 400 ) );
			}
			$names[ $field['name'] ] = true;
			$out[]                   = $field;
		}

		// Conditional logic may only look at other fields on the same level.
		$sibling_keys = array_column( $out, 'key' );
		$by_key = array_column( $out, null, 'key' );
		foreach ( $out as $field ) {
			foreach ( ConditionalLogic::referenced_keys( $field['conditional_logic'] ) as $target ) {
				$target_type = isset( $by_key[ $target ] ) ? $this->types->get( $by_key[ $target ]['type'] ) : null;
				// Only fields that hold a single, comparable value can be the subject of a condition.
				$usable = null !== $target_type && $target_type->stores_value() && ! $target_type->has_sub_fields();
				if ( $target === $field['key'] || ! in_array( $target, $sibling_keys, true ) || ! $usable ) {
					/* translators: %s: field label */
					return new \WP_Error( 'nsol_field_conditional_target', sprintf( __( 'The conditional logic of "%s" refers to a field that is not available at this level.', 'nsol-custom-fields' ), $field['label'] ), array( 'status' => 400 ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Normalise the layouts of a flexible content field.
	 *
	 * @param array<int,mixed>  $raw_layouts Raw layouts.
	 * @param int               $depth       Depth of the flexible field.
	 * @param int               $counter     Field counter (by reference).
	 * @param array<string,int> $keys        Keys seen (by reference).
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	private function normalize_layouts( array $raw_layouts, int $depth, int &$counter, array &$keys ) {
		$out          = array();
		$names        = array();
		$layout_keys  = array();
		foreach ( array_values( $raw_layouts ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$label = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? trim( sanitize_text_field( (string) $raw['label'] ) ) : '';
			if ( '' === $label ) {
				return new \WP_Error( 'nsol_layout_label', __( 'Every layout needs a label.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
			}
			$name = isset( $raw['name'] ) && is_string( $raw['name'] ) ? trim( $raw['name'] ) : '';
			if ( '' === $name ) {
				$name = str_replace( '-', '_', sanitize_title( $label ) );
			}
			if ( ! MetaKeyResolver::is_valid_name( $name ) ) {
				/* translators: %s: layout name */
				return new \WP_Error( 'nsol_layout_name', sprintf( __( 'The layout name "%s" is invalid.', 'nsol-custom-fields' ), $name ), array( 'status' => 400 ) );
			}
			if ( isset( $names[ $name ] ) ) {
				/* translators: %s: layout name */
				return new \WP_Error( 'nsol_layout_name_duplicate', sprintf( __( 'The layout name "%s" is used more than once.', 'nsol-custom-fields' ), $name ), array( 'status' => 400 ) );
			}
			$names[ $name ] = true;

			$key = isset( $raw['key'] ) && is_string( $raw['key'] ) && '' !== $raw['key'] ? $raw['key'] : MetaKeyResolver::generate_key( 'layout' );
			if ( 0 !== strpos( $key, MetaKeyResolver::LAYOUT_KEY_PREFIX ) || ! MetaKeyResolver::is_valid_key( $key ) || isset( $layout_keys[ $key ] ) ) {
				return new \WP_Error( 'nsol_layout_key', __( 'Invalid or repeated layout key.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
			}
			$layout_keys[ $key ] = true;

			$min = isset( $raw['min'] ) && is_numeric( $raw['min'] ) ? max( 0, (int) $raw['min'] ) : '';
			$max = isset( $raw['max'] ) && is_numeric( $raw['max'] ) ? max( 0, (int) $raw['max'] ) : '';
			if ( '' !== $min && '' !== $max && $max > 0 && $min > $max ) {
				list( $min, $max ) = array( $max, $min );
			}

			$sub = $this->normalize_fields( is_array( $raw['sub_fields'] ?? null ) ? $raw['sub_fields'] : array(), $depth + 1, $counter, $keys );
			if ( is_wp_error( $sub ) ) {
				return $sub;
			}
			$out[] = array(
				'key'        => $key,
				'name'       => $name,
				'label'      => $label,
				'display'    => $this->one_of( $raw['display'] ?? '', array( 'block', 'table', 'row' ), 'block' ),
				'min'        => $min,
				'max'        => $max,
				'sub_fields' => $sub,
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $raw     Raw field.
	 * @param int                 $depth   Depth.
	 * @param int                 $counter Counter (by reference).
	 * @param array<string,int>   $keys    Keys seen (by reference).
	 * @return array<string,mixed>|\WP_Error
	 */
	private function normalize_field( array $raw, int $depth, int &$counter, array &$keys ) {
		$type_slug = isset( $raw['type'] ) && is_string( $raw['type'] ) ? $raw['type'] : '';
		$type      = $this->types->get( $type_slug );
		if ( null === $type ) {
			/* translators: %s: field type */
			return new \WP_Error( 'nsol_field_type', sprintf( __( 'Unknown field type "%s".', 'nsol-custom-fields' ), $type_slug ), array( 'status' => 400 ) );
		}

		$label = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? trim( sanitize_text_field( (string) $raw['label'] ) ) : '';
		if ( '' === $label ) {
			return new \WP_Error( 'nsol_field_label', __( 'Every field needs a label.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}

		$name = isset( $raw['name'] ) && is_string( $raw['name'] ) ? trim( $raw['name'] ) : '';
		if ( '' === $name ) {
			$name = str_replace( '-', '_', sanitize_title( $label ) );
		}
		if ( ! MetaKeyResolver::is_valid_name( $name ) ) {
			/* translators: %s: field name */
			return new \WP_Error( 'nsol_field_name', sprintf( __( 'The field name "%s" is invalid. Use letters, numbers, underscores and dashes, starting with a letter or underscore.', 'nsol-custom-fields' ), $name ), array( 'status' => 400 ) );
		}

		$key = isset( $raw['key'] ) && is_string( $raw['key'] ) && '' !== $raw['key'] ? $raw['key'] : MetaKeyResolver::generate_key( 'field' );
		if ( 0 !== strpos( $key, MetaKeyResolver::FIELD_KEY_PREFIX ) || ! MetaKeyResolver::is_valid_key( $key ) ) {
			return new \WP_Error( 'nsol_field_key', __( 'Invalid field key.', 'nsol-custom-fields' ), array( 'status' => 400 ) );
		}
		if ( isset( $keys[ $key ] ) ) {
			/* translators: %s: field key */
			return new \WP_Error( 'nsol_field_key_duplicate', sprintf( __( 'The field key "%s" is used more than once.', 'nsol-custom-fields' ), $key ), array( 'status' => 400 ) );
		}
		$keys[ $key ] = 1;

		$wrapper_raw = is_array( $raw['wrapper'] ?? null ) ? $raw['wrapper'] : array();
		$width       = isset( $wrapper_raw['width'] ) && is_numeric( $wrapper_raw['width'] ) ? (int) $wrapper_raw['width'] : 0;

		$field = array(
			'key'          => $key,
			'label'        => $label,
			'name'         => $name,
			'type'         => $type_slug,
			'instructions' => isset( $raw['instructions'] ) && is_scalar( $raw['instructions'] ) ? sanitize_textarea_field( (string) $raw['instructions'] ) : '',
			'required'     => (bool) filter_var( $raw['required'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			'wrapper'      => array(
				'width' => ( $width >= 1 && $width <= 100 ) ? $width : '',
				'class' => $this->classes( $wrapper_raw['class'] ?? '' ),
				'id'    => sanitize_html_class( isset( $wrapper_raw['id'] ) && is_scalar( $wrapper_raw['id'] ) ? (string) $wrapper_raw['id'] : '' ),
			),
		) + $type->sanitize_settings( $raw );

		list( $logic, $logic_error ) = ConditionalLogic::normalize( $raw['conditional_logic'] ?? array() );
		if ( null !== $logic_error ) {
			return new \WP_Error( 'nsol_field_conditional', $logic_error, array( 'status' => 400 ) );
		}
		$field['conditional_logic'] = $logic;

		if ( $type->uses_layouts() ) {
			$layouts = $this->normalize_layouts( is_array( $raw['layouts'] ?? null ) ? $raw['layouts'] : array(), $depth, $counter, $keys );
			if ( is_wp_error( $layouts ) ) {
				return $layouts;
			}
			$field['layouts'] = $layouts;
		} elseif ( $type->has_sub_fields() ) {
			$sub = $this->normalize_fields( is_array( $raw['sub_fields'] ?? null ) ? $raw['sub_fields'] : array(), $depth + 1, $counter, $keys );
			if ( is_wp_error( $sub ) ) {
				return $sub;
			}
			$field['sub_fields'] = $sub;
		}

		return $type->finalize( $field );
	}

	/**
	 * Sanitise a space separated list of CSS classes.
	 *
	 * @param mixed $raw Raw value.
	 */
	private function classes( $raw ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( (string) $raw ) ) ?: array() ) );
		return implode( ' ', $classes );
	}

	/**
	 * @param mixed    $value   Candidate.
	 * @param string[] $allowed Allowed values.
	 * @param string   $default Fallback.
	 */
	private function one_of( $value, array $allowed, string $default ): string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $default;
	}
}
