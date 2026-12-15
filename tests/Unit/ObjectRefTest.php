<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Storage\ObjectRef;
use PHPUnit\Framework\TestCase;

final class ObjectRefTest extends TestCase {

	/**
	 * @dataProvider provide_refs
	 */
	public function test_parse( $input, ?string $expected ): void {
		$ref = ObjectRef::from( $input );
		$this->assertSame( $expected, null === $ref ? null : (string) $ref );
	}

	public static function provide_refs(): array {
		return array(
			'int'         => array( 12, 'post_12' ),
			'digits'      => array( '12', 'post_12' ),
			'post_'       => array( 'post_12', 'post_12' ),
			'user'        => array( 'user_5', 'user_5' ),
			'term'        => array( 'term_9', 'term_9' ),
			'comment'     => array( 'comment_3', 'comment_3' ),
			'option'      => array( 'option', 'option' ),
			'options'     => array( 'options', 'option' ),
			'zero'        => array( 0, null ),
			'negative'    => array( -4, null ),
			'zero string' => array( '0', null ),
			'leading 0'   => array( 'user_05', null ),
			'unknown'     => array( 'widget_3', null ),
			'array'       => array( array( 1 ), null ),
			'injection'   => array( "user_5'; DROP", null ),
		);
	}

	public function test_option_ref_has_no_id(): void {
		$this->assertSame( 0, ObjectRef::parse( 'option' )->id );
	}

	public function test_an_object_ref_passes_through_unchanged(): void {
		$ref = new ObjectRef( ObjectRef::USER, 5 );
		$this->assertSame( $ref, ObjectRef::from( $ref ) );
	}
}
