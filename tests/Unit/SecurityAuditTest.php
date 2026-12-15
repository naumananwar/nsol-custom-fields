<?php
namespace Nsol\CustomFields\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A static security audit of the plugin's source, kept as a test so it keeps holding as the code grows.
 *
 * Each rule is something that, if it appeared, would need a person to look at it. The allowlists say where it is
 * already known to be fine and why; adding to an allowlist is the review.
 */
final class SecurityAuditTest extends TestCase {

	private const ROOT = __DIR__ . '/../../src';

	/** @return array<string,string> relative path => source */
	private static function sources(): array {
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$out[ str_replace( realpath( self::ROOT ) . '/', '', $file->getRealPath() ) ] = (string) file_get_contents( $file->getRealPath() );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Real calls of the named functions (not methods, not declarations, not comments or strings).
	 *
	 * @param string[] $names Function names (lower case).
	 * @return array<int,string> line => name
	 */
	private static function calls( string $code, array $names ): array {
		$tokens = token_get_all( $code );
		$found  = array();
		$prev   = null;
		foreach ( $tokens as $i => $t ) {
			if ( is_array( $t ) && T_STRING === $t[0] && in_array( strtolower( $t[1] ), $names, true ) ) {
				$next = $i + 1;
				while ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && T_WHITESPACE === $tokens[ $next ][0] ) {
					++$next;
				}
				$member = is_array( $prev ) && in_array( $prev[0], array( T_FUNCTION, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_NEW ), true );
				if ( isset( $tokens[ $next ] ) && '(' === $tokens[ $next ] && ! $member ) {
					$found[ $t[2] ] = strtolower( $t[1] );
				}
			}
			if ( ! is_array( $t ) || T_WHITESPACE !== $t[0] ) {
				$prev = $t;
			}
		}
		return $found;
	}

	/**
	 * @param string[]            $names     Functions to look for.
	 * @param array<string,string> $allowed  relative path => why it is fine
	 * @return string[] Offending "file:line name".
	 */
	private static function offenders( array $names, array $allowed = array() ): array {
		$bad = array();
		foreach ( self::sources() as $path => $code ) {
			if ( isset( $allowed[ $path ] ) ) {
				continue;
			}
			foreach ( self::calls( $code, $names ) as $line => $name ) {
				$bad[] = "$path:$line $name()";
			}
		}
		return $bad;
	}

	public function test_every_file_refuses_to_run_outside_wordpress(): void {
		$missing = array();
		foreach ( self::sources() as $path => $code ) {
			if ( ! str_contains( $code, "defined( 'ABSPATH' )" ) ) {
				$missing[] = $path;
			}
		}
		$this->assertSame( array(), $missing, 'every file must start with the ABSPATH guard' );
	}

	public function test_no_code_execution_or_shell_access(): void {
		$this->assertSame( array(), self::offenders( array( 'eval', 'assert', 'create_function', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'call_user_func_array_unsafe' ) ) );
		foreach ( self::sources() as $path => $code ) {
			$this->assertStringNotContainsString( '`', preg_replace( '/\'[^\']*\'|"[^"]*"|\/\*.*?\*\/|\/\/[^\n]*/s', '', $code ), "$path uses backticks (shell execution)" );
		}
	}

	public function test_unserialize_never_creates_objects(): void {
		$this->assertSame(
			array(),
			self::offenders( array( 'unserialize' ), array( 'Migration/Serial.php' => 'allowed_classes is false and objects are stripped' ) )
		);
		$serial = self::sources()['Migration/Serial.php'];
		$this->assertStringContainsString( "'allowed_classes' => false", $serial );
		$this->assertSame(
			array( 'Storage/ValueStore.php' ),
			array_keys( array_filter( self::sources(), static fn( $code ) => str_contains( $code, 'maybe_unserialize' ) ) ),
			'maybe_unserialize is used in one place (reference rows WordPress already unserialized)'
		);
	}

	public function test_extract_and_include_are_limited_to_block_templates(): void {
		$this->assertSame( array(), self::offenders( array( 'extract' ), array( 'Blocks/BlockRenderer.php' => 'documented template variables; EXTR_SKIP; path from TemplateResolver' ) ) );
		foreach ( self::sources() as $path => $code ) {
			$includes = 0;
			foreach ( token_get_all( $code ) as $t ) {
				if ( is_array( $t ) && in_array( $t[0], array( T_INCLUDE, T_INCLUDE_ONCE ), true ) ) {
					++$includes;
				}
			}
			$this->assertSame( 'Blocks/BlockRenderer.php' === $path ? 1 : 0, $includes, "$path: only the block renderer may include a file (everything else uses require of build asset manifests)" );
		}
	}

	public function test_files_are_only_read_where_the_path_was_checked(): void {
		$allowed = array(
			'Blocks/JsonBlockLoader.php'  => 'realpath inside the theme folder, size capped',
			'Migration/Sources/JsonSource.php' => 'realpath inside a folder the site offers, size capped, symlinks refused',
			'Admin/Pages/ImportExportPage.php' => 'reads only the temporary file of this request, after is_uploaded_file(), the .json extension and the 5 MB limit',
		);
		$this->assertSame( array(), self::offenders( array( 'file_get_contents', 'fopen', 'file', 'readfile', 'fread', 'fgets', 'glob', 'scandir', 'opendir' ), $allowed + array( 'Migration/Detector.php' => 'counts *.json in folders from the offered list' ) ) );
		$this->assertSame( array(), self::offenders( array( 'file_put_contents', 'fwrite', 'unlink', 'rename', 'copy', 'mkdir', 'rmdir', 'move_uploaded_file', 'wp_handle_upload', 'touch', 'chmod' ) ), 'the plugin writes no files itself' );
	}

	public function test_network_requests_use_the_safe_functions_only(): void {
		$this->assertSame( array(), self::offenders( array( 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_remote_head', 'curl_init', 'curl_exec', 'fsockopen', 'stream_socket_client' ) ) );
	}

	public function test_every_rest_route_has_a_real_permission_callback(): void {
		$routes      = 0;
		$callbacks   = 0;
		$permissive  = array();
		foreach ( self::sources() as $path => $code ) {
			foreach ( self::calls( $code, array( 'register_rest_route' ) ) as $line => $_ ) {
				++$routes;
			}
			$callbacks += substr_count( $code, "'permission_callback'" );
			if ( str_contains( $code, '__return_true' ) ) {
				$permissive[] = $path;
			}
		}
		$this->assertGreaterThan( 15, $routes );
		$this->assertGreaterThanOrEqual( $routes, $callbacks, 'a route without a permission callback would be open to everyone' );
		$this->assertSame( array(), $permissive, '__return_true is never an acceptable permission callback' );
	}

	public function test_sql_with_variables_is_prepared_or_justified(): void {
		$bad = array();
		foreach ( self::sources() as $path => $code ) {
			$lines = explode( "\n", $code );
			foreach ( $lines as $i => $line ) {
				if ( ! preg_match( '/\$wpdb->(query|get_results|get_var|get_col|get_row)\s*\(/', $line ) ) {
					continue;
				}
				$statement = implode( ' ', array_slice( $lines, $i, 6 ) );
				$dynamic   = preg_match( '/\$wpdb->(?:query|get_results|get_var|get_col|get_row)\s*\(\s*[^)]*[\$\{]/', $statement );
				$prepared  = str_contains( $statement, 'prepare' ) || ! $dynamic;
				if ( $dynamic && ! $prepared && ! str_contains( $statement, 'phpcs:ignore' ) ) {
					$bad[] = $path . ':' . ( $i + 1 );
				}
			}
		}
		$this->assertSame( array(), $bad, 'every query that contains a variable is prepared or carries a written justification' );
	}

	public function test_superglobals_are_read_only_where_a_nonce_and_capability_check_exists(): void {
		$allowed = array(
			'Admin/ScreenSupport.php', 'Admin/PostMetabox.php', 'Admin/Screens/MenuItemScreen.php', 'Admin/Pages/SettingsPage.php',
			'Content/OptionsPages.php', 'Integrations/WooCommerce/VariationScreen.php',
			'Admin/Pages/ImportExportPage.php', // Handlers: capability + check_admin_referer() in guard(); render() reads display-only parameters after a capability check.
		);
		$bad = array();
		foreach ( self::sources() as $path => $code ) {
			if ( preg_match( '/\$_(GET|POST|REQUEST|COOKIE|FILES|SERVER)\b/', $code ) && ! in_array( $path, $allowed, true ) ) {
				$bad[] = $path;
			}
		}
		$this->assertSame( array(), $bad );
		// And in those files: nothing is read without being unslashed or cast.
		foreach ( $allowed as $path ) {
			foreach ( explode( "\n", self::sources()[ $path ] ) as $i => $line ) {
				if ( preg_match( '/\$_(GET|POST)\b/', $line ) && ! preg_match( '/wp_unslash|absint|isset\( \$_(GET|POST)\[[^]]+\] \) \? ?\(?(int|absint)|nonce|sanitize_|is_array|is_string/', $line ) && ! str_contains( $line, 'phpcs:ignore' ) ) {
					$this->fail( "$path:" . ( $i + 1 ) . ' reads a superglobal without unslashing or casting it: ' . trim( $line ) );
				}
			}
		}
		$this->addToAssertionCount( 1 );
	}

	public function test_global_functions_are_prefixed(): void {
		$bad = array();
		foreach ( self::sources() as $path => $code ) {
			$tokens = token_get_all( $code );
			$depth  = 0;
			$in_ns  = false;
			foreach ( $tokens as $i => $t ) {
				if ( '{' === $t || ( is_array( $t ) && T_CURLY_OPEN === $t[0] ) || ( is_array( $t ) && T_DOLLAR_OPEN_CURLY_BRACES === $t[0] ) ) {
					++$depth;
				} elseif ( '}' === $t ) {
					--$depth;
				}
				if ( is_array( $t ) && T_FUNCTION === $t[0] && 0 === $depth ) {
					$j = $i + 1;
					while ( isset( $tokens[ $j ] ) && ( ! is_array( $tokens[ $j ] ) || in_array( $tokens[ $j ][0], array( T_WHITESPACE ), true ) || '&' === $tokens[ $j ] ) ) {
						++$j;
					}
					$name = is_array( $tokens[ $j ] ?? null ) ? $tokens[ $j ][1] : '';
					if ( '' !== $name && 0 !== strpos( $name, 'nsol_' ) && ! preg_match( '/^(\(|use)$/', $name ) ) {
						$bad[] = "$path function $name";
					}
				}
			}
		}
		// Functions defined inside `if ( ! function_exists() ) { }` are at depth 1: check those by text.
		foreach ( self::sources() as $path => $code ) {
			if ( preg_match_all( '/function_exists\(\s*[\'"]([^\'"]+)[\'"]/', $code, $m ) ) {
				foreach ( $m[1] as $name ) {
					if ( 0 !== strpos( $name, 'nsol_' ) && preg_match( '/if \( ! function_exists\(\s*\'' . preg_quote( $name, '/' ) . '\'\s*\) \) \{\s*(\/\*\*|function)/', $code ) ) {
						$bad[] = "$path defines $name";
					}
				}
			}
		}
		$this->assertSame( array(), $bad, 'every global function carries the nsol_ prefix so it cannot clash with another plugin' );
	}

	public function test_no_secrets_or_debug_leftovers(): void {
		foreach ( self::sources() as $path => $code ) {
			$this->assertDoesNotMatchRegularExpression( '/\b(var_dump|print_r|var_export|error_log|phpinfo|debug_print_backtrace|xdebug_)\s*\(/', preg_replace( '/\/\*.*?\*\/|\/\/[^\n]*/s', '', $code ), "$path has a debugging call" );
			$this->assertDoesNotMatchRegularExpression( '/(api[_-]?key|secret|password)\s*=>\s*[\'"][A-Za-z0-9]{12,}[\'"]/i', $code, "$path looks like it contains a credential" );
		}
	}
}
