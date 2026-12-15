<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;
use Nsol\CustomFields\Storage\GroupNormalizer;
use PHPUnit\Framework\TestCase;

final class ContainersTest extends TestCase {

	private function type( string $slug ) {
		return FieldTypeRegistry::instance()->get( $slug );
	}

	private function sub( string $key, string $name, string $type = 'text', array $extra = array() ): array {
		return array_merge( array( 'key' => $key, 'name' => $name, 'label' => ucfirst( $name ), 'type' => $type, 'required' => false, 'conditional_logic' => array() ), $extra );
	}

	private function repeater( array $extra = array() ): array {
		return array_merge(
			array(
				'key' => 'field_rep', 'name' => 'rep', 'label' => 'Slides', 'type' => 'repeater', 'min' => '', 'max' => '',
				'sub_fields' => array( $this->sub( 'field_title', 'title', 'text', array( 'required' => true ) ), $this->sub( 'field_qty', 'qty', 'number', array( 'min' => 1 ) ) ),
			),
			$extra
		);
	}

	/* ---------------- repeater ---------------- */

	public function test_repeater_sanitises_rows_by_key_into_rows_by_name(): void {
		$t    = $this->type( 'repeater' );
		$rows = $t->sanitize(
			array(
				'__marker__' => '1',
				'row-0'      => array( 'field_title' => ' <b>One</b> ', 'field_qty' => '3', 'field_unknown' => 'x' ),
				'row-9'      => array( 'field_title' => 'Two' ),
				'junk'       => 'not a row',
			),
			$this->repeater()
		);
		$this->assertSame( array( array( 'title' => 'One', 'qty' => 3 ), array( 'title' => 'Two' ) ), $rows, 'order kept, unknown keys dropped, absent subs left out' );
	}

	public function test_repeater_with_no_rows_is_an_empty_list(): void {
		$t = $this->type( 'repeater' );
		$this->assertSame( array(), $t->sanitize( array( '__marker__' => '1' ), $this->repeater() ) );
		$this->assertSame( array(), $t->sanitize( 'garbage', $this->repeater() ) );
		$this->assertTrue( $t->validate( array(), $this->repeater() ) );
	}

	public function test_repeater_min_max_and_required(): void {
		$t = $this->type( 'repeater' );
		$row = array( 'title' => 'x', 'qty' => 2 );
		$this->assertIsString( $t->validate( array(), $this->repeater( array( 'required' => true ) ) ) );
		$this->assertIsString( $t->validate( array( $row ), $this->repeater( array( 'min' => 2 ) ) ) );
		$this->assertTrue( $t->validate( array( $row, $row ), $this->repeater( array( 'min' => 2 ) ) ) );
		$this->assertIsString( $t->validate( array( $row, $row, $row ), $this->repeater( array( 'max' => 2 ) ) ) );
		$this->assertTrue( $t->validate( array( $row, $row ), $this->repeater( array( 'max' => 2 ) ) ) );
	}

	public function test_repeater_reports_sub_field_errors_with_the_row_number(): void {
		$t   = $this->type( 'repeater' );
		$out = $t->validate( array( array( 'title' => 'ok', 'qty' => 5 ), array( 'title' => '', 'qty' => 0 ) ), $this->repeater() );
		$this->assertIsString( $out );
		$lines = explode( "\n", $out );
		$this->assertCount( 2, $lines );
		$this->assertStringContainsString( 'row 2', $lines[0] );
		$this->assertStringContainsString( 'Title', $lines[0] );
		$this->assertStringContainsString( 'Qty', $lines[1] );
		$this->assertStringContainsString( 'Slides', $lines[1] );
	}

	public function test_repeater_conditional_logic_applies_within_each_row(): void {
		$field = $this->repeater( array( 'sub_fields' => array(
			$this->sub( 'field_flag', 'flag', 'true_false' ),
			$this->sub( 'field_why', 'why', 'text', array( 'required' => true, 'conditional_logic' => array( array( array( 'field' => 'field_flag', 'operator' => '==', 'value' => '1' ) ) ) ) ),
		) ) );
		$t = $this->type( 'repeater' );
		$this->assertTrue( $t->validate( array( array( 'flag' => 0, 'why' => '' ) ), $field ), 'hidden required field is not validated' );
		$this->assertIsString( $t->validate( array( array( 'flag' => 0, 'why' => '' ), array( 'flag' => 1, 'why' => '' ) ), $field ), 'row 2 shows it' );
	}

	public function test_repeater_required_sub_field_missing_from_a_row_is_reported(): void {
		$t = $this->type( 'repeater' );
		$this->assertIsString( $t->validate( array( array( 'qty' => 2 ) ), $this->repeater() ) );
	}

	public function test_repeater_prepare_save_and_format(): void {
		$t = $this->type( 'repeater' );
		$field = $this->repeater( array( 'sub_fields' => array( $this->sub( 'field_link', 'link', 'link' ), $this->sub( 'field_flag', 'flag', 'true_false' ) ) ) );
		$prepared = $t->prepare_save( array( array( 'link' => array( 'url' => '', 'title' => '', 'target' => '' ), 'flag' => 1 ) ), $field );
		$this->assertSame( array( array( 'link' => '', 'flag' => 1 ) ), $prepared, 'empty link stores nothing, like at the top level' );
		$this->assertSame( array( array( 'link' => array(), 'flag' => true ) ), $t->format( $prepared, $field ) );
		$this->assertSame( array(), $t->format( null, $field ) );
	}

	public function test_nested_repeaters_sanitise_and_validate_recursively(): void {
		$inner = array( 'key' => 'field_inner', 'name' => 'inner', 'label' => 'Inner', 'type' => 'repeater', 'min' => '', 'max' => '', 'conditional_logic' => array(), 'required' => false,
			'sub_fields' => array( $this->sub( 'field_leaf', 'leaf', 'text', array( 'required' => true ) ) ) );
		$outer = $this->repeater( array( 'sub_fields' => array( $this->sub( 'field_t', 't' ), $inner ) ) );
		$t     = $this->type( 'repeater' );
		$rows  = $t->sanitize(
			array(
				'r0' => array( 'field_t' => 'a', 'field_inner' => array( '__marker__' => '1', 'x' => array( 'field_leaf' => 'L1' ), 'y' => array( 'field_leaf' => '' ) ) ),
			),
			$outer
		);
		$this->assertSame( array( array( 't' => 'a', 'inner' => array( array( 'leaf' => 'L1' ), array( 'leaf' => '' ) ) ) ), $rows );
		$error = $t->validate( $rows, $outer );
		$this->assertIsString( $error );
		$this->assertStringContainsString( 'Inner, row 2', $error );
		$this->assertStringContainsString( 'Slides, row 1', $error );
	}

	/* ---------------- group ---------------- */

	public function test_group(): void {
		$t     = $this->type( 'group' );
		$field = array( 'key' => 'field_g', 'name' => 'g', 'label' => 'Address', 'type' => 'group', 'sub_fields' => array( $this->sub( 'field_city', 'city', 'text', array( 'required' => true ) ), $this->sub( 'field_zip', 'zip', 'number' ) ) );
		$value = $t->sanitize( array( 'field_city' => ' Berlin ', 'field_zip' => '10115' ), $field );
		$this->assertSame( array( 'city' => 'Berlin', 'zip' => 10115 ), $value );
		$this->assertTrue( $t->validate( $value, $field ) );
		$this->assertIsString( $t->validate( array( 'city' => '' ), $field ) );
		$this->assertSame( array( 'city' => 'Berlin', 'zip' => 10115 ), $t->format( $value, $field ) );
		$this->assertSame( array(), $t->sanitize( 'junk', $field ) );
		$this->assertFalse( $t->supports( 'required' ) );
		$this->assertSame( 'group', $t->storage_kind() );
	}

	/* ---------------- flexible content ---------------- */

	private function flexible( array $extra = array() ): array {
		return array_merge(
			array(
				'key' => 'field_flex', 'name' => 'sections', 'label' => 'Sections', 'type' => 'flexible_content', 'min' => '', 'max' => '',
				'layouts' => array(
					array( 'key' => 'layout_hero', 'name' => 'hero', 'label' => 'Hero', 'min' => '', 'max' => 1, 'sub_fields' => array( $this->sub( 'field_h', 'heading', 'text', array( 'required' => true ) ) ) ),
					array( 'key' => 'layout_text', 'name' => 'text', 'label' => 'Text', 'min' => '', 'max' => '', 'sub_fields' => array( $this->sub( 'field_body', 'body', 'textarea' ) ) ),
				),
			),
			$extra
		);
	}

	public function test_flexible_sanitise_uses_the_layout_to_pick_fields_and_drops_unknown_layouts(): void {
		$t    = $this->type( 'flexible_content' );
		$rows = $t->sanitize(
			array(
				'__marker__' => '1',
				'a' => array( '_layout' => 'hero', 'field_h' => 'Hi', 'field_body' => 'not for hero' ),
				'b' => array( '_layout' => 'text', 'field_body' => "line1\nline2" ),
				'c' => array( '_layout' => 'evil', 'field_h' => 'x' ),
				'd' => array( 'field_h' => 'no layout' ),
			),
			$this->flexible()
		);
		$this->assertSame(
			array( array( 'acf_fc_layout' => 'hero', 'heading' => 'Hi' ), array( 'acf_fc_layout' => 'text', 'body' => "line1\nline2" ) ),
			$rows
		);
	}

	public function test_flexible_validation_counts_layouts_and_prefixes_messages(): void {
		$t = $this->type( 'flexible_content' );
		$hero = array( 'acf_fc_layout' => 'hero', 'heading' => 'Hi' );
		$text = array( 'acf_fc_layout' => 'text', 'body' => 'b' );
		$this->assertTrue( $t->validate( array( $hero, $text, $text ), $this->flexible() ) );
		$over = $t->validate( array( $hero, $hero ), $this->flexible() );
		$this->assertIsString( $over );
		$this->assertStringContainsString( 'Hero', $over, 'layout max of 1' );
		$bad = $t->validate( array( array( 'acf_fc_layout' => 'hero', 'heading' => '' ) ), $this->flexible() );
		$this->assertStringContainsString( 'row 1 (Hero)', $bad );
		$this->assertIsString( $t->validate( array(), $this->flexible( array( 'required' => true ) ) ) );
		$this->assertIsString( $t->validate( array( $text ), $this->flexible( array( 'min' => 2 ) ) ) );
		$this->assertIsString( $t->validate( array( $text, $text, $text ), $this->flexible( array( 'max' => 2 ) ) ) );
	}

	public function test_flexible_layout_minimum(): void {
		$field = $this->flexible();
		$field['layouts'][0]['min'] = 1;
		$t = $this->type( 'flexible_content' );
		$this->assertIsString( $t->validate( array( array( 'acf_fc_layout' => 'text', 'body' => 'x' ) ), $field ) );
		$this->assertTrue( $t->validate( array( array( 'acf_fc_layout' => 'hero', 'heading' => 'x' ) ), $field ) );
	}

	public function test_flexible_format_and_prepare_keep_the_layout_marker(): void {
		$t    = $this->type( 'flexible_content' );
		$rows = array( array( 'acf_fc_layout' => 'text', 'body' => 'b' ), array( 'acf_fc_layout' => 'ghost', 'body' => 'b' ) );
		$this->assertSame( array( array( 'acf_fc_layout' => 'text', 'body' => 'b' ) ), $t->prepare_save( $rows, $this->flexible() ) );
		$this->assertSame( array( array( 'acf_fc_layout' => 'text', 'body' => 'b' ) ), $t->format( $rows, $this->flexible() ) );
		$this->assertTrue( $t->uses_layouts() );
		$this->assertSame( 'flexible', $t->storage_kind() );
	}

	/* ---------------- gallery and clone settings ---------------- */

	public function test_gallery_ids_and_settings(): void {
		$t = $this->type( 'gallery' );
		$this->assertSame( array( 3, 1 ), $t->sanitize( array( '', '3', '1', '3', 'x', '0' ), array() ) );
		$this->assertSame( array(), $t->sanitize( 'junk', array() ) );
		$this->assertTrue( $t->is_empty( array() ) );
		$s = $t->sanitize_settings( array( 'min' => 5, 'max' => 2 ) );
		$this->assertSame( array( 2, 5 ), array( $s['min'], $s['max'] ) );
		$this->assertIsString( $t->validate( array(), array( 'label' => 'G', 'required' => true ) ) );
		$this->assertIsString( $t->validate( array( 1 ), array( 'label' => 'G', 'min' => 2 ) ) );
		$this->assertIsString( $t->validate( array( 1, 2, 3 ), array( 'label' => 'G', 'max' => 2 ) ) );
	}

	public function test_clone_settings_keep_only_well_formed_targets(): void {
		$s = $this->type( 'clone' )->sanitize_settings( array( 'clone' => array( 'group_abc123', 'field_xyz789', 'layout_nope1', 'bad key', 5, 'group_abc123' ), 'display' => 'weird', 'prefix_name' => '1' ) );
		$this->assertSame( array( 'group_abc123', 'field_xyz789' ), $s['clone'] );
		$this->assertSame( 'seamless', $s['display'] );
		$this->assertTrue( $s['prefix_name'] );
		$this->assertFalse( $this->type( 'clone' )->stores_value() );
	}

	/* ---------------- normaliser ---------------- */

	private function normalise( array $fields ) {
		return ( new GroupNormalizer() )->normalize( array( 'title' => 'G', 'fields' => $fields ) );
	}

	public function test_normaliser_keeps_nested_fields_and_validates_collapsed(): void {
		$g = $this->normalise( array( array(
			'label' => 'Slides', 'type' => 'repeater', 'layout' => 'table', 'collapsed' => 'field_title',
			'sub_fields' => array( array( 'label' => 'Title', 'key' => 'field_title', 'type' => 'text' ), array( 'label' => 'Image', 'type' => 'image' ) ),
		) ) );
		$this->assertIsArray( $g );
		$rep = $g['fields'][0];
		$this->assertSame( array( 'title', 'image' ), array_column( $rep['sub_fields'], 'name' ) );
		$this->assertSame( 'table', $rep['layout'] );
		$this->assertSame( 'field_title', $rep['collapsed'] );

		$g = $this->normalise( array( array( 'label' => 'S', 'type' => 'repeater', 'collapsed' => 'field_gone', 'sub_fields' => array( array( 'label' => 'T', 'type' => 'text' ) ) ) ) );
		$this->assertSame( '', $g['fields'][0]['collapsed'], 'a collapsed title pointing at nothing falls back to automatic' );
	}

	public function test_names_only_need_to_be_unique_per_level(): void {
		$g = $this->normalise( array(
			array( 'label' => 'Title', 'type' => 'text' ),
			array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Title', 'type' => 'text' ) ) ),
		) );
		$this->assertIsArray( $g, 'a sub field may reuse a top level name' );
		$dup = $this->normalise( array( array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'A', 'name' => 'same', 'type' => 'text' ), array( 'label' => 'B', 'name' => 'same', 'type' => 'text' ) ) ) ) );
		$this->assertSame( 'nsol_field_name_duplicate', $dup->get_error_code() );
	}

	public function test_keys_must_be_unique_across_nesting(): void {
		$dup = $this->normalise( array(
			array( 'label' => 'A', 'key' => 'field_same1', 'type' => 'text' ),
			array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'B', 'key' => 'field_same1', 'type' => 'text' ) ) ),
		) );
		$this->assertSame( 'nsol_field_key_duplicate', $dup->get_error_code() );
	}

	public function test_flexible_layouts_are_normalised(): void {
		$g = $this->normalise( array( array(
			'label' => 'Sections', 'type' => 'flexible_content',
			'layouts' => array(
				array( 'label' => 'Hero Banner', 'min' => '3', 'max' => '1', 'display' => 'row', 'sub_fields' => array( array( 'label' => 'Heading', 'type' => 'text' ) ) ),
				array( 'label' => 'Text', 'name' => 'text', 'key' => 'layout_textkey1', 'display' => 'wild', 'sub_fields' => array() ),
			),
		) ) );
		$this->assertIsArray( $g );
		$layouts = $g['fields'][0]['layouts'];
		$this->assertSame( 'hero_banner', $layouts[0]['name'] );
		$this->assertStringStartsWith( 'layout_', $layouts[0]['key'] );
		$this->assertSame( array( 1, 3 ), array( $layouts[0]['min'], $layouts[0]['max'] ), 'min > max is swapped' );
		$this->assertSame( 'row', $layouts[0]['display'] );
		$this->assertSame( 'block', $layouts[1]['display'] );
		$this->assertSame( 'layout_textkey1', $layouts[1]['key'] );
		$this->assertSame( 'heading', $layouts[0]['sub_fields'][0]['name'] );
		$this->assertArrayNotHasKey( 'sub_fields', $g['fields'][0] );
	}

	public function test_layout_errors(): void {
		$base = static fn( array $layouts ) => array( array( 'label' => 'S', 'type' => 'flexible_content', 'layouts' => $layouts ) );
		$this->assertSame( 'nsol_layout_label', $this->normalise( $base( array( array( 'label' => ' ' ) ) ) )->get_error_code() );
		$this->assertSame( 'nsol_layout_name', $this->normalise( $base( array( array( 'label' => 'A', 'name' => 'bad name!' ) ) ) )->get_error_code() );
		$this->assertSame( 'nsol_layout_name_duplicate', $this->normalise( $base( array( array( 'label' => 'A', 'name' => 'x' ), array( 'label' => 'B', 'name' => 'x' ) ) ) )->get_error_code() );
		$this->assertSame( 'nsol_layout_key', $this->normalise( $base( array( array( 'label' => 'A', 'key' => 'field_notalayout' ) ) ) )->get_error_code() );
		$this->assertSame( 'nsol_layout_key', $this->normalise( $base( array( array( 'label' => 'A', 'key' => 'layout_dup111' ), array( 'label' => 'B', 'key' => 'layout_dup111' ) ) ) )->get_error_code() );
	}

	public function test_conditional_logic_cannot_use_a_container_as_its_subject(): void {
		$g = $this->normalise( array(
			array( 'label' => 'Rep', 'key' => 'field_rep1', 'type' => 'repeater', 'sub_fields' => array() ),
			array( 'label' => 'Dep', 'key' => 'field_dep1', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_rep1', 'operator' => '==empty', 'value' => '' ) ) ) ),
		) );
		$this->assertSame( 'nsol_field_conditional_target', $g->get_error_code() );
		$msg = $this->normalise( array(
			array( 'label' => 'Note', 'key' => 'field_msg1', 'type' => 'message' ),
			array( 'label' => 'Dep', 'key' => 'field_dep1', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_msg1', 'operator' => '==empty', 'value' => '' ) ) ) ),
		) );
		$this->assertSame( 'nsol_field_conditional_target', $msg->get_error_code(), 'presentational fields cannot be conditions either' );
	}

	public function test_conditional_logic_works_inside_nested_levels(): void {
		$g = $this->normalise( array( array(
			'label' => 'Rep', 'type' => 'repeater',
			'sub_fields' => array(
				array( 'label' => 'Flag', 'key' => 'field_flag1', 'type' => 'true_false' ),
				array( 'label' => 'Why', 'key' => 'field_why1', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_flag1', 'operator' => '==', 'value' => '1' ) ) ) ),
			),
		) ) );
		$this->assertIsArray( $g );
		// But a sub field cannot depend on a field outside its own row.
		$outside = $this->normalise( array(
			array( 'label' => 'Top', 'key' => 'field_top1', 'type' => 'true_false' ),
			array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Why', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_top1', 'operator' => '==', 'value' => '1' ) ) ) ) ) ),
		) );
		$this->assertSame( 'nsol_field_conditional_target', $outside->get_error_code() );
	}

	public function test_depth_limit(): void {
		$field = array( 'label' => 'Leaf', 'type' => 'text' );
		for ( $i = 0; $i < GroupNormalizer::MAX_DEPTH + 2; $i++ ) {
			$field = array( 'label' => 'Level' . $i, 'type' => 'group', 'sub_fields' => array( $field ) );
		}
		$this->assertSame( 'nsol_field_depth', $this->normalise( array( $field ) )->get_error_code() );
	}

	public function test_nested_fields_count_toward_the_group_limit(): void {
		$subs = array();
		for ( $i = 0; $i <= GroupNormalizer::MAX_FIELDS; $i++ ) {
			$subs[] = array( 'label' => 'S' . $i, 'type' => 'text' );
		}
		$this->assertSame( 'nsol_field_limit', $this->normalise( array( array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => $subs ) ) )->get_error_code() );
	}

	public function test_validator_handles_a_repeater_in_the_normal_pipeline(): void {
		$fields = array( $this->repeater() );
		$ok = FieldValidator::process( $fields, array( 'field_rep' => array( '__marker__' => '1', 'r' => array( 'field_title' => 'A', 'field_qty' => '2' ) ) ) );
		$this->assertSame( array(), $ok['errors'] );
		$this->assertSame( array( array( 'title' => 'A', 'qty' => 2 ) ), $ok['values']['field_rep']['value'] );
		$bad = FieldValidator::process( $fields, array( 'field_rep' => array( '__marker__' => '1', 'r' => array( 'field_title' => '', 'field_qty' => '2' ) ) ) );
		$this->assertArrayHasKey( 'field_rep', $bad['errors'] );
		$this->assertArrayNotHasKey( 'field_rep', $bad['values'] );
		$empty = FieldValidator::process( $fields, array( 'field_rep' => array( '__marker__' => '1' ) ) );
		$this->assertSame( array(), $empty['values']['field_rep']['value'], 'removing every row is a valid save of zero rows' );
	}
}
