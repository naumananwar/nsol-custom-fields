<?php
declare( strict_types=1 );

namespace Nsol\CustomFields\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * docs/HOOKS.md is the list of extension points. It must not drift from the code: every `nsol/` action or filter the code
 * fires has a section, and every section is a hook that is fired.
 */
final class HooksDocumentationTest extends TestCase {

	/** @return string[] */
	private static function fired(): array {
		$root  = dirname( __DIR__, 2 );
		$names = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			if ( preg_match_all( '/\b(?:apply_filters|do_action)(?:_ref_array)?\(\s*([\'"])(nsol\/[A-Za-z0-9_\/]+)\1/', (string) file_get_contents( $file->getPathname() ), $m ) ) {
				$names = array_merge( $names, $m[2] );
			}
		}
		$names = array_unique( $names );
		sort( $names );
		return $names;
	}

	/** @return string[] */
	private static function documented(): array {
		$doc = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/HOOKS.md' );
		preg_match_all( '/^### `(nsol\/[^`]+)`/m', $doc, $m );
		$names = array_unique( $m[1] );
		sort( $names );
		return $names;
	}

	public function test_every_hook_the_code_fires_is_documented(): void {
		$this->assertGreaterThanOrEqual( 20, count( self::fired() ), 'The scan found too few hooks; it is probably broken.' );
		$this->assertSame( array(), array_values( array_diff( self::fired(), self::documented() ) ), 'Fired but not in docs/HOOKS.md' );
	}

	public function test_every_documented_hook_is_fired(): void {
		$this->assertSame( array(), array_values( array_diff( self::documented(), self::fired() ) ), 'In docs/HOOKS.md but never fired' );
	}

	public function test_each_section_says_whether_it_is_an_action_or_a_filter(): void {
		$doc = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/HOOKS.md' );
		foreach ( self::documented() as $name ) {
			$this->assertMatchesRegularExpression( '/### `' . preg_quote( $name, '/' ) . '`\n(Action|Filter)\./', $doc, "$name needs 'Action.' or 'Filter.' on the line after its heading" );
		}
	}

	public function test_the_scanner_would_notice_an_undocumented_hook(): void {
		$code = "<?php apply_filters( 'nsol/brand_new_hook', \$x ); do_action( \"nsol/other\" );";
		preg_match_all( '/\b(?:apply_filters|do_action)(?:_ref_array)?\(\s*([\'"])(nsol\/[A-Za-z0-9_\/]+)\1/', $code, $m );
		$this->assertSame( array( 'nsol/brand_new_hook', 'nsol/other' ), $m[2] );
		$this->assertNotContains( 'nsol/brand_new_hook', self::documented() );
	}
}
