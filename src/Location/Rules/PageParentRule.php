<?php
/**
 * Location rule: PageParentRule.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Location\Rules;

use Nsol\CustomFields\Location\AbstractRule;

defined( 'ABSPATH' ) || exit;

final class PageParentRule extends AbstractRule {
	public function param(): string {
		return 'page_parent';
	}
	public function label(): string {
		return __( 'Page Parent', 'nsol-custom-fields' );
	}
	protected function context_has( string $value, array $context ): bool {
		return self::loose_in( $context['page_parent'] ?? null, $value );
	}
	public function choices(): array {
		$out = array();
		foreach ( get_pages( array( 'number' => 500, 'post_status' => array( 'publish', 'draft', 'private' ) ) ) as $page ) {
			$out[] = array( 'value' => (string) $page->ID, 'label' => $page->post_title . ' (#' . $page->ID . ')' );
		}
		return $out;
	}
}
