<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Blocks\TemplateResolver;
use Nsol\CustomFields\Location\Matcher;
use Nsol\CustomFields\Location\Rules\AttachmentRule;
use Nsol\CustomFields\Location\Rules\BlockRule;
use Nsol\CustomFields\Location\Rules\CommentRule;
use Nsol\CustomFields\Location\Rules\NavMenuItemRule;
use Nsol\CustomFields\Location\Rules\NavMenuRule;
use Nsol\CustomFields\Location\Rules\OptionsPageRule;
use Nsol\CustomFields\Location\Rules\PostTypeRule;
use Nsol\CustomFields\Location\Rules\TaxonomyRule;
use Nsol\CustomFields\Location\Rules\UserFormRule;
use Nsol\CustomFields\Location\Rules\UserIdRule;
use Nsol\CustomFields\Location\Rules\UserRoleRule;
use Nsol\CustomFields\Storage\MemoryBag;
use PHPUnit\Framework\TestCase;

final class ScreenRulesAndBlocksTest extends TestCase {

	/* ------------------------------------------------------------------ rules and screens */

	public function test_each_screen_rule_matches_only_its_own_screen(): void {
		$cases = array(
			array( new UserRoleRule(), 'user', array( 'user_roles' => array( 'editor', 'author' ) ), 'author' ),
			array( new UserFormRule(), 'user', array( 'user_form' => 'edit' ), 'edit' ),
			array( new UserIdRule(), 'user', array( 'user_id' => 7 ), '7' ),
			array( new TaxonomyRule(), 'term', array( 'taxonomy' => 'genre' ), 'genre' ),
			array( new CommentRule(), 'comment', array( 'comment_type' => 'comment' ), 'comment' ),
			array( new NavMenuRule(), 'nav_menu_item', array( 'nav_menu' => 'primary' ), 'primary' ),
			array( new NavMenuItemRule(), 'nav_menu_item', array( 'nav_menu_item' => 'custom' ), 'custom' ),
			array( new OptionsPageRule(), 'options_page', array( 'options_page' => 'site' ), 'site' ),
			array( new BlockRule(), 'block', array( 'block' => 'acme/hero' ), 'acme/hero' ),
			array( new AttachmentRule(), 'post', array( 'attachment' => 'image/png' ), 'image/png' ),
		);
		$screens = array( 'post', 'user', 'term', 'comment', 'nav_menu_item', 'options_page', 'block' );
		foreach ( $cases as [ $rule, $screen, $ctx, $value ] ) {
			$name = get_class( $rule );
			$this->assertTrue( $rule->matches( '==', $value, $ctx + array( 'screen' => $screen ) ), "$name matches on its screen" );
			$this->assertFalse( $rule->matches( '!=', $value, $ctx + array( 'screen' => $screen ) ), "$name != on its screen" );
			$this->assertTrue( $rule->matches( '!=', 'other-value', $ctx + array( 'screen' => $screen ) ), "$name != other value" );
			foreach ( array_diff( $screens, $rule->screens() ) as $other ) {
				// Neither == nor != may match on a screen the rule does not speak about.
				$this->assertFalse( $rule->matches( '==', $value, $ctx + array( 'screen' => $other ) ), "$name == on $other" );
				$this->assertFalse( $rule->matches( '!=', 'zzz', $ctx + array( 'screen' => $other ) ), "$name != on $other" );
			}
		}
	}

	public function test_post_rules_also_apply_to_blocks_but_not_to_users(): void {
		$rule = new PostTypeRule();
		$this->assertSame( array( 'post', 'block' ), $rule->screens() );
		$this->assertTrue( $rule->matches( '==', 'page', array( 'screen' => 'block', 'post_type' => 'page' ) ) );
		$this->assertTrue( $rule->matches( '!=', 'page', array( 'screen' => 'post', 'post_type' => 'post' ) ) );
		$this->assertFalse( $rule->matches( '!=', 'page', array( 'screen' => 'user', 'post_type' => 'post' ) ) );
		$this->assertTrue( $rule->matches( '==', 'page', array( 'post_type' => 'page' ) ), 'a context with no screen is a post' );
	}

	public function test_a_rule_scoped_group_does_not_leak_to_other_screens(): void {
		$location = array( array( array( 'param' => 'post_type', 'operator' => '!=', 'value' => 'page' ) ) );
		$this->assertTrue( Matcher::matches( $location, array( 'screen' => 'post', 'post_type' => 'post' ) ) );
		$this->assertFalse( Matcher::matches( $location, array( 'screen' => 'user', 'user_id' => 1 ) ) );
		$this->assertFalse( Matcher::matches( $location, array( 'screen' => 'term', 'taxonomy' => 'category' ) ) );
	}

	public function test_attachment_rule_matches_mime_families(): void {
		$rule = new AttachmentRule();
		$ctx  = array( 'screen' => 'post', 'attachment' => 'image/jpeg' );
		$this->assertTrue( $rule->matches( '==', 'all', $ctx ) );
		$this->assertTrue( $rule->matches( '==', 'image', $ctx ) );
		$this->assertTrue( $rule->matches( '==', 'image/jpeg', $ctx ) );
		$this->assertFalse( $rule->matches( '==', 'video', $ctx ) );
		$this->assertFalse( $rule->matches( '==', 'all', array( 'screen' => 'post', 'post_type' => 'post' ) ), 'a normal post is not an attachment' );
	}

	public function test_block_and_menu_item_all_choices(): void {
		$block = new BlockRule();
		$this->assertTrue( $block->matches( '==', 'all', array( 'screen' => 'block', 'block' => 'x/y' ) ) );
		$this->assertFalse( $block->matches( '==', 'all', array( 'screen' => 'block' ) ) );
		$item = new NavMenuItemRule();
		$this->assertTrue( $item->matches( '==', 'all', array( 'screen' => 'nav_menu_item', 'nav_menu_item' => 'custom' ) ) );
		$this->assertFalse( $item->matches( '==', 'all', array( 'screen' => 'nav_menu_item' ) ) );
		$this->assertFalse( $item->matches( '==', 'custom', array( 'screen' => 'nav_menu_item' ) ), 'missing context is a clean non match' );
	}

	/* ------------------------------------------------------------------ template resolution */

	public function test_safe_relative_paths(): void {
		foreach ( array( 'a.php', 'blocks/hero.php', 'my-blocks/sub_dir/hero.v2.php' ) as $ok ) {
			$this->assertTrue( TemplateResolver::is_safe_relative( $ok ), $ok );
		}
		foreach ( array( '', '.php', '/a.php', 'a.PHP', 'a.php.txt', '../a.php', 'a/../b.php', 'a/./b.php', 'a//b.php', 'a\\b.php', 'a b.php', 'phar://x.php', 'a..b/c.php', str_repeat( 'a', 200 ) . '.php', "a.php\0" ) as $bad ) {
			$this->assertFalse( TemplateResolver::is_safe_relative( $bad ), json_encode( $bad ) );
		}
	}

	public function test_resolve_stays_inside_the_directory(): void {
		$base = realpath( sys_get_temp_dir() ) . '/nsol-tpl-' . uniqid();
		mkdir( $base . '/themes/blocks', 0777, true );
		mkdir( $base . '/themes2' );
		file_put_contents( $base . '/themes/blocks/hero.php', '<?php // ok' );
		file_put_contents( $base . '/themes2/other.php', '<?php // other' );
		file_put_contents( $base . '/secret.php', '<?php // secret' );
		symlink( $base . '/secret.php', $base . '/themes/blocks/link.php' );

		$dirs = array( $base . '/themes/blocks', $base . '/themes2' );
		$this->assertSame( $base . '/themes/blocks/hero.php', TemplateResolver::resolve( 'hero.php', $dirs ) );
		$this->assertSame( $base . '/themes2/other.php', TemplateResolver::resolve( 'other.php', $dirs ), 'later directories are searched' );
		$this->assertNull( TemplateResolver::resolve( 'missing.php', $dirs ) );
		$this->assertNull( TemplateResolver::resolve( '../secret.php', $dirs ) );
		$this->assertNull( TemplateResolver::resolve( 'link.php', $dirs ), 'a symlink pointing outside is refused' );
		$this->assertNull( TemplateResolver::resolve( 'hero.php', array( $base . '/does-not-exist' ) ) );
		$this->assertNull( TemplateResolver::resolve( 'hero.php', array() ) );

		unlink( $base . '/themes/blocks/link.php' );
		unlink( $base . '/themes/blocks/hero.php' );
		unlink( $base . '/themes2/other.php' );
		unlink( $base . '/secret.php' );
		rmdir( $base . '/themes/blocks' );
		rmdir( $base . '/themes' );
		rmdir( $base . '/themes2' );
		rmdir( $base );
	}

	/* ------------------------------------------------------------------ memory bags */

	public function test_memory_bags_are_independent_and_releasable(): void {
		$a = MemoryBag::create( array( 'title' => 'A', '_title' => 'field_a' ) );
		$b = MemoryBag::create();
		$this->assertNotSame( $a->id, $b->id );
		$this->assertSame( 'block', $a->type );

		$this->assertTrue( MemoryBag::has( $a, 'title' ) );
		$this->assertFalse( MemoryBag::has( $b, 'title' ) );
		MemoryBag::set( $b, 'title', 'B' );
		MemoryBag::set( $a, 'extra', null );
		$this->assertSame( 'A', MemoryBag::get( $a, 'title' ) );
		$this->assertSame( 'B', MemoryBag::get( $b, 'title' ) );
		$this->assertTrue( MemoryBag::has( $a, 'extra' ), 'an explicit null is a stored value' );
		$this->assertNull( MemoryBag::get( $a, 'nope' ) );

		MemoryBag::remove( $a, 'title' );
		$this->assertFalse( MemoryBag::has( $a, 'title' ) );
		$this->assertSame( 'B', MemoryBag::get( $b, 'title' ) );

		MemoryBag::release( $a );
		$this->assertSame( array(), MemoryBag::all( $a ) );
		$this->assertSame( array( 'title' => 'B' ), MemoryBag::all( $b ) );
		MemoryBag::release( $b );
	}
}
