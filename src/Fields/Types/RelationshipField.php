<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\PostSelectBase;

defined( 'ABSPATH' ) || exit;

/**
 * An ordered list of posts with min/max limits.
 */
final class RelationshipField extends PostSelectBase {

	public function type(): string {
		return 'relationship';
	}

	public function label(): string {
		return __( 'Relationship', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-randomize';
	}

	public function category(): string {
		return 'relational';
	}

	protected function is_multiple( array $field ): bool {
		return true;
	}

	protected function return_choices(): array {
		return array(
			'object' => __( 'Post objects', 'nsol-custom-fields' ),
			'id'     => __( 'Post IDs', 'nsol-custom-fields' ),
		);
	}

	protected function extra_settings(): array {
		return array(
			array( 'name' => 'min', 'label' => __( 'Minimum posts', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
			array( 'name' => 'max', 'label' => __( 'Maximum posts', 'nsol-custom-fields' ), 'kind' => 'number', 'default' => '', 'min' => 0 ),
		);
	}

	public function sanitize_settings( array $settings ): array {
		$out = parent::sanitize_settings( $settings );
		if ( '' !== $out['min'] && '' !== $out['max'] && $out['max'] > 0 && $out['min'] > $out['max'] ) {
			list( $out['min'], $out['max'] ) = array( $out['max'], $out['min'] );
		}
		return $out;
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( $this->ids( $value ) as $id ) {
			$post = get_post( $id );
			if ( $post && 'trash' !== $post->post_status ) {
				$out[] = 'id' === ( $field['return_format'] ?? 'object' ) ? $id : $post;
			}
		}
		return $out;
	}
}
