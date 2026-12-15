<?php
/**
 * Rendering and input helpers shared by every non-post screen.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\FieldValueIO;
use Nsol\CustomFields\Storage\ObjectRef;

defined( 'ABSPATH' ) || exit;

final class ScreenSupport {

	public const INPUT = 'nsol_cf';

	/**
	 * Echo field groups for an object: a heading and the fields of each group.
	 *
	 * @param array<int,array<string,mixed>> $groups     Groups matching the screen.
	 * @param ObjectRef                      $ref        Object whose values are shown.
	 * @param array<string,string>           $errors     Field key => message from the previous save.
	 * @param string                         $input_name Input name prefix.
	 * @param bool                           $headings   Show each group's title.
	 * @param bool                           $nested     Render for a container created in the browser (editors are created by script).
	 */
	public static function render_groups( array $groups, ObjectRef $ref, array $errors = array(), string $input_name = self::INPUT, bool $headings = true, bool $nested = false ): void {
		foreach ( $groups as $group ) {
			echo '<div class="nsol-cf-screen-group">';
			if ( $headings ) {
				echo '<h2>' . esc_html( $group['title'] ) . '</h2>';
			}
			if ( '' !== $group['description'] ) {
				echo '<p class="description">' . esc_html( $group['description'] ) . '</p>';
			}
			printf( '<div class="nsol-cf-fields nsol-cf-labels-%s">', esc_attr( $group['label_placement'] ) );
			FieldRenderer::render_fields(
				$group['fields'],
				self::values_for( $group['fields'], $ref ),
				array(
					'name'                  => $input_name,
					'label_placement'       => $group['label_placement'],
					'instruction_placement' => $group['instruction_placement'],
					'errors'                => $errors,
					'nested'                => $nested,
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * Current values of storing fields, keyed by field key (defaults where nothing is stored).
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<string,mixed>
	 */
	public static function values_for( array $fields, ObjectRef $ref ): array {
		$types  = FieldTypeRegistry::instance();
		$values = array();
		foreach ( $fields as $field ) {
			$type = $types->get( $field['type'] );
			if ( null !== $type && $type->stores_value() ) {
				$stored                  = FieldValueIO::read( $ref, $field );
				$values[ $field['key'] ] = null === $stored ? $type->default_value( $field ) : $stored;
			}
		}
		return $values;
	}

	/**
	 * Submitted field input (unslashed) from the standard request key.
	 *
	 * @param string $key POST key holding the input.
	 * @return array<string,mixed>
	 */
	public static function posted_input( string $key = self::INPUT ): array {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- callers verify their nonce first; every value is sanitised by its field type.
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
	}

	/**
	 * Verify a posted nonce.
	 */
	public static function nonce_ok( string $field, string $action ): bool {
		$nonce = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- this is the verification.
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $action );
	}
}
