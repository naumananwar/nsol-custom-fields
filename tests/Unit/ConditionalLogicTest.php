<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\ConditionalLogic;
use Nsol\CustomFields\Fields\FieldValidator;
use PHPUnit\Framework\TestCase;

final class ConditionalLogicTest extends TestCase {

	private static function fixtures(): array {
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/conditional-cases.json' ), true );
	}

	public static function rule_cases(): array {
		$out = array();
		foreach ( self::fixtures()['rules'] as $i => $case ) {
			$out[ sprintf( '#%d %s %s', $i, $case['op'], json_encode( $case['actual'] ) ) ] = array( $case['op'], $case['actual'], $case['expected'], $case['result'] );
		}
		return $out;
	}

	/**
	 * @dataProvider rule_cases
	 */
	public function test_rule_matches_fixture( string $op, $actual, string $expected, bool $result ): void {
		$this->assertSame( $result, ConditionalLogic::rule_matches( $op, $actual, $expected ) );
	}

	public static function visibility_cases(): array {
		$out = array();
		foreach ( self::fixtures()['visibility'] as $case ) {
			$out[ $case['name'] ] = array( $case['fields'], $case['values'], $case['visible'] );
		}
		return $out;
	}

	/**
	 * @dataProvider visibility_cases
	 */
	public function test_visibility_fixture( array $fields, array $values, array $expected ): void {
		$this->assertSame( $expected, FieldValidator::visibility( $fields, $values ) );
	}

	public function test_normalize_accepts_valid_logic_and_drops_empties(): void {
		list( $logic, $err ) = ConditionalLogic::normalize(
			array(
				array( array( 'field' => 'field_abc123', 'operator' => '==', 'value' => 'x' ) ),
				array(),
				'junk',
			)
		);
		$this->assertNull( $err );
		$this->assertCount( 1, $logic );
		$this->assertSame( 'x', $logic[0][0]['value'] );
	}

	public function test_normalize_non_array_is_empty(): void {
		$this->assertSame( array( array(), null ), ConditionalLogic::normalize( false ) );
		$this->assertSame( array( array(), null ), ConditionalLogic::normalize( '' ) );
	}

	public function test_normalize_rejects_bad_field_operator_and_pattern(): void {
		list( , $e1 ) = ConditionalLogic::normalize( array( array( array( 'field' => 'nope', 'operator' => '==', 'value' => '' ) ) ) );
		list( , $e2 ) = ConditionalLogic::normalize( array( array( array( 'field' => 'group_abc123', 'operator' => '==', 'value' => '' ) ) ) );
		list( , $e3 ) = ConditionalLogic::normalize( array( array( array( 'field' => 'field_abc123', 'operator' => '>', 'value' => '' ) ) ) );
		list( , $e4 ) = ConditionalLogic::normalize( array( array( array( 'field' => 'field_abc123', 'operator' => '==pattern', 'value' => '(' ) ) ) );
		$this->assertNotNull( $e1 );
		$this->assertNotNull( $e2 );
		$this->assertNotNull( $e3 );
		$this->assertNotNull( $e4 );
	}

	public function test_referenced_keys_are_unique(): void {
		$logic = array(
			array( array( 'field' => 'field_a', 'operator' => '==', 'value' => '1' ), array( 'field' => 'field_b', 'operator' => '==', 'value' => '1' ) ),
			array( array( 'field' => 'field_a', 'operator' => '!=', 'value' => '2' ) ),
		);
		$this->assertSame( array( 'field_a', 'field_b' ), ConditionalLogic::referenced_keys( $logic ) );
	}

	public function test_empty_logic_is_always_visible(): void {
		$this->assertTrue( ConditionalLogic::is_visible( array(), array() ) );
	}

	/* ---- the validator honours visibility ---- */

	private function fields(): array {
		return array(
			array( 'key' => 'field_aaa111', 'name' => 'a', 'label' => 'A', 'type' => 'text', 'conditional_logic' => array() ),
			array( 'key' => 'field_bbb222', 'name' => 'b', 'label' => 'B', 'type' => 'text', 'required' => true, 'conditional_logic' => array( array( array( 'field' => 'field_aaa111', 'operator' => '==', 'value' => 'x' ) ) ) ),
		);
	}

	public function test_hidden_required_field_is_neither_validated_nor_saved(): void {
		$out = FieldValidator::process( $this->fields(), array( 'field_aaa111' => 'y', 'field_bbb222' => '' ) );
		$this->assertSame( array(), $out['errors'] );
		$this->assertSame( array( 'field_aaa111' ), array_keys( $out['values'] ) );
	}

	public function test_visible_required_field_is_validated(): void {
		$out = FieldValidator::process( $this->fields(), array( 'field_aaa111' => 'x', 'field_bbb222' => '' ) );
		$this->assertArrayHasKey( 'field_bbb222', $out['errors'] );
	}

	public function test_stored_values_fill_in_for_fields_missing_from_input(): void {
		$existing = static fn( array $field ) => 'field_aaa111' === $field['key'] ? 'x' : null;
		$out      = FieldValidator::process( $this->fields(), array( 'field_bbb222' => '' ), null, $existing );
		$this->assertArrayHasKey( 'field_bbb222', $out['errors'], 'rule sees stored "x" so B is visible and required' );
	}

	public function test_fields_in_a_hidden_tab_are_skipped(): void {
		$fields = array(
			array( 'key' => 'field_aaa111', 'name' => 'a', 'label' => 'A', 'type' => 'text', 'conditional_logic' => array() ),
			array( 'key' => 'field_ttt111', 'name' => 't', 'label' => 'T', 'type' => 'tab', 'conditional_logic' => array( array( array( 'field' => 'field_aaa111', 'operator' => '==', 'value' => 'show' ) ) ) ),
			array( 'key' => 'field_ccc333', 'name' => 'c', 'label' => 'C', 'type' => 'text', 'required' => true, 'conditional_logic' => array() ),
		);
		$hidden  = FieldValidator::process( $fields, array( 'field_aaa111' => 'no', 'field_ccc333' => '' ) );
		$visible = FieldValidator::process( $fields, array( 'field_aaa111' => 'show', 'field_ccc333' => '' ) );
		$this->assertSame( array(), $hidden['errors'] );
		$this->assertArrayHasKey( 'field_ccc333', $visible['errors'] );
	}

	public function test_presentational_fields_never_produce_values(): void {
		$fields = array(
			array( 'key' => 'field_mmm111', 'name' => 'm', 'label' => 'M', 'type' => 'message', 'conditional_logic' => array() ),
		);
		$out = FieldValidator::process( $fields, array( 'field_mmm111' => 'tampered' ) );
		$this->assertSame( array(), $out['values'] );
		$this->assertSame( array(), $out['errors'] );
	}
}
