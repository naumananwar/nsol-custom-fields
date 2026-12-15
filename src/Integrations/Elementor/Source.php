<?php
/**
 * What the Elementor dynamic tags read and how they turn it into text, URLs, images and galleries.
 *
 * Everything here is plain PHP over the field API, so it is tested without Elementor. The tag classes only translate
 * Elementor's settings into calls to this class and echo / return the result.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\Elementor;

use Nsol\CustomFields\Api\Output;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Content\OptionsPages;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\Support\Choices;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

final class Source {

	public const SOURCE_AUTO   = 'auto';
	public const SOURCE_AUTHOR = 'author';

	/** Prefix of a field setting that belongs to an options page. */
	public const OPTION_PREFIX = 'option:';

	public const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg', 'number', 'range', 'email', 'url', 'select', 'checkbox', 'radio', 'button_group', 'true_false', 'date_picker', 'date_time_picker', 'time_picker', 'color_picker', 'google_map', 'oembed', 'message', 'link', 'page_link', 'post_object', 'relationship', 'taxonomy', 'user' );
	public const NUMBER_TYPES = array( 'number', 'range' );
	public const COLOR_TYPES  = array( 'color_picker' );
	public const URL_TYPES    = array( 'url', 'link', 'email', 'file', 'image', 'page_link', 'post_object', 'oembed' );
	public const IMAGE_TYPES  = array( 'image', 'gallery', 'file' );
	public const GALLERY_TYPES = array( 'gallery' );
	public const RELATION_TYPES = array( 'relationship', 'post_object', 'page_link' );
	public const USER_TYPES   = array( 'user' );
	public const TAXONOMY_TYPES = array( 'taxonomy' );
	public const REPEATER_TYPES = array( 'repeater', 'flexible_content', 'group' );

	/** User properties a tag may print: never an email address or anything private. */
	public const USER_PROPERTIES = array( 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_url' );

	/* ----------------------------------------------------------------------------------------- field list */

	/**
	 * The "field" select of a tag, in Elementor's grouped format: one group per field group (and per options page),
	 * holding the top level fields whose type the tag supports.
	 *
	 * @param string[] $types Supported field types.
	 * @return array<int,array{label:string,options:array<string,string>}>
	 */
	public static function field_options( array $types ): array {
		$registry = FieldTypeRegistry::instance();
		$options_by_group = self::options_page_groups();
		$out = array();
		foreach ( Registry::groups() as $group ) {
			$options = array();
			foreach ( $group['fields'] as $field ) {
				$type = $registry->get( $field['type'] );
				if ( null === $type || ! $type->stores_value() || ! in_array( $field['type'], $types, true ) ) {
					continue;
				}
				$prefix = isset( $options_by_group[ $group['key'] ] ) ? self::OPTION_PREFIX : '';
				$options[ $prefix . $field['key'] . ':' . $field['name'] ] = $field['label'] . ' (' . $field['name'] . ')';
			}
			if ( $options ) {
				$label = $group['title'] . ( isset( $options_by_group[ $group['key'] ] ) ? ' ' . __( '(options page)', 'nsol-custom-fields' ) : '' );
				$out[] = array( 'label' => $label, 'options' => $options );
			}
		}
		return $out;
	}

	/**
	 * Keys of the groups that apply to at least one options page.
	 *
	 * @return array<string,true>
	 */
	private static function options_page_groups(): array {
		$keys = array();
		foreach ( array_keys( OptionsPages::definitions() ) as $slug ) {
			foreach ( Registry::groups_for_context( array( 'screen' => 'options_page', 'options_page' => $slug ) ) as $group ) {
				$keys[ $group['key'] ] = true;
			}
		}
		return $keys;
	}

	/**
	 * Split a "field" setting: `[option:]field_key:field_name`.
	 *
	 * @return array{key:string,name:string,option:bool}
	 */
	public static function parse_setting( string $setting ): array {
		$option = 0 === strpos( $setting, self::OPTION_PREFIX );
		if ( $option ) {
			$setting = substr( $setting, strlen( self::OPTION_PREFIX ) );
		}
		$parts = explode( ':', $setting, 2 );
		return array( 'key' => $parts[0], 'name' => $parts[1] ?? '', 'option' => $option );
	}

	/* ----------------------------------------------------------------------------------------- reading */

	/**
	 * The object a tag reads from.
	 *
	 * @param array<string,mixed> $env Facts about the page: post_id, post_author, term_id, author_id.
	 */
	public static function ref_for( string $source, bool $option, array $env ): ?ObjectRef {
		if ( $option ) {
			return new ObjectRef( ObjectRef::OPTION );
		}
		if ( self::SOURCE_AUTHOR === $source ) {
			$author = (int) ( $env['post_author'] ?? $env['author_id'] ?? 0 );
			return $author > 0 ? new ObjectRef( ObjectRef::USER, $author ) : null;
		}
		if ( ! empty( $env['term_id'] ) ) {
			return new ObjectRef( ObjectRef::TERM, (int) $env['term_id'] );
		}
		if ( ! empty( $env['author_id'] ) && empty( $env['post_id'] ) ) {
			return new ObjectRef( ObjectRef::USER, (int) $env['author_id'] );
		}
		return ! empty( $env['post_id'] ) ? new ObjectRef( ObjectRef::POST, (int) $env['post_id'] ) : null;
	}

	/**
	 * Facts about the page being rendered (the post in the loop, the archive's term or author).
	 *
	 * @return array<string,mixed>
	 */
	public static function current_env(): array {
		$env = array();
		if ( ( function_exists( 'is_tax' ) && ( is_tax() || is_category() || is_tag() ) ) ) {
			$env['term_id'] = (int) get_queried_object_id();
		} elseif ( function_exists( 'is_author' ) && is_author() ) {
			$env['author_id'] = (int) get_queried_object_id();
		}
		$post_id = (int) get_the_ID();
		if ( $post_id > 0 ) {
			$env['post_id']     = $post_id;
			$env['post_author'] = (int) get_post_field( 'post_author', $post_id );
		}
		return $env;
	}

	/**
	 * Read the field a tag points at.
	 *
	 * @param array<string,mixed> $settings Tag settings: key, source.
	 * @return array{field:array,value:mixed,ref:ObjectRef}|null Null when the field or the object is unknown.
	 */
	public static function read( array $settings, ?array $env = null ): ?array {
		$parsed = self::parse_setting( (string) ( $settings['key'] ?? '' ) );
		$field  = '' !== $parsed['key'] ? Registry::field_by_key( $parsed['key'] ) : null;
		if ( null === $field && '' !== $parsed['name'] ) {
			$field = Registry::field_by_name( $parsed['name'] );
		}
		if ( null === $field ) {
			return null;
		}
		$ref = self::ref_for( (string) ( $settings['source'] ?? self::SOURCE_AUTO ), $parsed['option'], $env ?? self::current_env() );
		if ( null === $ref ) {
			return null;
		}
		return array( 'field' => $field, 'value' => Values::get( $field['name'], $ref ), 'ref' => $ref );
	}

	/* ----------------------------------------------------------------------------------------- converters */

	/**
	 * Escaped text for a value (what Elementor prints for a text tag).
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param mixed               $value Formatted value.
	 */
	public static function text( array $field, $value ): string {
		switch ( $field['type'] ) {
			case 'select':
			case 'radio':
			case 'checkbox':
			case 'button_group':
				return Output::to_html( self::labels( $field, $value ), (string) $field['type'] );
			case 'true_false':
				return esc_html( $value ? __( 'Yes', 'nsol-custom-fields' ) : __( 'No', 'nsol-custom-fields' ) );
			case 'google_map':
				return is_array( $value ) ? esc_html( (string) ( $value['address'] ?? '' ) ) : '';
			case 'link':
				return is_array( $value ) ? esc_html( (string) ( '' !== ( $value['title'] ?? '' ) ? $value['title'] : ( $value['url'] ?? '' ) ) ) : esc_html( (string) $value );
			case 'relationship':
			case 'post_object':
				return self::related( $value, false, ', ' );
			case 'taxonomy':
				return self::terms( $value, false, ', ' );
			case 'user':
				return self::user( $value, 'display_name' );
			default:
				return Output::to_html( $value, (string) $field['type'] );
		}
	}

	/**
	 * Replace stored choice values by their labels (when the field returns values).
	 *
	 * @param array<string,mixed> $field Field.
	 * @param mixed               $value Value.
	 * @return mixed
	 */
	private static function labels( array $field, $value ) {
		$choices = Choices::parse( (string) ( $field['choices'] ?? '' ) );
		$map     = static fn( $v ) => ( is_scalar( $v ) && isset( $choices[ (string) $v ] ) ) ? $choices[ (string) $v ] : $v;
		if ( is_array( $value ) ) {
			return array_map( static fn( $v ) => is_array( $v ) ? ( $v['label'] ?? $v['value'] ?? '' ) : $map( $v ), $value );
		}
		return $map( $value );
	}

	/**
	 * Related posts as text (titles) or as links, escaped.
	 *
	 * @param mixed $value Post object(s), ID(s) or URL(s).
	 */
	public static function related( $value, bool $links, string $separator ): string {
		$out = array();
		foreach ( is_array( $value ) ? $value : ( null === $value || '' === $value ? array() : array( $value ) ) as $item ) {
			$post = $item instanceof \WP_Post ? $item : ( is_numeric( $item ) ? get_post( (int) $item ) : null );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$title = esc_html( get_the_title( $post ) );
			$out[] = $links ? '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . $title . '</a>' : $title;
		}
		return implode( esc_html( $separator ), $out );
	}

	/**
	 * Terms as text (names) or links, escaped.
	 *
	 * @param mixed $value Term object(s) or ID(s).
	 */
	public static function terms( $value, bool $links, string $separator ): string {
		$out = array();
		foreach ( is_array( $value ) ? $value : ( null === $value || '' === $value ? array() : array( $value ) ) as $item ) {
			$term = $item instanceof \WP_Term ? $item : null;
			if ( null === $term ) {
				continue;
			}
			$name  = esc_html( $term->name );
			$link  = $links ? get_term_link( $term ) : '';
			$out[] = ( $links && ! is_wp_error( $link ) ) ? '<a href="' . esc_url( $link ) . '">' . $name . '</a>' : $name;
		}
		return implode( esc_html( $separator ), $out );
	}

	/**
	 * One public property of the chosen user(s), escaped. Only the properties in USER_PROPERTIES can be asked for.
	 *
	 * @param mixed $value User object(s), array(s) or ID(s).
	 */
	public static function user( $value, string $property ): string {
		if ( ! in_array( $property, self::USER_PROPERTIES, true ) ) {
			return '';
		}
		$out = array();
		foreach ( is_array( $value ) && ! isset( $value['ID'] ) ? $value : ( null === $value || '' === $value ? array() : array( $value ) ) as $item ) {
			$id   = $item instanceof \WP_User ? (int) $item->ID : ( is_array( $item ) ? (int) ( $item['ID'] ?? 0 ) : (int) $item );
			$user = $id > 0 ? get_userdata( $id ) : false;
			$text = $user ? (string) $user->get( $property ) : '';
			if ( '' !== $text ) {
				$out[] = esc_html( $text );
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * URL for a value, or "".
	 *
	 * @param array<string,mixed> $field Field.
	 * @param mixed               $value Formatted value.
	 */
	public static function url( array $field, $value ): string {
		$candidate = '';
		switch ( $field['type'] ) {
			case 'email':
				$candidate = is_string( $value ) && is_email( $value ) ? 'mailto:' . $value : '';
				break;
			case 'link':
			case 'file':
			case 'image':
				$candidate = is_array( $value ) ? (string) ( $value['url'] ?? '' ) : ( is_numeric( $value ) ? (string) wp_get_attachment_url( (int) $value ) : (string) $value );
				break;
			case 'post_object':
			case 'relationship':
				$first     = is_array( $value ) && isset( $value[0] ) ? $value[0] : $value;
				$post      = $first instanceof \WP_Post ? $first : ( is_numeric( $first ) ? get_post( (int) $first ) : null );
				$candidate = $post ? (string) get_permalink( $post ) : '';
				break;
			default:
				$candidate = is_array( $value ) ? (string) ( $value[0] ?? '' ) : ( is_scalar( $value ) ? (string) $value : '' );
		}
		return '' === $candidate ? '' : esc_url_raw( $candidate, array( 'http', 'https', 'mailto', 'tel' ) );
	}

	/**
	 * Image for an image tag: the image itself, the first of a gallery, or a file that is an image.
	 *
	 * @param array<string,mixed> $field Field.
	 * @param mixed               $value Formatted value.
	 * @return array{id:int,url:string}
	 */
	public static function image( array $field, $value ): array {
		$item = ( 'gallery' === $field['type'] && is_array( $value ) ) ? ( $value[0] ?? null ) : $value;
		$id   = is_array( $item ) ? (int) ( $item['ID'] ?? $item['id'] ?? 0 ) : ( is_numeric( $item ) ? (int) $item : 0 );
		$url  = is_array( $item ) ? (string) ( $item['url'] ?? '' ) : ( $id > 0 ? '' : ( is_string( $item ) ? $item : '' ) );
		if ( $id > 0 && '' === $url ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		if ( $id > 0 && ! wp_attachment_is_image( $id ) ) {
			return array( 'id' => 0, 'url' => '' );
		}
		return array( 'id' => $id, 'url' => '' === $url ? '' : esc_url_raw( $url, array( 'http', 'https' ) ) );
	}

	/**
	 * Images for a gallery tag.
	 *
	 * @param mixed $value Formatted gallery value.
	 * @return array<int,array{id:int,url:string}>
	 */
	public static function gallery( $value ): array {
		$out = array();
		foreach ( is_array( $value ) && ! isset( $value['ID'] ) ? $value : array() as $item ) {
			$image = self::image( array( 'type' => 'image' ), $item );
			if ( $image['id'] > 0 || '' !== $image['url'] ) {
				$out[] = $image;
			}
		}
		return $out;
	}

	/**
	 * Number for a number tag ("" when the value is not numeric).
	 *
	 * @param mixed $value Value.
	 * @return int|float|string
	 */
	public static function number( $value ) {
		return is_numeric( $value ) ? $value + 0 : '';
	}

	/**
	 * A colour, or "" when it is not a valid hex colour.
	 *
	 * @param mixed $value Value.
	 */
	public static function color( $value ): string {
		return is_string( $value ) ? (string) sanitize_hex_color( $value ) : '';
	}

	/**
	 * Escaped text of a sub field of a repeater / flexible / group value.
	 *
	 * @param array<string,mixed> $field  Container field.
	 * @param mixed               $value  Formatted container value.
	 * @param string              $sub    Sub field name ("" with output "count").
	 * @param int                 $row    1-based row (ignored for groups).
	 * @param string              $output "value" or "count".
	 */
	public static function repeater( array $field, $value, string $sub, int $row, string $output ): string {
		if ( 'count' === $output ) {
			return 'group' === $field['type'] ? '' : (string) ( is_array( $value ) ? count( $value ) : 0 );
		}
		$cell = 'group' === $field['type'] ? $value : ( is_array( $value ) ? array_values( $value )[ max( 1, $row ) - 1 ] ?? null : null );
		if ( ! is_array( $cell ) || ! array_key_exists( $sub, $cell ) ) {
			return '';
		}
		$def = self::sub_definition( $field, $cell, $sub );
		return null === $def ? Output::to_html( $cell[ $sub ] ) : self::text( $def, $cell[ $sub ] );
	}

	/**
	 * Definition of a sub field (looking in the layout of a flexible content row).
	 *
	 * @param array<string,mixed> $field Container.
	 * @param array<string,mixed> $cell  The row.
	 * @return array<string,mixed>|null
	 */
	private static function sub_definition( array $field, array $cell, string $sub ): ?array {
		$subs = $field['sub_fields'] ?? array();
		foreach ( $field['layouts'] ?? array() as $layout ) {
			if ( ( $layout['name'] ?? null ) === ( $cell['acf_fc_layout'] ?? null ) ) {
				$subs = $layout['sub_fields'] ?? array();
			}
		}
		foreach ( $subs as $def ) {
			if ( ( $def['name'] ?? null ) === $sub ) {
				return $def;
			}
		}
		return null;
	}
}
