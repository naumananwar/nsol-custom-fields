<?php
/**
 * Location rule: Block.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class BlockRule extends AbstractRule {
	public function param(): string {
		return 'block';
	}
	public function screens(): array {
		return array( 'block' );
	}
	public function label(): string {
		return __( 'Block', 'nsol-custom-fields' );
	}
	public function group(): string {
		return __( 'Block', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		if ( 'all' === $value ) {
			return ! empty( $context['block'] );
		}
		return self::loose_in( $context['block'] ?? null, $value );
	}
	public function choices(): array {
		$out  = array( array( 'value' => 'all', 'label' => __( 'All blocks', 'nsol-custom-fields' ) ) );
		$repo = new \Nsol\CustomFields\Content\DefinitionRepository( \Nsol\CustomFields\Content\KindRegistry::blocks() );
		foreach ( $repo->active() as $def ) {
			$out[] = array( 'value' => \Nsol\CustomFields\Content\Kinds\BlockKind::full_name( $def ), 'label' => $def['title'] . ' (' . \Nsol\CustomFields\Content\Kinds\BlockKind::full_name( $def ) . ')' );
		}
		return $out;
	}
}
