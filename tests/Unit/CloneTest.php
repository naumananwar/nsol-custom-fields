<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Storage\CloneGuard;
use Nsol\CustomFields\Storage\CloneResolver;
use Nsol\CustomFields\Storage\FieldTree;
use PHPUnit\Framework\TestCase;

final class CloneTest extends TestCase {

	private function f( string $key, string $name, string $type = 'text', array $extra = array() ): array {
		return array_merge( array( 'key' => $key, 'name' => $name, 'label' => ucfirst( $name ), 'type' => $type, 'conditional_logic' => array() ), $extra );
	}

	private function g( string $key, string $title, array $fields ): array {
		return array( 'key' => $key, 'title' => $title, 'fields' => $fields, 'active' => true );
	}

	private function clone_field( string $key, string $name, array $targets, array $extra = array() ): array {
		return $this->f( $key, $name, 'clone', array( 'clone' => $targets, 'display' => 'seamless', 'prefix_name' => false, 'prefix_label' => false, ...$extra ) );
	}

	/** @return array<string,array> */
	private function group_map( array ...$groups ): array {
		$out = array();
		foreach ( $groups as $g ) {
			$out[ $g['key'] ] = $g;
		}
		return $out;
	}

	private function names( array $fields ): array {
		return array_column( $fields, 'name' );
	}

	/* ---------------- FieldTree ---------------- */

	public function test_field_tree_walks_sub_fields_and_layouts(): void {
		$tree = array(
			$this->f( 'field_rep', 'rep', 'repeater', array( 'sub_fields' => array( $this->f( 'field_a', 'a' ), $this->f( 'field_grp', 'grp', 'group', array( 'sub_fields' => array( $this->f( 'field_deep', 'deep' ) ) ) ) ) ) ),
			$this->f( 'field_flex', 'flex', 'flexible_content', array( 'layouts' => array(
				array( 'key' => 'layout_one', 'name' => 'one', 'label' => 'One', 'sub_fields' => array( $this->f( 'field_x', 'x' ) ) ),
				array( 'key' => 'layout_two', 'name' => 'two', 'label' => 'Two', 'sub_fields' => array( $this->f( 'field_y', 'y' ) ) ),
			) ) ),
			$this->f( 'field_plain', 'plain' ),
		);
		$this->assertSame( array( 'field_rep', 'field_a', 'field_grp', 'field_deep', 'field_flex', 'field_x', 'field_y', 'field_plain' ), array_column( FieldTree::flatten( $tree ), 'key' ) );
		$this->assertCount( 2, FieldTree::child_lists( $tree[1] ) );
		$this->assertSame( array(), FieldTree::child_lists( $tree[2] ) );
		$this->assertSame( 'one', FieldTree::layout_by_name( $tree[1], 'one' )['name'] );
		$this->assertNull( FieldTree::layout_by_name( $tree[1], 'nope' ) );
	}

	public function test_map_lists_transforms_every_list(): void {
		$field  = $this->f( 'field_flex', 'flex', 'flexible_content', array( 'layouts' => array(
			array( 'key' => 'layout_one', 'name' => 'one', 'label' => 'One', 'sub_fields' => array( $this->f( 'field_x', 'x' ) ) ),
		) ) );
		$mapped = FieldTree::map_lists( $field, static fn( array $list ) => array_merge( $list, array( array( 'key' => 'field_added', 'name' => 'added' ) ) ) );
		$this->assertSame( array( 'field_x', 'field_added' ), array_column( $mapped['layouts'][0]['sub_fields'], 'key' ) );
	}

	public function test_remap_keys_rewrites_conditional_logic_and_drops_ids(): void {
		$fields = array(
			$this->f( 'field_a', 'a', 'text', array( 'id' => 5 ) ),
			$this->f( 'field_b', 'b', 'text', array( 'conditional_logic' => array( array( array( 'field' => 'field_a', 'operator' => '==', 'value' => '1' ), array( 'field' => 'field_outside', 'operator' => '==', 'value' => '1' ) ) ) ) ),
		);
		$out = FieldTree::remap_keys( $fields, array( 'field_a' => 'field_new_a', 'field_b' => 'field_new_b' ) );
		$this->assertSame( 'field_new_a', $out[0]['key'] );
		$this->assertArrayNotHasKey( 'id', $out[0] );
		$this->assertSame( 'field_new_a', $out[1]['conditional_logic'][0][0]['field'] );
		$this->assertSame( 'field_outside', $out[1]['conditional_logic'][0][1]['field'], 'references outside the map are left alone' );
	}

	/* ---------------- CloneResolver ---------------- */

	public function test_seamless_clone_of_a_group_puts_copies_in_place_with_composite_keys(): void {
		$address = $this->g( 'group_addr', 'Address', array( $this->f( 'field_street', 'street' ), $this->f( 'field_city', 'city' ) ) );
		$page    = $this->g( 'group_page', 'Page', array( $this->f( 'field_title', 'title' ), $this->clone_field( 'field_c1', 'addr', array( 'group_addr' ) ), $this->f( 'field_after', 'after' ) ) );
		$out     = CloneResolver::expand_group( $page, $this->group_map( $address, $page ) );

		$this->assertSame( array( 'title', 'street', 'city', 'after' ), $this->names( $out['fields'] ), 'in place, in order' );
		$this->assertSame( 'field_c1_field_street', $out['fields'][1]['key'] );
		$this->assertSame( 'field_c1_field_city', $out['fields'][2]['key'] );
		$this->assertSame( 'text', $out['fields'][1]['type'] );
		$this->assertSame( 'field_street', $address['fields'][0]['key'], 'the source is untouched' );
	}

	public function test_prefix_name_and_label(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'home', array( 'group_addr' ), array( 'label' => 'Home', 'prefix_name' => true, 'prefix_label' => true ) ) ) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$this->assertSame( 'home_city', $out['fields'][0]['name'] );
		$this->assertSame( 'Home City', $out['fields'][0]['label'] );
	}

	public function test_group_display_wraps_copies_in_a_group_named_after_the_clone(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_street', 'street' ), $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'billing', array( 'group_addr' ), array( 'display' => 'group', 'label' => 'Billing', 'layout' => 'table' ) ) ) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$grp  = $out['fields'][0];
		$this->assertSame( 'group', $grp['type'] );
		$this->assertSame( 'billing', $grp['name'] );
		$this->assertSame( 'field_c1', $grp['key'] );
		$this->assertSame( 'table', $grp['layout'] );
		$this->assertSame( array( 'street', 'city' ), $this->names( $grp['sub_fields'] ) );
		$this->assertSame( 'field_c1_field_street', $grp['sub_fields'][0]['key'] );
	}

	public function test_cloning_one_field_only(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_street', 'street' ), $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'c', array( 'field_city' ) ) ) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$this->assertSame( array( 'city' ), $this->names( $out['fields'] ) );
		$this->assertSame( 'field_c1_field_city', $out['fields'][0]['key'] );
	}

	public function test_the_same_group_cloned_twice_never_shares_keys_in_group_display(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array(
			$this->clone_field( 'field_home', 'home', array( 'group_addr' ), array( 'display' => 'group' ) ),
			$this->clone_field( 'field_work', 'work', array( 'group_addr' ), array( 'display' => 'group' ) ),
		) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$keys = array_column( FieldTree::flatten( $out['fields'] ), 'key' );
		$this->assertSame( $keys, array_values( array_unique( $keys ) ) );
		$this->assertSame( 'field_home_field_city', $out['fields'][0]['sub_fields'][0]['key'] );
		$this->assertSame( 'field_work_field_city', $out['fields'][1]['sub_fields'][0]['key'] );
	}

	public function test_seamless_name_clashes_keep_the_first_field(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array(
			$this->f( 'field_own', 'city' ),
			$this->clone_field( 'field_c1', 'c', array( 'group_addr' ) ),
		) );
		$out = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$this->assertCount( 1, $out['fields'] );
		$this->assertSame( 'field_own', $out['fields'][0]['key'] );
	}

	public function test_conditional_logic_between_cloned_fields_follows_the_copies(): void {
		$src  = $this->g( 'group_src', 'Src', array(
			$this->f( 'field_toggle', 'toggle', 'true_false' ),
			$this->f( 'field_dep', 'dep', 'text', array( 'conditional_logic' => array( array( array( 'field' => 'field_toggle', 'operator' => '==', 'value' => '1' ) ) ) ) ),
		) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'c', array( 'group_src' ) ) ) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $src, $page ) );
		$this->assertSame( 'field_c1_field_toggle', $out['fields'][1]['conditional_logic'][0][0]['field'] );
		$this->assertSame( 'field_toggle', $src['fields'][1]['conditional_logic'][0][0]['field'], 'source untouched' );
	}

	public function test_clones_inside_repeaters_and_flexible_layouts_are_expanded(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array(
			$this->f( 'field_rep', 'rep', 'repeater', array( 'sub_fields' => array( $this->clone_field( 'field_c1', 'c', array( 'group_addr' ) ) ) ) ),
			$this->f( 'field_flex', 'flex', 'flexible_content', array( 'layouts' => array(
				array( 'key' => 'layout_a', 'name' => 'a', 'label' => 'A', 'sub_fields' => array( $this->clone_field( 'field_c2', 'c', array( 'group_addr' ) ) ) ),
			) ) ),
		) );
		$out = CloneResolver::expand_group( $page, $this->group_map( $addr, $page ) );
		$this->assertSame( array( 'city' ), $this->names( $out['fields'][0]['sub_fields'] ) );
		$this->assertSame( 'field_c1_field_city', $out['fields'][0]['sub_fields'][0]['key'] );
		$this->assertSame( 'field_c2_field_city', $out['fields'][1]['layouts'][0]['sub_fields'][0]['key'] );
	}

	public function test_nested_clones_are_expanded_recursively(): void {
		$geo  = $this->g( 'group_geo', 'Geo', array( $this->f( 'field_lat', 'lat' ) ) );
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ), $this->clone_field( 'field_cg', 'g', array( 'group_geo' ) ) ) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'c', array( 'group_addr' ) ) ) );
		$out  = CloneResolver::expand_group( $page, $this->group_map( $geo, $addr, $page ) );
		$this->assertSame( array( 'city', 'lat' ), $this->names( $out['fields'] ) );
		$this->assertSame( 'field_c1_field_cg_field_lat', $out['fields'][1]['key'] );
	}

	public function test_circular_clones_and_missing_targets_do_not_loop_or_break(): void {
		$a = $this->g( 'group_a', 'A', array( $this->f( 'field_a1', 'a1' ), $this->clone_field( 'field_ca', 'ca', array( 'group_b' ) ) ) );
		$b = $this->g( 'group_b', 'B', array( $this->f( 'field_b1', 'b1' ), $this->clone_field( 'field_cb', 'cb', array( 'group_a' ) ) ) );
		$out = CloneResolver::expand_group( $a, $this->group_map( $a, $b ) );
		$this->assertSame( array( 'a1', 'b1' ), $this->names( $out['fields'] ), 'b is expanded once; its clone of a is skipped' );

		$self = $this->g( 'group_self', 'Self', array( $this->f( 'field_s', 's' ), $this->clone_field( 'field_cs', 'cs', array( 'group_self' ) ) ) );
		$this->assertSame( array( 's' ), $this->names( CloneResolver::expand_group( $self, $this->group_map( $self ) )['fields'] ) );

		$missing = $this->g( 'group_m', 'M', array( $this->f( 'field_m', 'm' ), $this->clone_field( 'field_cm', 'cm', array( 'group_gone', 'field_gone' ) ) ) );
		$this->assertSame( array( 'm' ), $this->names( CloneResolver::expand_group( $missing, $this->group_map( $missing ) )['fields'] ) );
	}

	public function test_a_long_chain_stops_at_the_depth_limit(): void {
		$groups = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$fields = array( $this->f( "field_f$i", "f$i" ) );
			if ( $i < 11 ) {
				$fields[] = $this->clone_field( "field_c$i", "c$i", array( 'group_g' . ( $i + 1 ) ) );
			}
			$groups[] = $this->g( "group_g$i", "G$i", $fields );
		}
		$map = $this->group_map( ...$groups );
		$out = CloneResolver::expand_group( $groups[0], $map );
		$this->assertLessThan( 12, count( $out['fields'] ) );
		$this->assertGreaterThan( 1, count( $out['fields'] ) );
	}

	/* ---------------- CloneGuard ---------------- */

	public function test_guard_allows_a_plain_reference(): void {
		$addr = $this->g( 'group_addr', 'Address', array( $this->f( 'field_city', 'city' ) ) );
		$page = $this->g( 'group_page', 'Page', array( $this->clone_field( 'field_c1', 'c', array( 'group_addr' ) ) ) );
		$this->assertNull( CloneGuard::check( $page, array( $addr ) ) );
	}

	public function test_guard_rejects_self_and_indirect_cycles(): void {
		$self = $this->g( 'group_self', 'Self', array( $this->clone_field( 'field_c', 'c', array( 'group_self' ) ) ) );
		$this->assertStringContainsString( 'circular', (string) CloneGuard::check( $self, array() ) );

		$a = $this->g( 'group_a', 'A', array( $this->f( 'field_a1', 'a1' ) ) );
		$b = $this->g( 'group_b', 'B', array( $this->clone_field( 'field_cb', 'cb', array( 'group_a' ) ) ) );
		$this->assertNull( CloneGuard::check( $b, array( $a ) ) );
		// Now make A clone B: A -> B -> A.
		$a2 = $this->g( 'group_a', 'A', array( $this->clone_field( 'field_ca', 'ca', array( 'group_b' ) ) ) );
		$message = (string) CloneGuard::check( $a2, array( $a, $b ) );
		$this->assertStringContainsString( '"A"', $message );
		$this->assertStringContainsString( '"B"', $message );
	}

	public function test_guard_sees_cycles_through_single_field_clones_and_nested_clones(): void {
		$a = $this->g( 'group_a', 'A', array( $this->f( 'field_a1', 'a1' ) ) );
		$b = $this->g( 'group_b', 'B', array( $this->f( 'field_rep', 'rep', 'repeater', array( 'sub_fields' => array( $this->clone_field( 'field_cb', 'cb', array( 'field_a1' ) ) ) ) ) ) );
		$this->assertNull( CloneGuard::check( $b, array( $a ) ) );
		$a2 = $this->g( 'group_a', 'A', array( $this->f( 'field_a1', 'a1' ), $this->clone_field( 'field_ca', 'ca', array( 'group_b' ) ) ) );
		$this->assertNotNull( CloneGuard::check( $a2, array( $a, $b ) ), 'B clones a field of A, A clones B' );
	}

	public function test_guard_ignores_unrelated_groups(): void {
		$a = $this->g( 'group_a', 'A', array( $this->f( 'field_a1', 'a1' ) ) );
		$b = $this->g( 'group_b', 'B', array( $this->clone_field( 'field_cb', 'cb', array( 'group_a' ) ) ) );
		$c = $this->g( 'group_c', 'C', array( $this->f( 'field_c1', 'c1' ) ) );
		$this->assertNull( CloneGuard::check( $c, array( $a, $b ) ) );
	}
}
