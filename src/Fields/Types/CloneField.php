<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\MetaKeyResolver;

defined( 'ABSPATH' ) || exit;

/**
 * Reuses other fields or whole field groups. A clone is a definition only: when field groups are loaded for the
 * edit screen and the value API it is replaced by copies of the selected fields (see CloneResolver), so by the time a
 * value is read, written or rendered there is no clone left and nothing is stored for the clone itself.
 */
final class CloneField extends AbstractField {

	public function type(): string {
		return 'clone';
	}

	public function label(): string {
		return __( 'Clone', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-page';
	}

	public function category(): string {
		return 'layout';
	}

	public function stores_value(): bool {
		return false;
	}

	public function show_label(): bool {
		return false;
	}

	public function supports( string $feature ): bool {
		return false;
	}

	public function settings_schema(): array {
		return array(
			array( 'name' => 'clone', 'label' => __( 'Fields or groups to clone', 'nsol-custom-fields' ), 'kind' => 'multiselect', 'default' => array(), 'choices' => $this->choices(), 'instructions' => __( 'Choose whole field groups, or individual fields.', 'nsol-custom-fields' ) ),
			array(
				'name'    => 'display',
				'label'   => __( 'Display', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'seamless',
				'choices' => array(
					'seamless' => __( 'Seamless: the cloned fields appear in place of this field', 'nsol-custom-fields' ),
					'group'    => __( 'Group: the cloned fields are displayed as a group', 'nsol-custom-fields' ),
				),
			),
			array(
				'name'    => 'layout',
				'label'   => __( 'Layout (group display)', 'nsol-custom-fields' ),
				'kind'    => 'select',
				'default' => 'block',
				'choices' => array(
					'block' => __( 'Block', 'nsol-custom-fields' ),
					'table' => __( 'Table', 'nsol-custom-fields' ),
					'row'   => __( 'Row', 'nsol-custom-fields' ),
				),
			),
			array( 'name' => 'prefix_name', 'label' => __( 'Prefix cloned field names with this field\'s name (seamless)', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
			array( 'name' => 'prefix_label', 'label' => __( 'Prefix cloned field labels with this field\'s label', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	/**
	 * Groups and their top level fields that can be cloned.
	 *
	 * @return array<string,string>
	 */
	private function choices(): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$out = array();
		foreach ( ( new FieldGroupRepository() )->all() as $group ) {
			/* translators: %s: field group title */
			$out[ $group['key'] ] = sprintf( __( 'Group: %s', 'nsol-custom-fields' ), $group['title'] );
			foreach ( $group['fields'] as $field ) {
				$out[ $field['key'] ] = $group['title'] . ': ' . $field['label'];
			}
		}
		return $out;
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		// Targets may refer to groups that are saved in the same import or registered in code, so any well formed key
		// is kept; unresolved targets are simply skipped when the clone is expanded.
		$keys = array();
		foreach ( is_array( $settings['clone'] ?? null ) ? $settings['clone'] : array() as $key ) {
			if ( is_string( $key ) && MetaKeyResolver::is_valid_key( $key ) && 0 !== strpos( $key, MetaKeyResolver::LAYOUT_KEY_PREFIX ) ) {
				$keys[] = $key;
			}
		}
		$out['clone'] = array_values( array_unique( $keys ) );
		return $out;
	}

	public function sanitize( $value, array $field ) {
		return '';
	}

	public function render( array $field, $value ): void {
		// Never reached for expanded clones; a clone whose targets are missing renders nothing.
	}
}
