<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\PostSelectBase;

defined( 'ABSPATH' ) || exit;

final class PostObjectField extends PostSelectBase {

	public function type(): string {
		return 'post_object';
	}

	public function label(): string {
		return __( 'Post Object', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-post';
	}

	public function category(): string {
		return 'relational';
	}

	protected function is_multiple( array $field ): bool {
		return ! empty( $field['multiple'] );
	}

	protected function return_choices(): array {
		return array(
			'object' => __( 'Post object', 'nsol-custom-fields' ),
			'id'     => __( 'Post ID', 'nsol-custom-fields' ),
		);
	}

	protected function extra_settings(): array {
		return array(
			array( 'name' => 'multiple', 'label' => __( 'Select multiple values', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function format( $value, array $field ) {
		$ids = $this->ids( $value );
		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$out[] = 'id' === ( $field['return_format'] ?? 'object' ) ? $id : $post;
		}
		return $this->is_multiple( $field ) ? $out : ( $out[0] ?? null );
	}
}
