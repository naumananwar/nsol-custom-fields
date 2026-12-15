<?php
/**
 * Location rule: PostIdRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PostIdRule extends AbstractRule {
	public function param(): string {
		return 'post_id';
	}
	public function screens(): array {
		return array( 'post', 'block' );
	}
	public function label(): string {
		return __( 'Post ID', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['post_id'] ?? null, $value );
	}
	public function choices(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$out[] = array( 'value' => (string) $post->ID, 'label' => ( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'nsol-custom-fields' ) ) . ' (#' . $post->ID . ', ' . $post->post_type . ')' );
		}
		return $out;
	}
}
