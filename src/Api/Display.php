<?php
/**
 * Front end HTML for field values (used by the WooCommerce product page output and `nsol_get_group_html()`).
 *
 * Every value is escaped for the place it lands in: text with esc_html(), URLs with esc_url(), editor content with
 * wp_kses_post(). Nothing here trusts a stored value.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Api;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class Display {

	/** Containers nested deeper than this print nothing (keeps output and recursion bounded). */
	private const MAX_DEPTH = 3;

	/**
	 * HTML for a group's fields as a definition list. Fields without a value are left out; "" when nothing is left.
	 *
	 * @param array<string,mixed> $group Field group.
	 */
	public static function group_html( array $group, ObjectRef $ref ): string {
		$types = FieldTypeRegistry::instance();
		$items = '';
		foreach ( $group['fields'] as $field ) {
			$type = $types->get( $field['type'] );
			if ( null === $type || ! $type->stores_value() || 'password' === $field['type'] ) {
				continue;
			}
			$html = self::field_html( $field, Values::get( $field['name'], $ref ) );
			if ( '' === $html ) {
				continue;
			}
			$items .= '<dt class="nsol-field-label">' . esc_html( $field['label'] ) . '</dt><dd class="nsol-field-value nsol-field--' . esc_attr( $field['type'] ) . '">' . $html . '</dd>';
		}
		if ( '' === $items ) {
			return '';
		}
		/**
		 * Filter the HTML of one field group on the front end.
		 *
		 * @param string              $html  Definition list.
		 * @param array<string,mixed> $group Field group.
		 * @param ObjectRef           $ref   Object the values belong to.
		 */
		return (string) apply_filters( 'nsol/group_html', '<dl class="nsol-fields nsol-group-' . esc_attr( $group['key'] ) . '">' . $items . '</dl>', $group, $ref );
	}

	/**
	 * HTML for one formatted value.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param mixed               $value Value as returned by Values::get() (formatted).
	 */
	public static function field_html( array $field, $value, int $depth = 0 ): string {
		$html = self::build( $field, $value, $depth );
		/**
		 * Filter the HTML of one field value on the front end.
		 *
		 * @param string              $html  Escaped HTML.
		 * @param array<string,mixed> $field Field definition.
		 * @param mixed               $value Formatted value.
		 */
		return (string) apply_filters( 'nsol/field_html', $html, $field, $value );
	}

	/**
	 * @param array<string,mixed> $field Field.
	 * @param mixed               $value Value.
	 */
	private static function build( array $field, $value, int $depth ): string {
		if ( null === $value || '' === $value || array() === $value ) {
			return '';
		}
		switch ( $field['type'] ) {
			case 'true_false':
				return esc_html( $value ? __( 'Yes', 'nsol-custom-fields' ) : __( 'No', 'nsol-custom-fields' ) );

			case 'image':
				return self::image( $value );

			case 'gallery':
				$out = '';
				foreach ( is_array( $value ) && isset( $value[0] ) ? $value : array() as $image ) {
					$out .= self::image( $image );
				}
				return '' === $out ? '' : '<span class="nsol-gallery">' . $out . '</span>';

			case 'file':
				return self::file( $value );

			case 'url':
			case 'page_link':
				return self::links( is_array( $value ) ? $value : array( $value ) );

			case 'email':
				return is_string( $value ) && is_email( $value ) ? '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( $value ) . '</a>' : '';

			case 'link':
				return self::link( $value );

			case 'relationship':
			case 'post_object':
				$out = array();
				foreach ( is_array( $value ) && ! isset( $value['ID'] ) ? $value : array( $value ) as $post ) {
					$post = is_numeric( $post ) ? get_post( (int) $post ) : $post;
					if ( $post instanceof \WP_Post ) {
						$out[] = '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
					}
				}
				return implode( ', ', $out );

			case 'taxonomy':
				$out = array();
				foreach ( is_array( $value ) ? $value : array( $value ) as $term ) {
					if ( $term instanceof \WP_Term ) {
						$link  = get_term_link( $term );
						$out[] = is_wp_error( $link ) ? esc_html( $term->name ) : '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>';
					}
				}
				return implode( ', ', $out );

			case 'user':
				$out = array();
				foreach ( is_array( $value ) && ! isset( $value['ID'] ) ? $value : array( $value ) as $user ) {
					$name = $user instanceof \WP_User ? $user->display_name : ( is_array( $user ) ? (string) ( $user['display_name'] ?? '' ) : '' );
					if ( '' !== $name ) {
						$out[] = esc_html( $name );
					}
				}
				return implode( ', ', $out );

			case 'google_map':
				return is_array( $value ) && isset( $value['address'] ) ? esc_html( (string) $value['address'] ) : '';

			case 'color_picker':
				$color = is_string( $value ) ? sanitize_hex_color( $value ) : null;
				return $color ? '<span class="nsol-swatch" style="background:' . esc_attr( $color ) . '"></span> ' . esc_html( $color ) : esc_html( is_scalar( $value ) ? (string) $value : '' );

			case 'repeater':
				return self::table( $field, $value, $depth );

			case 'flexible_content':
				return self::layouts( $field, $value, $depth );

			case 'group':
				return self::group_rows( $field['sub_fields'] ?? array(), is_array( $value ) ? $value : array(), $depth );

			default:
				return Output::to_html( $value, (string) $field['type'] );
		}
	}

	/** @param mixed $image Image array or ID. */
	private static function image( $image ): string {
		$id = is_array( $image ) ? (int) ( $image['ID'] ?? $image['id'] ?? 0 ) : ( is_numeric( $image ) ? (int) $image : 0 );
		if ( $id > 0 ) {
			return wp_get_attachment_image( $id, 'medium' );
		}
		$url = is_array( $image ) ? (string) ( $image['url'] ?? '' ) : ( is_string( $image ) ? $image : '' );
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" loading="lazy" />' : '';
	}

	/** @param mixed $file File array, URL or ID. */
	private static function file( $file ): string {
		$url   = is_array( $file ) ? (string) ( $file['url'] ?? '' ) : ( is_numeric( $file ) ? (string) wp_get_attachment_url( (int) $file ) : (string) $file );
		$title = is_array( $file ) ? (string) ( $file['title'] ?? '' ) : '';
		if ( '' === $url ) {
			return '';
		}
		return '<a href="' . esc_url( $url ) . '" download>' . esc_html( '' !== $title ? $title : wp_basename( $url ) ) . '</a>';
	}

	/** @param mixed $link Link array (url, title, target). */
	private static function link( $link ): string {
		if ( ! is_array( $link ) || empty( $link['url'] ) ) {
			return '';
		}
		$target = isset( $link['target'] ) && '_blank' === $link['target'];
		return '<a href="' . esc_url( (string) $link['url'] ) . '"' . ( $target ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( (string) ( '' !== ( $link['title'] ?? '' ) ? $link['title'] : $link['url'] ) ) . '</a>';
	}

	/** @param array<int,mixed> $urls URLs. */
	private static function links( array $urls ): string {
		$out = array();
		foreach ( $urls as $url ) {
			if ( is_string( $url ) && '' !== esc_url( $url ) ) {
				$out[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>';
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * @param array<string,mixed> $field Repeater.
	 * @param mixed               $rows  Rows.
	 */
	private static function table( array $field, $rows, int $depth ): string {
		if ( $depth >= self::MAX_DEPTH || ! is_array( $rows ) ) {
			return '';
		}
		$types = FieldTypeRegistry::instance();
		$subs  = array_values( array_filter( $field['sub_fields'] ?? array(), static fn( $s ) => ( $types->get( $s['type'] )?->stores_value() ?? false ) && 'password' !== $s['type'] ) );
		if ( ! $subs ) {
			return '';
		}
		$head = '';
		foreach ( $subs as $sub ) {
			$head .= '<th scope="col">' . esc_html( $sub['label'] ) . '</th>';
		}
		$body = '';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cells = '';
			$any   = false;
			foreach ( $subs as $sub ) {
				$html   = self::field_html( $sub, $row[ $sub['name'] ] ?? null, $depth + 1 );
				$any    = $any || '' !== $html;
				$cells .= '<td>' . $html . '</td>';
			}
			if ( $any ) {
				$body .= '<tr>' . $cells . '</tr>';
			}
		}
		return '' === $body ? '' : '<table class="nsol-table"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>';
	}

	/**
	 * @param array<string,mixed> $field Flexible content field.
	 * @param mixed               $rows  Rows.
	 */
	private static function layouts( array $field, $rows, int $depth ): string {
		if ( $depth >= self::MAX_DEPTH || ! is_array( $rows ) ) {
			return '';
		}
		$out = '';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( $field['layouts'] ?? array() as $layout ) {
				if ( ( $layout['name'] ?? null ) === ( $row[ RowLoop::LAYOUT_KEY ] ?? null ) ) {
					$inner = self::group_rows( $layout['sub_fields'] ?? array(), $row, $depth );
					$out  .= '' === $inner ? '' : '<div class="nsol-layout nsol-layout--' . esc_attr( $layout['name'] ) . '">' . $inner . '</div>';
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $subs  Sub fields.
	 * @param array<string,mixed>            $row   Values keyed by name.
	 */
	private static function group_rows( array $subs, array $row, int $depth ): string {
		if ( $depth >= self::MAX_DEPTH ) {
			return '';
		}
		$types = FieldTypeRegistry::instance();
		$out   = '';
		foreach ( $subs as $sub ) {
			if ( ! ( $types->get( $sub['type'] )?->stores_value() ?? false ) || 'password' === $sub['type'] ) {
				continue;
			}
			$html = self::field_html( $sub, $row[ $sub['name'] ] ?? null, $depth + 1 );
			if ( '' !== $html ) {
				$out .= '<dt>' . esc_html( $sub['label'] ) . '</dt><dd>' . $html . '</dd>';
			}
		}
		return '' === $out ? '' : '<dl>' . $out . '</dl>';
	}
}
