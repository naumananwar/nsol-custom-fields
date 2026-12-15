<?php
declare( strict_types=1 );

namespace Nsol\CustomFields\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The plugin declares PHP 8.1. This scans the source for syntax and functions that arrived later (8.2 - 8.4), because
 * the test machine usually runs a newer PHP and would not notice.
 */
final class CompatibilityTest extends TestCase {

	/** @return array<string,string> */
	private static function sources(): array {
		$root = dirname( __DIR__, 2 );
		$out  = array();
		$it   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$out[ str_replace( $root . '/', '', $file->getPathname() ) ] = (string) file_get_contents( $file->getPathname() );
			}
		}
		$out['nsol-custom-fields.php'] = (string) file_get_contents( $root . '/nsol-custom-fields.php' );
		return $out;
	}

	/** Remove comments and string literals so only code is matched. */
	private static function code( string $source ): string {
		$code = '';
		foreach ( token_get_all( $source ) as $t ) {
			if ( is_array( $t ) ) {
				if ( in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
					continue;
				}
				$code .= $t[1];
			} else {
				$code .= $t;
			}
		}
		return $code;
	}

	public function test_no_syntax_or_functions_newer_than_php_8_1(): void {
		$rules = array(
			'readonly class (8.2)'              => '/\breadonly\s+(final\s+)?class\b/',
			'#[\Override] (8.3)'                => '/#\[\s*\\\\?Override\b/',
			'typed class constants (8.3)'       => '/\bconst\s+(int|string|bool|array|float|\?\w+|self|mixed)\s+[A-Z_][A-Z0-9_]*\s*=/',
			'dynamic class constant fetch (8.3)' => '/::\{\s*\$/',
			'json_validate (8.3)'               => '/\bjson_validate\s*\(/',
			'array_find / any / all (8.4)'      => '/\barray_(find|find_key|any|all)\s*\(/',
			'mb_trim / mb_ucfirst (8.4)'        => '/\bmb_(trim|ltrim|rtrim|ucfirst|lcfirst)\s*\(/',
			'property hooks / asymmetric (8.4)' => '/\b(public|protected|private)\s*\(set\)/',
			'new without parentheses (8.4)'     => '/\(\s*new\s+[A-Za-z_\\\\]+\s*\)\s*->\s*\w+\s*(?!\()/',
			'Random\\ extension (8.2)'          => '/\bRandom\\\\(Randomizer|Engine)/',
			'str_increment (8.3)'               => '/\bstr_(increment|decrement)\s*\(/',
			'mysqli_execute_query (8.2)'        => '/\bmysqli_execute_query\s*\(/',
			'ini_parse_quantity (8.2)'          => '/\bini_parse_quantity\s*\(/',
		);
		$found = array();
		foreach ( self::sources() as $path => $source ) {
			$code = self::code( $source );
			foreach ( $rules as $label => $regex ) {
				if ( preg_match( $regex, $code ) ) {
					$found[] = "$path: $label";
				}
			}
		}
		$this->assertSame( array(), $found, "Requires PHP 8.1, but uses:\n" . implode( "\n", $found ) );
	}

	public function test_scanner_notices_what_it_should(): void {
		$code = self::code( '<?php readonly class A { const string X = "a"; } $x = array_find($a, $f);' );
		$this->assertMatchesRegularExpression( '/\breadonly\s+(final\s+)?class\b/', $code );
		$this->assertMatchesRegularExpression( '/\bconst\s+(int|string)\s+[A-Z_]+\s*=/', $code );
		$this->assertMatchesRegularExpression( '/\barray_(find)\s*\(/', $code );
		$this->assertDoesNotMatchRegularExpression( '/\barray_find\s*\(/', self::code( '<?php // array_find( in a comment ' . "\n" . '$s = "array_find(";' ) );
	}

	public function test_declared_versions_agree(): void {
		$root   = dirname( __DIR__, 2 );
		$header = (string) file_get_contents( $root . '/nsol-custom-fields.php' );
		$this->assertMatchesRegularExpression( '/Requires PHP:\s+8\.1\b/', $header );
		$this->assertMatchesRegularExpression( '/Requires at least:\s+6\.5\b/', $header );
		$composer = json_decode( (string) file_get_contents( $root . '/composer.json' ), true );
		$this->assertSame( '>=8.1', $composer['require']['php'] );
	}

	public function test_every_blog_switch_is_restored_even_when_the_work_throws(): void {
		$bad = array();
		foreach ( self::sources() as $path => $source ) {
			$code = self::code( $source );
			if ( ! str_contains( $code, 'switch_to_blog' ) ) {
				continue;
			}
			$switches = preg_match_all( '/switch_to_blog\(/', $code );
			$guarded  = preg_match_all( '/switch_to_blog\([^;]*;\s*try\s*\{[^}]*\}\s*finally\s*\{\s*restore_current_blog\(\);/s', $code );
			if ( $switches !== $guarded ) {
				$bad[] = "$path: $switches switches, $guarded guarded by try/finally";
			}
		}
		$this->assertSame( array(), $bad, 'A failure inside a switched site would leave every later query on the wrong site.' );
	}
}
