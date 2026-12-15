<?php
/**
 * Location rule: Comment.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class CommentRule extends AbstractRule {
	public function param(): string {
		return 'comment';
	}
	public function screens(): array {
		return array( 'comment' );
	}
	public function label(): string {
		return __( 'Comment', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Comment', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['comment_type'] );
		}
		return self::loose_in( $context['comment_type'] ?? null, $value );
	}
	public function choices(): array {
		return array(
			array( 'value' => 'all', 'label' => __( 'All comments', 'nsol-custom-fields' ) ),
			array( 'value' => 'comment', 'label' => __( 'Comments', 'nsol-custom-fields' ) ),
			array( 'value' => 'pingback', 'label' => __( 'Pingbacks', 'nsol-custom-fields' ) ),
			array( 'value' => 'trackback', 'label' => __( 'Trackbacks', 'nsol-custom-fields' ) ),
		);
	}
}
