<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\FieldValidator;
use Nsol\CustomFields\Fields\Types\NumberField;
use Nsol\CustomFields\Fields\Types\TextareaField;
use Nsol\CustomFields\Fields\Types\TextField;
use PHPUnit\Framework\TestCase;

final class FieldTypesTest extends TestCase {

	public function test_text_sanitize_and_validate(): void {
		$t     = new TextField();
		$field = array( 'label' => 'Name', 'required' => true, 'maxlength' => 5 );
		$this->assertSame( 'abc', $t->sanitize( "<b>abc</b>\n", $field ) );
		$this->assertSame( '', $t->sanitize( array( 'x' ), $field ) );
		$this->assertIsString( $t->validate( '', $field ), 'required' );
		$this->assertIsString( $t->validate( 'abcdef', $field ), 'maxlength' );
		$this->assertTrue( $t->validate( 'abcde', $field ) );
		$this->assertTrue( $t->validate( '', array( 'label' => 'x', 'required' => false ) ) );
	}

	public function test_multibyte_maxlength_counts_characters(): void {
		$this->assertTrue( ( new TextField() )->validate( 'ééééé', array( 'label' => 'x', 'maxlength' => 5 ) ) );
	}

	public function test_number_sanitize_and_validate(): void {
		$n     = new NumberField();
		$field = array( 'label' => 'Qty', 'min' => 1, 'max' => 10 );
		$this->assertSame( 5, $n->sanitize( ' 5 ', $field ) );
		$this->assertSame( 2.5, $n->sanitize( '2.5', $field ) );
		$this->assertSame( 'abc', $n->sanitize( 'abc', $field ) );
		$this->assertIsString( $n->validate( 'abc', $field ) );
		$this->assertIsString( $n->validate( 0, $field ) );
		$this->assertIsString( $n->validate( 11, $field ) );
		$this->assertTrue( $n->validate( 10, $field ) );
		$this->assertTrue( $n->validate( '', $field ), 'empty is fine when not required' );
		$this->assertIsString( $n->validate( '', array( 'label' => 'Qty', 'required' => true ) ) );
	}

	public function test_number_zero_is_not_empty_for_required(): void {
		$this->assertTrue( ( new NumberField() )->validate( 0, array( 'label' => 'x', 'required' => true ) ) );
	}

	public function test_number_format_returns_numeric(): void {
		$n = new NumberField();
		$this->assertSame( 7, $n->format( '7', array() ) );
		$this->assertSame( '', $n->format( '', array() ) );
	}

	public function test_textarea_format_br(): void {
		$t = new TextareaField();
		$this->assertSame( "a<br />\nb", $t->format( "a\nb", array( 'new_lines' => 'br' ) ) );
		$this->assertSame( "a\nb", $t->format( "a\nb", array( 'new_lines' => '' ) ) );
	}

	public function test_defaults_include_schema_defaults(): void {
		$d = ( new TextareaField() )->defaults();
		$this->assertSame( 4, $d['rows'] );
		$this->assertArrayHasKey( 'default_value', $d );
		$this->assertArrayHasKey( 'placeholder', $d );
	}

	public function test_registry_has_builtin_types_and_rejects_bad_class(): void {
		$r = FieldTypeRegistry::instance();
		$this->assertTrue( $r->has( 'text' ) );
		$this->assertNull( $r->get( 'nope' ) );
		$this->expectException( \InvalidArgumentException::class );
		$r->register( \stdClass::class );
	}

	public function test_validator_collects_errors_and_skips_absent_fields(): void {
		$fields = array(
			array( 'key' => 'field_aaa111', 'name' => 'a', 'label' => 'A', 'type' => 'text', 'required' => true ),
			array( 'key' => 'field_bbb222', 'name' => 'b', 'label' => 'B', 'type' => 'number', 'min' => 5 ),
			array( 'key' => 'field_ccc333', 'name' => 'c', 'label' => 'C', 'type' => 'text' ),
			array( 'key' => 'field_ddd444', 'name' => 'd', 'label' => 'D', 'type' => 'text' ),
		);
		$out = FieldValidator::process( $fields, array( 'field_aaa111' => '', 'field_bbb222' => '3', 'field_ccc333' => ' ok ' ) );
		$this->assertSame( array( 'field_aaa111', 'field_bbb222' ), array_keys( $out['errors'] ) );
		$this->assertSame( array( 'field_ccc333' ), array_keys( $out['values'] ) );
		$this->assertSame( 'ok', $out['values']['field_ccc333']['value'] );
	}
}
