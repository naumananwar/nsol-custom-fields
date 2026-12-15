<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Storage\GroupNormalizer;
use Nsol\CustomFields\Storage\MetaKeyResolver;
use PHPUnit\Framework\TestCase;

final class GroupNormalizerTest extends TestCase {

	private GroupNormalizer $n;

	protected function setUp(): void {
		$this->n = new GroupNormalizer();
	}

	private function group( array $over = array() ): array {
		return $over + array(
			'title'    => 'Hero',
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
			'fields'   => array( array( 'label' => 'Hero Title', 'type' => 'text' ) ),
		);
	}

	public function test_valid_group_is_normalised_with_generated_keys_and_name(): void {
		$g = $this->n->normalize( $this->group() );
		$this->assertIsArray( $g );
		$this->assertTrue( MetaKeyResolver::is_valid_key( $g['key'] ) );
		$this->assertSame( 'hero_title', $g['fields'][0]['name'] );
		$this->assertStringStartsWith( 'field_', $g['fields'][0]['key'] );
		$this->assertSame( 'normal', $g['position'] );
		$this->assertTrue( $g['active'] );
	}

	public function test_title_is_required(): void {
		$this->assertSame( 'nsol_group_title', $this->n->normalize( $this->group( array( 'title' => '  ' ) ) )->get_error_code() );
	}

	public function test_unknown_type_rejected(): void {
		$g = $this->group( array( 'fields' => array( array( 'label' => 'X', 'type' => 'hologram' ) ) ) );
		$this->assertSame( 'nsol_field_type', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_label_required(): void {
		$g = $this->group( array( 'fields' => array( array( 'label' => '', 'type' => 'text' ) ) ) );
		$this->assertSame( 'nsol_field_label', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_invalid_field_name_rejected(): void {
		$g = $this->group( array( 'fields' => array( array( 'label' => 'X', 'name' => 'bad name!', 'type' => 'text' ) ) ) );
		$this->assertSame( 'nsol_field_name', $this->n->normalize( $g )->get_error_code() );
		$g = $this->group( array( 'fields' => array( array( 'label' => 'X', 'name' => '_hidden', 'type' => 'text' ) ) ) );
		$this->assertSame( 'nsol_field_name', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_duplicate_names_at_same_level_rejected(): void {
		$g = $this->group( array( 'fields' => array(
			array( 'label' => 'A', 'name' => 'same', 'type' => 'text' ),
			array( 'label' => 'B', 'name' => 'same', 'type' => 'number' ),
		) ) );
		$this->assertSame( 'nsol_field_name_duplicate', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_duplicate_keys_rejected(): void {
		$g = $this->group( array( 'fields' => array(
			array( 'label' => 'A', 'key' => 'field_abc123', 'type' => 'text' ),
			array( 'label' => 'B', 'key' => 'field_abc123', 'type' => 'text' ),
		) ) );
		$this->assertSame( 'nsol_field_key_duplicate', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_existing_valid_keys_are_preserved(): void {
		$g = $this->n->normalize( $this->group( array( 'key' => 'group_5f3e2a1b9c8d7', 'fields' => array( array( 'label' => 'A', 'key' => 'field_5f3e2a1b9c8d8', 'type' => 'text' ) ) ) ) );
		$this->assertSame( 'group_5f3e2a1b9c8d7', $g['key'] );
		$this->assertSame( 'field_5f3e2a1b9c8d8', $g['fields'][0]['key'] );
	}

	public function test_wrong_key_prefix_rejected(): void {
		$this->assertSame( 'nsol_group_key', $this->n->normalize( $this->group( array( 'key' => 'field_abcdef' ) ) )->get_error_code() );
	}

	public function test_wrapper_is_sanitised(): void {
		$g = $this->n->normalize( $this->group( array( 'fields' => array( array(
			'label'   => 'A',
			'type'    => 'text',
			'wrapper' => array( 'width' => '500', 'class' => 'a  b"><script>', 'id' => 'my id' ),
		) ) ) ) );
		$w = $g['fields'][0]['wrapper'];
		$this->assertSame( '', $w['width'], 'out of range width is dropped' );
		$this->assertSame( 'a bscript', $w['class'] );
		$this->assertSame( 'myid', $w['id'] );
		$ok = $this->n->normalize( $this->group( array( 'fields' => array( array( 'label' => 'A', 'type' => 'text', 'wrapper' => array( 'width' => '50' ) ) ) ) ) );
		$this->assertSame( 50, $ok['fields'][0]['wrapper']['width'] );
	}

	public function test_type_specific_settings_are_coerced_and_unknown_keys_dropped(): void {
		$g = $this->n->normalize( $this->group( array( 'fields' => array( array( 'label' => 'Qty', 'type' => 'number', 'min' => '1', 'max' => 'abc', 'evil' => 'x' ) ) ) ) );
		$f = $g['fields'][0];
		$this->assertSame( 1, $f['min'] );
		$this->assertSame( '', $f['max'] );
		$this->assertArrayNotHasKey( 'evil', $f );
	}

	public function test_invalid_choice_values_fall_back(): void {
		$g = $this->group( array( 'position' => 'floating', 'style' => 'x', 'label_placement' => 'y', 'instruction_placement' => 'z' ) );
		$n = $this->n->normalize( $g );
		$this->assertSame( array( 'normal', 'default', 'top', 'label' ), array( $n['position'], $n['style'], $n['label_placement'], $n['instruction_placement'] ) );
	}

	public function test_unknown_location_rule_rejected(): void {
		$g = $this->group( array( 'location' => array( array( array( 'param' => 'weather', 'operator' => '==', 'value' => 'rain' ) ) ) ) );
		$this->assertSame( 'nsol_group_location', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_field_limit(): void {
		$fields = array();
		for ( $i = 0; $i <= GroupNormalizer::MAX_FIELDS; $i++ ) {
			$fields[] = array( 'label' => 'F' . $i, 'type' => 'text' );
		}
		$this->assertSame( 'nsol_field_limit', $this->n->normalize( $this->group( array( 'fields' => $fields ) ) )->get_error_code() );
	}

	public function test_textarea_rows_clamped(): void {
		$g = $this->n->normalize( $this->group( array( 'fields' => array( array( 'label' => 'T', 'type' => 'textarea', 'rows' => '999' ) ) ) ) );
		$this->assertSame( 50, $g['fields'][0]['rows'] );
	}

	public function test_conditional_logic_on_a_sibling_is_accepted(): void {
		$g = $this->n->normalize( $this->group( array( 'fields' => array(
			array( 'label' => 'A', 'key' => 'field_aaa111', 'type' => 'text' ),
			array( 'label' => 'B', 'key' => 'field_bbb222', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_aaa111', 'operator' => '==', 'value' => 'x' ) ) ) ),
		) ) ) );
		$this->assertIsArray( $g );
		$this->assertSame( array(), $g['fields'][0]['conditional_logic'] );
		$this->assertSame( 'field_aaa111', $g['fields'][1]['conditional_logic'][0][0]['field'] );
	}

	public function test_conditional_logic_cannot_reference_a_missing_field_or_itself(): void {
		$missing = $this->group( array( 'fields' => array(
			array( 'label' => 'B', 'key' => 'field_bbb222', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_zzz999', 'operator' => '==', 'value' => 'x' ) ) ) ),
		) ) );
		$this->assertSame( 'nsol_field_conditional_target', $this->n->normalize( $missing )->get_error_code() );
		$self = $this->group( array( 'fields' => array(
			array( 'label' => 'B', 'key' => 'field_bbb222', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_bbb222', 'operator' => '==', 'value' => 'x' ) ) ) ),
		) ) );
		$this->assertSame( 'nsol_field_conditional_target', $this->n->normalize( $self )->get_error_code() );
	}

	public function test_invalid_conditional_logic_is_rejected(): void {
		$g = $this->group( array( 'fields' => array(
			array( 'label' => 'A', 'key' => 'field_aaa111', 'type' => 'text' ),
			array( 'label' => 'B', 'key' => 'field_bbb222', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_aaa111', 'operator' => 'LIKE', 'value' => 'x' ) ) ) ),
		) ) );
		$this->assertSame( 'nsol_field_conditional', $this->n->normalize( $g )->get_error_code() );
	}

	public function test_new_field_types_survive_normalisation_with_their_settings(): void {
		$g = $this->n->normalize( $this->group( array( 'fields' => array(
			array( 'label' => 'Colour', 'type' => 'select', 'choices' => "r : Red\nb : Blue", 'multiple' => '1', 'return_format' => 'label', 'junk' => 'x' ),
			array( 'label' => 'Born', 'type' => 'date_picker', 'storage_format' => 'Y-m-d', 'return_format' => 'j M Y' ),
			array( 'label' => 'Related', 'type' => 'relationship', 'post_type' => array( 'nonexistent-type' ), 'max' => '3' ),
			array( 'label' => 'Msg', 'type' => 'message', 'message' => 'Hello', 'required' => true ),
		) ) ) );
		$this->assertIsArray( $g );
		$this->assertTrue( $g['fields'][0]['multiple'] );
		$this->assertSame( 'label', $g['fields'][0]['return_format'] );
		$this->assertArrayNotHasKey( 'junk', $g['fields'][0] );
		$this->assertSame( 'Y-m-d', $g['fields'][1]['storage_format'] );
		$this->assertSame( 3, $g['fields'][2]['max'] );
		$this->assertSame( 'Hello', $g['fields'][3]['message'] );
	}
}
