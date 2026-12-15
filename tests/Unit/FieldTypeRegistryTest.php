<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\AbstractField;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use PHPUnit\Framework\TestCase;

final class FieldTypeRegistryTest extends TestCase {

	protected function setUp(): void {
		FieldTypeRegistry::reset();
	}

	public function test_every_built_in_slug_matches_what_its_class_reports(): void {
		foreach ( FieldTypeRegistry::BUILT_IN as $slug => $class ) {
			$this->assertTrue( is_subclass_of( $class, AbstractField::class ), $class );
			$this->assertSame( $slug, ( new $class() )->type(), "$class is registered as \"$slug\" but reports a different slug" );
		}
		$this->assertCount( 35, FieldTypeRegistry::BUILT_IN );
	}

	public function test_no_type_class_is_loaded_until_it_is_used(): void {
		// Run in a separate process so classes loaded by earlier tests do not hide the effect.
		$php  = escapeshellarg( PHP_BINARY );
		$code = <<<'PHP'
			define( 'ABSPATH', '/' );
			require '%ROOT%/vendor/autoload.php';
			$before = count( array_filter( get_declared_classes(), fn( $c ) => str_contains( $c, 'Fields\\Types\\' ) ) );
			$r = Nsol\CustomFields\Fields\FieldTypeRegistry::instance();
			$after_construct = count( array_filter( get_declared_classes(), fn( $c ) => str_contains( $c, 'Fields\\Types\\' ) ) );
			$has = $r->has( 'repeater' );
			$after_has = count( array_filter( get_declared_classes(), fn( $c ) => str_contains( $c, 'Fields\\Types\\' ) ) );
			$r->get( 'text' );
			$after_get = array_values( array_filter( get_declared_classes(), fn( $c ) => str_contains( $c, 'Fields\\Types\\' ) ) );
			echo json_encode( array( $before, $after_construct, $after_has, count( $after_get ), $after_get ) );
			PHP;
		$code   = str_replace( '%ROOT%', dirname( __DIR__, 2 ), $code );
		$output = shell_exec( $php . ' -r ' . escapeshellarg( $code ) );
		$data   = json_decode( (string) $output, true );
		$this->assertIsArray( $data, (string) $output );
		$this->assertSame( 0, $data[0] );
		$this->assertSame( 0, $data[1], 'creating the registry loads no type class' );
		$this->assertSame( 0, $data[2], 'asking whether a type exists loads nothing' );
		$this->assertSame( 1, $data[3], 'using one type loads only that class' );
		$this->assertSame( array( 'Nsol\\CustomFields\\Fields\\Types\\TextField' ), $data[4] );
	}

	public function test_get_has_and_all(): void {
		$r = FieldTypeRegistry::instance();
		$this->assertTrue( $r->has( 'flexible_content' ) );
		$this->assertFalse( $r->has( 'nope' ) );
		$this->assertNull( $r->get( 'nope' ) );
		$this->assertSame( 'repeater', $r->get( 'repeater' )->type() );
		$this->assertSame( $r->get( 'text' ), $r->get( 'text' ), 'one instance per type' );
		$this->assertSame( array_keys( FieldTypeRegistry::BUILT_IN ), array_keys( $r->all() ) );
	}
}
