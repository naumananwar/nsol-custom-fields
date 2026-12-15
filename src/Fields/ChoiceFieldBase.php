<?php
/**
 * Base for fields whose value is one or more of a fixed list of choices.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Support\Choices;

defined( 'ABSPATH' ) || exit;

abstract class ChoiceFieldBase extends AbstractField {

	/** Whether the field can hold several values. */
	abstract protected function is_multiple( array $field ): bool;

	/** Settings specific to the subclass (layout, ui, allow_null ...). @return array<int,array<string,mixed>> */
	protected function extra_settings(): array {
		return array();
	}

	public function supports( string $feature ): bool {
		return 'placeholder' !== $feature;
	}

	public function settings_schema(): array {
		return array_merge(
			array(
				array(
					'name'         => 'choices',
					'label'        => __( 'Choices', 'nsol-custom-fields' ),
					'kind'         => 'textarea',
					'default'      => '',
					'instructions' => __( 'One choice per line. Use "value : Label" to set the value and the label separately.', 'nsol-custom-fields' ),
				),
			),
			$this->extra_settings(),
			array(
				array(
					'name'    => 'return_format',
					'label'   => __( 'Return value', 'nsol-custom-fields' ),
					'kind'    => 'select',
					'default' => 'value',
					'choices' => array(
						'value' => __( 'Value', 'nsol-custom-fields' ),
						'label' => __( 'Label', 'nsol-custom-fields' ),
						'array' => __( 'Both (array)', 'nsol-custom-fields' ),
					),
				),
			)
		);
	}

	/**
	 * Parsed choices of a field.
	 *
	 * @param array<string,mixed> $field Field.
	 * @return array<string,string>
	 */
	protected function choices( array $field ): array {
		return Choices::parse( (string) ( $field['choices'] ?? '' ) );
	}

	public function default_value( array $field ) {
		$text = (string) ( $field['default_value'] ?? '' );
		if ( '' === $text ) {
			return null;
		}
		return $this->is_multiple( $field ) ? Choices::split_values( $text ) : trim( $text );
	}

	/**
	 * Selected values as a list of strings, whatever the stored shape.
	 *
	 * @param mixed               $value Stored value.
	 * @param array<string,mixed> $field Field.
	 * @return string[]
	 */
	protected function selected( $value, array $field ): array {
		if ( is_string( $value ) && $this->is_multiple( $field ) && false !== strpos( $value, "\n" ) ) {
			return Choices::split_values( $value );
		}
		return Choices::to_list( $value );
	}

	public function is_empty( $value ): bool {
		return array() === Choices::to_list( $value );
	}

	public function sanitize( $value, array $field ) {
		$list = array();
		foreach ( Choices::to_list( $value ) as $item ) {
			$list[] = sanitize_text_field( $item );
		}
		$list = array_values( array_unique( array_filter( $list, static fn( $v ) => '' !== $v ) ) );
		if ( $this->is_multiple( $field ) ) {
			return $list;
		}
		return $list[0] ?? '';
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$choices = $this->choices( $field );
		if ( $choices ) {
			foreach ( Choices::to_list( $value ) as $item ) {
				if ( ! isset( $choices[ $item ] ) ) {
					/* translators: 1: field label, 2: submitted value */
					return sprintf( __( '%1$s: "%2$s" is not an available choice.', 'nsol-custom-fields' ), $field['label'], $item );
				}
			}
		}
		return true;
	}

	public function format( $value, array $field ) {
		$choices = $this->choices( $field );
		$one     = static function ( string $v ) use ( $choices, $field ) {
			$label = $choices[ $v ] ?? $v;
			switch ( $field['return_format'] ?? 'value' ) {
				case 'label':
					return $label;
				case 'array':
					return array( 'value' => $v, 'label' => $label );
				default:
					return $v;
			}
		};
		$list = Choices::to_list( $value );
		if ( $this->is_multiple( $field ) ) {
			return array_map( $one, $list );
		}
		return array() === $list ? '' : $one( $list[0] );
	}
}
