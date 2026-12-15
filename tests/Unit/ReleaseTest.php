<?php
declare( strict_types=1 );

namespace Nsol\CustomFields\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Things that must be true before a ZIP is built: one version everywhere, the required files, a readable readme. */
final class ReleaseTest extends TestCase {

	private static function root(): string {
		return dirname( __DIR__, 2 );
	}

	private static function read( string $file ): string {
		return (string) file_get_contents( self::root() . '/' . $file );
	}

	public function test_the_version_is_the_same_everywhere(): void {
		$header = self::read( 'nsol-custom-fields.php' );
		preg_match( '/^ \* Version:\s*(\S+)/m', $header, $h );
		preg_match( "/define\( 'NSOL_CF_VERSION', '([^']+)' \)/", $header, $c );
		preg_match( '/^Stable tag:\s*(\S+)/m', self::read( 'readme.txt' ), $r );
		preg_match( '/^## (\S+)/m', self::read( 'CHANGELOG.md' ), $l );
		$package = json_decode( self::read( 'package.json' ), true );

		$this->assertNotEmpty( $h[1] ?? '' );
		$this->assertSame( $h[1], $c[1] ?? '', 'plugin header and NSOL_CF_VERSION' );
		$this->assertSame( $h[1], $r[1] ?? '', 'readme.txt Stable tag' );
		$this->assertSame( $h[1], $l[1] ?? '', 'top entry of CHANGELOG.md' );
		$this->assertSame( $h[1], $package['version'], 'package.json' );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $h[1] );
		$this->assertStringContainsString( "= {$h[1]} =", self::read( 'readme.txt' ), 'readme.txt changelog entry' );
	}

	public function test_requirements_agree_between_header_readme_and_constants(): void {
		$header = self::read( 'nsol-custom-fields.php' );
		$readme = self::read( 'readme.txt' );
		foreach ( array( 'Requires at least' => 'NSOL_CF_MIN_WP', 'Requires PHP' => 'NSOL_CF_MIN_PHP' ) as $label => $const ) {
			preg_match( '/' . $label . ':\s*(\S+)/', $header, $h );
			preg_match( '/^' . $label . ':\s*(\S+)/m', $readme, $r );
			preg_match( "/define\( '$const', '([^']+)' \)/", $header, $c );
			$this->assertSame( $h[1], $r[1] ?? '', "$label: header vs readme" );
			$this->assertSame( $h[1], $c[1] ?? '', "$label: header vs $const" );
		}
	}

	public function test_the_readme_has_what_wordpress_org_reads(): void {
		$readme = self::read( 'readme.txt' );
		$this->assertMatchesRegularExpression( '/^=== .+ ===/', $readme );
		foreach ( array( 'Contributors', 'Tags', 'Requires at least', 'Tested up to', 'Requires PHP', 'Stable tag', 'License' ) as $field ) {
			$this->assertMatchesRegularExpression( "/^$field: .+/m", $readme, $field );
		}
		foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'Changelog' ) as $section ) {
			$this->assertStringContainsString( "== $section ==", $readme );
		}
		preg_match( '/^Tags: (.+)$/m', $readme, $t );
		$this->assertLessThanOrEqual( 5, count( explode( ',', $t[1] ) ), 'WordPress.org reads at most five tags' );
		$short = trim( explode( "\n", trim( (string) preg_replace( '/^.*?^License URI:.*?\n/ms', '', $readme ) ) )[0] );
		$this->assertLessThanOrEqual( 150, strlen( $short ), 'the short description is limited to 150 characters' );
		$this->assertStringContainsString( 'GPL', self::read( 'nsol-custom-fields.php' ) );
	}

	public function test_licence_and_release_files_exist(): void {
		foreach ( array( 'LICENSE', 'readme.txt', 'CHANGELOG.md', 'NOTICES.md', 'uninstall.php', 'languages/nsol-custom-fields.pot', '.distignore', 'bin/build-zip.sh' ) as $file ) {
			$this->assertFileExists( self::root() . '/' . $file );
		}
		$this->assertStringContainsString( 'GNU GENERAL PUBLIC LICENSE', self::read( 'LICENSE' ) );
		$this->assertStringContainsString( 'Version 2, June 1991', self::read( 'LICENSE' ) );
	}

	public function test_the_distribution_excludes_development_files_but_not_runtime_files(): void {
		$ignore = array_filter( array_map( 'trim', explode( "\n", self::read( '.distignore' ) ) ) );
		foreach ( array( 'node_modules', 'vendor', 'tests', 'bin', 'assets/src', 'composer.json', 'package.json', 'phpunit.xml.dist', '.git' ) as $dev ) {
			$this->assertContains( $dev, $ignore, "$dev must not be shipped" );
		}
		foreach ( array( 'src', 'build', 'includes', 'assets/css', 'languages', 'docs', 'uninstall.php', 'readme.txt', 'LICENSE' ) as $runtime ) {
			$this->assertNotContains( $runtime, $ignore, "$runtime is needed at runtime or by users" );
		}
	}

	public function test_every_script_the_plugin_loads_is_built_and_every_doc_it_links_exists(): void {
		$package = self::read( 'package.json' );
		preg_match( '/"build": "wp-scripts build ([^"]+) --output-path/', $package, $m );
		foreach ( explode( ' ', $m[1] ) as $entry ) {
			$name = basename( $entry, '.js' );
			$this->assertFileExists( self::root() . "/build/$name.js", "build/$name.js" );
			$this->assertFileExists( self::root() . "/build/$name.asset.php" );
		}
		foreach ( array( 'readme.txt', 'CHANGELOG.md', 'docs/USER-GUIDE.md', 'docs/INSTALLATION.md', 'docs/TROUBLESHOOTING.md', 'docs/BLOCKS.md' ) as $doc ) {
			preg_match_all( '/`(docs\/[A-Za-z0-9_\-\/]+\.(?:md|php))`/', self::read( $doc ), $links );
			foreach ( $links[1] as $link ) {
				$this->assertFileExists( self::root() . '/' . $link, "$doc mentions $link" );
			}
		}
	}

	public function test_field_type_reference_lists_every_registered_type(): void {
		$doc   = self::read( 'docs/FIELD-TYPES.md' );
		$slugs = array_keys( \Nsol\CustomFields\Fields\FieldTypeRegistry::BUILT_IN );
		foreach ( $slugs as $slug ) {
			$this->assertStringContainsString( "`$slug`", $doc, "docs/FIELD-TYPES.md lacks $slug (run bin/generate-field-docs.php)" );
		}
		$this->assertStringContainsString( count( $slugs ) . ' field types', $doc );
	}
}
