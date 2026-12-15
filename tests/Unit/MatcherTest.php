<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Location\Matcher;
use PHPUnit\Framework\TestCase;

final class MatcherTest extends TestCase {

	private function rule( string $param, string $value, string $op = '==' ): array {
		return array( 'param' => $param, 'operator' => $op, 'value' => $value );
	}

	public function test_empty_location_never_matches(): void {
		$this->assertFalse( Matcher::matches( array(), array( 'post_type' => 'post' ) ) );
		$this->assertFalse( Matcher::matches( array( array() ), array( 'post_type' => 'post' ) ) );
	}

	public function test_single_rule(): void {
		$loc = array( array( $this->rule( 'post_type', 'page' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_type' => 'page' ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_type' => 'post' ) ) );
	}

	public function test_not_equal(): void {
		$loc = array( array( $this->rule( 'post_type', 'page', '!=' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_type' => 'post' ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_type' => 'page' ) ) );
	}

	public function test_and_within_group(): void {
		$loc = array( array( $this->rule( 'post_type', 'page' ), $this->rule( 'page_template', 'tpl.php' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_type' => 'page', 'page_template' => 'tpl.php' ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_type' => 'page', 'page_template' => 'default' ) ) );
	}

	public function test_or_between_groups(): void {
		$loc = array(
			array( $this->rule( 'post_type', 'page' ) ),
			array( $this->rule( 'post_type', 'product' ) ),
		);
		$this->assertTrue( Matcher::matches( $loc, array( 'post_type' => 'product' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_type' => 'page' ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_type' => 'post' ) ) );
	}

	public function test_list_context_values(): void {
		$loc = array( array( $this->rule( 'post_category', '5' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_categories' => array( '3', '5' ) ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_categories' => array( '3' ) ) ) );
		$neg = array( array( $this->rule( 'post_category', '5', '!=' ) ) );
		$this->assertTrue( Matcher::matches( $neg, array( 'post_categories' => array( '3' ) ) ) );
	}

	public function test_missing_context_key_equals_is_false_not_equals_is_true(): void {
		$this->assertFalse( Matcher::matches( array( array( $this->rule( 'page_type', 'front_page' ) ) ), array( 'post_type' => 'post' ) ) );
		$this->assertTrue( Matcher::matches( array( array( $this->rule( 'page_type', 'front_page', '!=' ) ) ), array( 'post_type' => 'post' ) ) );
	}

	public function test_post_id_compares_as_string(): void {
		$loc = array( array( $this->rule( 'post_id', '42' ) ) );
		$this->assertTrue( Matcher::matches( $loc, array( 'post_id' => 42 ) ) );
		$this->assertFalse( Matcher::matches( $loc, array( 'post_id' => 43 ) ) );
	}

	public function test_unknown_param_never_matches(): void {
		$this->assertFalse( Matcher::matches( array( array( $this->rule( 'nope', 'x' ) ) ), array( 'nope' => 'x' ) ) );
	}

	public function test_normalize_accepts_valid_and_drops_empty_groups(): void {
		list( $out, $err ) = Matcher::normalize( array( array( $this->rule( 'post_type', 'page' ) ), array(), 'junk' ) );
		$this->assertNull( $err );
		$this->assertCount( 1, $out );
		$this->assertSame( 'page', $out[0][0]['value'] );
	}

	public function test_normalize_rejects_unknown_param_and_operator(): void {
		list( , $err ) = Matcher::normalize( array( array( $this->rule( 'bogus', 'x' ) ) ) );
		$this->assertNotNull( $err );
		list( , $err ) = Matcher::normalize( array( array( $this->rule( 'post_type', 'x', '>' ) ) ) );
		$this->assertNotNull( $err );
	}

	public function test_normalize_strips_markup_from_values(): void {
		list( $out ) = Matcher::normalize( array( array( $this->rule( 'post_type', '<b>page</b>' ) ) ) );
		$this->assertSame( 'page', $out[0][0]['value'] );
	}
}
