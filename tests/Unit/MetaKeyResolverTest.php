<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Storage\MetaKeyResolver as R;
use PHPUnit\Framework\TestCase;

final class MetaKeyResolverTest extends TestCase {

	public function test_reference_key_matches_acf_convention(): void {
		$this->assertSame( '_hero_title', R::reference_key( 'hero_title' ) );
	}

	public function test_is_reference_key(): void {
		$this->assertTrue( R::is_reference_key( '_hero_title' ) );
		$this->assertFalse( R::is_reference_key( 'hero_title' ) );
		$this->assertFalse( R::is_reference_key( '__wp_internal' ) );
		$this->assertFalse( R::is_reference_key( '_' ) );
		$this->assertFalse( R::is_reference_key( '' ) );
	}

	public function test_repeater_row_and_group_keys(): void {
		$this->assertSame( 'slides_2_caption', R::row_key( 'slides', 2, 'caption' ) );
		$this->assertSame( 'slides_0_items_3_label', R::row_key( R::row_key( 'slides', 0, 'items' ), 3, 'label' ) );
		$this->assertSame( 'slides_0_x', R::row_key( 'slides', -5, 'x' ), 'negative index is clamped' );
		$this->assertSame( 'address_city', R::group_key( 'address', 'city' ) );
	}

	public function test_option_name_prefix(): void {
		$this->assertSame( 'nsol_opt_footer_text', R::option_name( 'footer_text' ) );
	}

	public function test_key_validation(): void {
		$this->assertTrue( R::is_valid_key( 'field_5f3e2a1b9c8d7' ) );
		$this->assertTrue( R::is_valid_key( 'group_5f3e2a1b9c8d7' ) );
		$this->assertFalse( R::is_valid_key( 'field_' ) );
		$this->assertFalse( R::is_valid_key( 'post_5f3e2a1b9c8d7' ) );
		$this->assertFalse( R::is_valid_key( 'field_ABC123456' ) );
		$this->assertFalse( R::is_valid_key( "field_abcdef1';--" ) );
	}

	public function test_name_validation(): void {
		$this->assertTrue( R::is_valid_name( 'hero_title' ) );
		$this->assertTrue( R::is_valid_name( 'Hero-Title2' ) );
		$this->assertFalse( R::is_valid_name( '_hidden' ) );
		$this->assertFalse( R::is_valid_name( '9lives' ) );
		$this->assertFalse( R::is_valid_name( 'has space' ) );
		$this->assertFalse( R::is_valid_name( '' ) );
	}

	public function test_generated_keys_are_valid_and_unique(): void {
		$seen = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$field = R::generate_key( 'field' );
			$this->assertTrue( R::is_valid_key( $field ), $field );
			$this->assertStringStartsWith( 'field_nsol', $field );
			$seen[ $field ] = true;
		}
		$this->assertCount( 200, $seen );
		$this->assertStringStartsWith( 'group_nsol', R::generate_key( 'group' ) );
	}

	public function test_generate_key_rejects_unknown_type(): void {
		$this->expectException( \InvalidArgumentException::class );
		R::generate_key( 'widget' );
	}
}
