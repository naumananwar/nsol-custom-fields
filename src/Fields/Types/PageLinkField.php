<?php
namespace Nsol\CustomFields\Fields\Types;

use Nsol\CustomFields\Fields\PostSelectBase;

defined( 'ABSPATH' ) || exit;

/**
 * Picks pages/posts; returns permalinks (or IDs).
 */
final class PageLinkField extends PostSelectBase {

	public function type(): string {
		return 'page_link';
	}

	public function label(): string {
		return __( 'Page Link', 'nsol-custom-fields' );
	}

	public function icon(): string {
		return 'dashicons-admin-page';
	}

	public function category(): string {
		return 'relational';
	}

	protected function default_post_types(): array {
		return array( 'page' );
	}

	protected function is_multiple( array $field ): bool {
		return ! empty( $field['multiple'] );
	}

	protected function return_choices(): array {
		return array(
			'url' => __( 'Permalink', 'nsol-custom-fields' ),
			'id'  => __( 'Post ID', 'nsol-custom-fields' ),
		);
	}

	protected function extra_settings(): array {
		return array(
			array( 'name' => 'multiple', 'label' => __( 'Select multiple values', 'nsol-custom-fields' ), 'kind' => 'checkbox', 'default' => false ),
		);
	}

	public function format( $value, array $field ) {
		$out = array();
		foreach ( $this->ids( $value ) as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$out[] = 'id' === ( $field['return_format'] ?? 'url' ) ? $id : (string) get_permalink( $post );
		}
		if ( $this->is_multiple( $field ) ) {
			return $out;
		}
		return $out[0] ?? ( 'id' === ( $field['return_format'] ?? 'url' ) ? null : '' );
	}
}
