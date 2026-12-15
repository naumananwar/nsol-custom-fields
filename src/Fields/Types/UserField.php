<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\Support\PickerRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Picks users (stored as IDs), optionally restricted to roles. Email addresses and login names are never
 * part of the returned data.
 */
final class UserField extends AbstractField {

	public function type(): string {
		return 'user';
	}

	public function label(): string {
		return __( 'User', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-users';
	}

	public function category(): string {
		return 'relational';
	}

	public function assets(): array {
		return array( 'picker' );
	}

	public function supports( string $feature ): bool {
		return ! in_array( $feature, array( 'placeholder', 'default_value' ), true );
	}

	public function settings_schema(): array {
		$roles = array();
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $slug => $name ) {
				$roles[ $slug ] = translate_user_role( $name );
			}
		}
		return array(
			array( 'name' => 'role', 'label' => __( 'Filter by role', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'default' => array(), 'choices' => $roles, 'instructions' => __( 'Leave empty to allow all roles.', 'nsol-custom-fields' ) ),
			array( 'name' => 'multiple', 'label' => __( 'Select multiple values', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array(
				'name'    => 'return_format',
				'label'   => __( 'Return value', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'array',
				'choices' => array(
					'array'  => __( 'User array', 'nsol-custom-fields' ),
					'object' => __( 'User object', 'nsol-custom-fields' ),
					'id'     => __( 'User ID', 'nsol-custom-fields' ),
				),
			),
		);
	}

	private function is_multiple( array $field ): bool {
		return ! empty( $field['multiple'] );
	}

	/**
	 * @param mixed $value Stored value.
	 * @return int[]
	 */
	private function ids( $value ): array {
		$items = is_array( $value ) ? $value : ( '' === $value || null === $value ? array() : array( $value ) );
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && ctype_digit( trim( (string) $item ) ) && (int) $item > 0 ) {
				$out[] = (int) $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function is_empty( $value ): bool {
		return array() === $this->ids( $value );
	}

	public function sanitize( $value, array $field ) {
		$ids = $this->ids( $value );
		return $this->is_multiple( $field ) ? $ids : ( $ids[0] ?? '' );
	}

	public function validate( $value, array $field ) {
		$base = parent::validate( $value, $field );
		if ( true !== $base ) {
			return $base;
		}
		$roles = is_array( $field['role'] ?? null ) ? $field['role'] : array();
		foreach ( $this->ids( $value ) as $id ) {
			$user = get_userdata( $id );
			if ( ! $user || ( $roles && ! array_intersect( $roles, (array) $user->roles ) ) ) {
				/* translators: 1: field label, 2: user ID */
				return sprintf( __( '%1$s: user %2$d is not available.', 'nsol-custom-fields' ), $field['label'], $id );
			}
		}
		return true;
	}

	public function render( array $field, $value ): void {
		$items = array();
		foreach ( $this->ids( $value ) as $id ) {
			$user = get_userdata( $id );
			if ( $user ) {
				$items[] = array( 'id' => $id, 'label' => $user->display_name );
			}
		}
		PickerRenderer::render(
			array(
				'id'          => $field['_input_id'],
				'name'        => $field['_input_name'],
				'multiple'    => $this->is_multiple( $field ),
				'items'       => $items,
				'source'      => 'rest',
				'field'       => $field['key'],
				'sortable'    => $this->is_multiple( $field ),
				'placeholder' => __( 'Search users…', 'nsol-custom-fields' ),
			)
		);
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( $this->ids( $value ) as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}
			switch ( $field['return_format'] ?? 'array' ) {
				case 'id':
					$out[] = $id;
					break;
				case 'object':
					$out[] = $user;
					break;
				default:
					$out[] = array(
						'ID'            => (int) $user->ID,
						'display_name'  => $user->display_name,
						'user_nicename' => $user->user_nicename,
						'user_url'      => $user->user_url,
						'first_name'    => (string) $user->first_name,
						'last_name'     => (string) $user->last_name,
					);
			}
		}
		return $this->is_multiple( $field ) ? $out : ( $out[0] ?? null );
	}
}
