<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Content\Kinds\BlockKind;
use Nsol\CustomFields\Content\Kinds\OptionsPageKind;
use Nsol\CustomFields\Content\Kinds\PostTypeKind;
use Nsol\CustomFields\Content\Kinds\TaxonomyKind;
use Nsol\CustomFields\Content\MenuIcon;
use Nsol\CustomFields\Content\OptionsMenuPlanner;
use Nsol\CustomFields\Content\PostTypeRegistrar;
use Nsol\CustomFields\Content\TaxonomyRegistrar;
use PHPUnit\Framework\TestCase;

final class ContentDefinitionsTest extends TestCase {

	private function pt( array $over = array() ) {
		return ( new PostTypeKind() )->normalize( array_merge( array( 'key' => 'book', 'singular' => 'Book', 'plural' => 'Books' ), $over ), array( 'is_new' => true ) );
	}

	private function code( $result ): string {
		return is_wp_error( $result ) ? $result->get_error_code() : 'ok';
	}

	/* ------------------------------------------------------------------ post types */

	public function test_post_type_defaults_and_args(): void {
		$def = $this->pt();
		$this->assertIsArray( $def );
		$args = PostTypeRegistrar::args( $def );
		$this->assertSame( 'Books', $args['labels']['name'] );
		$this->assertSame( 'Add New Book', $args['labels']['add_new_item'] );
		$this->assertSame( 'No books found.', $args['labels']['not_found'] );
		$this->assertIsBool( $args['public'] );
		$this->assertIsBool( $args['show_in_rest'] );
	}

	public function test_post_type_key_rules(): void {
		foreach ( array( 'post', 'page', 'attachment', 'nav_menu_item', 'wp_block', 'nsol_x', 'wp_custom', 'action' ) as $reserved ) {
			$this->assertSame( 'nsol_def_reserved', $this->code( $this->pt( array( 'key' => $reserved ) ) ), $reserved );
		}
		$this->assertSame( 'ok', $this->code( $this->pt( array( 'key' => str_repeat( 'a', 20 ) ) ) ) );
		$this->assertSame( 'nsol_def_key', $this->code( $this->pt( array( 'key' => str_repeat( 'a', 21 ) ) ) ) );
		$this->assertSame( 'nsol_def_identifier', $this->code( $this->pt( array( 'key' => '' ) ) ) );
	}

	public function test_post_type_key_is_normalised(): void {
		$def = $this->pt( array( 'key' => ' My Book! ' ) );
		$this->assertSame( 'mybook', $def['key'] );
	}

	public function test_post_type_archive_and_icon_validation(): void {
		$this->assertSame( 'nsol_def_archive', $this->code( $this->pt( array( 'has_archive' => 'custom', 'archive_slug' => '' ) ) ) );
		$this->assertSame( 'ok', $this->code( $this->pt( array( 'has_archive' => 'custom', 'archive_slug' => 'library' ) ) ) );
		$this->assertSame( 'nsol_def_icon', $this->code( $this->pt( array( 'menu_icon' => 'javascript:alert(1)' ) ) ) );
		$this->assertSame( 'ok', $this->code( $this->pt( array( 'menu_icon' => 'dashicons-book' ) ) ) );
		$args = PostTypeRegistrar::args( $this->pt( array( 'has_archive' => 'custom', 'archive_slug' => 'library' ) ) );
		$this->assertSame( 'library', $args['has_archive'] );
		$args = PostTypeRegistrar::args( $this->pt( array( 'has_archive' => 'default' ) ) );
		$this->assertTrue( $args['has_archive'] );
	}

	public function test_post_type_rewrite_and_custom_labels(): void {
		$args = PostTypeRegistrar::args( $this->pt( array( 'rewrite_enabled' => true, 'rewrite_slug' => 'reads' ) ) );
		$this->assertSame( 'reads', $args['rewrite']['slug'] );
		$args = PostTypeRegistrar::args( $this->pt( array( 'rewrite_enabled' => false ) ) );
		$this->assertFalse( $args['rewrite'] );
		$args = PostTypeRegistrar::args( $this->pt( array( 'rewrite_enabled' => true, 'rewrite_slug' => '' ) ) );
		$this->assertSame( 'book', $args['rewrite']['slug'] );
		$labels = PostTypeRegistrar::labels( $this->pt( array( 'labels' => array( 'add_new_item' => 'Write a book', 'bogus' => 'x' ) ) ) );
		$this->assertSame( 'Write a book', $labels['add_new_item'] );
		$this->assertArrayNotHasKey( 'bogus', $labels );
	}

	public function test_post_type_supports_only_known_values(): void {
		$def = $this->pt( array( 'supports' => array( 'title', 'editor', 'rm -rf', 'thumbnail' ) ) );
		$this->assertSame( array( 'title', 'editor', 'thumbnail' ), $def['supports'] );
		$none = PostTypeRegistrar::args( $this->pt( array( 'supports' => array() ) ) );
		$this->assertFalse( $none['supports'] );
	}

	/* ------------------------------------------------------------------ taxonomies */

	public function test_taxonomy_rules(): void {
		$kind = new TaxonomyKind();
		$ok   = $kind->normalize( array( 'key' => 'genre', 'singular' => 'Genre', 'plural' => 'Genres', 'post_types' => array( 'post' ) ), array( 'is_new' => true ) );
		$this->assertIsArray( $ok );
		$args = TaxonomyRegistrar::args( $ok );
		$this->assertSame( 'Genres', $args['labels']['name'] );
		foreach ( array( 'category', 'post_tag', 'nav_menu', 'nsol_thing', 'term', 'type' ) as $reserved ) {
			$res = $kind->normalize( array( 'key' => $reserved, 'singular' => 'S', 'plural' => 'P' ), array( 'is_new' => true ) );
			$this->assertSame( 'nsol_def_reserved', $this->code( $res ), $reserved );
		}
		$long = $kind->normalize( array( 'key' => str_repeat( 'a', 33 ), 'singular' => 'S', 'plural' => 'P' ), array( 'is_new' => true ) );
		$this->assertSame( 'nsol_def_key', $this->code( $long ) );
		$this->assertSame( 'nsol_def_identifier', $this->code( $kind->normalize( array( 'singular' => 'S' ) ) ) );
	}

	/* ------------------------------------------------------------------ options pages */

	private function page( string $slug, array $over = array() ): array {
		$def = ( new OptionsPageKind() )->normalize( array_merge( array( 'slug' => $slug, 'page_title' => ucfirst( $slug ) ), $over ), array( 'is_new' => true ) );
		$this->assertIsArray( $def, $slug );
		return $def;
	}

	public function test_options_page_validation(): void {
		$kind = new OptionsPageKind();
		$this->assertSame( 'nsol_def_reserved', $this->code( $kind->normalize( array( 'slug' => 'nsol-custom-fields-x', 'page_title' => 'X' ) ) ) );
		$this->assertSame( 'nsol_def_required', $this->code( $kind->normalize( array( 'slug' => 'a', 'page_title' => '' ) ) ) );
		$this->assertSame( 'nsol_def_identifier', $this->code( $kind->normalize( array( 'page_title' => 'X' ) ) ) );
		$this->assertSame( 'nsol_def_parent', $this->code( $kind->normalize( array( 'slug' => 'a', 'page_title' => 'A', 'parent_slug' => 'a' ) ) ) );
		$this->assertSame( 'nsol_def_parent', $this->code( $kind->normalize( array( 'slug' => 'a', 'page_title' => 'A', 'parent_slug' => 'x y<script>' ) ) ) );
		$this->assertSame( 'nsol_def_capability', $this->code( $kind->normalize( array( 'slug' => 'a', 'page_title' => 'A', 'capability' => 'manage options' ) ) ) );
		$this->assertSame( 'nsol_def_icon', $this->code( $kind->normalize( array( 'slug' => 'a', 'page_title' => 'A', 'menu_icon' => '"><img src=x>' ) ) ) );
		$def = $this->page( 'a' );
		$this->assertSame( 'manage_options', $def['capability'] );
	}

	public function test_menu_icon_validation(): void {
		foreach ( array( '', 'none', 'div', 'dashicons-admin-generic', 'https://example.com/i.png', 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=' ) as $ok ) {
			$this->assertTrue( MenuIcon::is_valid( $ok ), $ok );
		}
		foreach ( array( 'javascript:alert(1)', 'data:text/html;base64,AAAA', 'Dashicons-x', 'dashicons-', 'ftp://x/y.png', 'http://x/"onerror=1', 'data:image/svg+xml,<svg/>' ) as $bad ) {
			$this->assertFalse( MenuIcon::is_valid( $bad ), $bad );
		}
	}

	private function slugs( array $plan ): array {
		return array_map( static fn( $e ) => $e['slug'], $plan );
	}

	public function test_planner_orders_top_pages_and_nests_children(): void {
		$defs = array(
			'zeta'   => $this->page( 'zeta', array( 'menu_position' => 5 ) ),
			'alpha'  => $this->page( 'alpha' ),
			'child1' => $this->page( 'child1', array( 'parent_slug' => 'alpha' ) ),
			'child2' => $this->page( 'child2', array( 'parent_slug' => 'alpha' ) ),
		);
		$plan = OptionsMenuPlanner::plan( $defs );
		$this->assertSame( array( 'zeta', 'alpha', 'child1', 'child2' ), $this->slugs( $plan ) );
		$this->assertSame( 'top', $plan[1]['placement'] );
		$this->assertNull( $plan[1]['parent'] );
		$this->assertSame( 'page', $plan[2]['placement'] );
		$this->assertSame( 'alpha', $plan[2]['parent'] );
	}

	public function test_planner_redirect_points_at_the_first_child(): void {
		$defs = array(
			'top' => $this->page( 'top', array( 'redirect' => true ) ),
			'a'   => $this->page( 'a', array( 'parent_slug' => 'top' ) ),
			'b'   => $this->page( 'b', array( 'parent_slug' => 'top' ) ),
		);
		$this->assertSame( 'a', OptionsMenuPlanner::plan( $defs )[0]['redirect_to'] );
		$alone = array( 'top' => $this->page( 'top', array( 'redirect' => true ) ) );
		$this->assertNull( OptionsMenuPlanner::plan( $alone )[0]['redirect_to'] );
	}

	public function test_planner_core_parents_and_post_type_menus(): void {
		$defs = array(
			'g' => $this->page( 'g', array( 'parent_slug' => 'options-general.php' ) ),
			'b' => $this->page( 'b', array( 'parent_slug' => 'edit.php?post_type=book' ) ),
		);
		$plan = OptionsMenuPlanner::plan( $defs );
		$this->assertSame( array( 'core', 'core' ), array_column( $plan, 'placement' ) );
		$this->assertTrue( OptionsMenuPlanner::is_core_parent( 'tools.php' ) );
		$this->assertTrue( OptionsMenuPlanner::is_core_parent( 'edit.php?post_type=anything' ) );
		$this->assertFalse( OptionsMenuPlanner::is_core_parent( 'unknown.php' ) );
		$this->assertFalse( OptionsMenuPlanner::is_core_parent( 'edit.php?post_type=a b' ) );
	}

	public function test_planner_never_loses_a_page(): void {
		// Unknown parent -> shown at the top level, flagged as an orphan.
		$plan = OptionsMenuPlanner::plan( array( 'lost' => $this->page( 'lost', array( 'parent_slug' => 'ghost' ) ) ) );
		$this->assertCount( 1, $plan );
		$this->assertSame( 'top', $plan[0]['placement'] );
		$this->assertTrue( $plan[0]['orphan'] );

		// A parent cycle -> every page is still listed exactly once.
		$cycle = array(
			'a' => $this->page( 'a', array( 'parent_slug' => 'b' ) ),
			'b' => $this->page( 'b', array( 'parent_slug' => 'c' ) ),
			'c' => $this->page( 'c', array( 'parent_slug' => 'a' ) ),
		);
		$slugs = $this->slugs( OptionsMenuPlanner::plan( $cycle ) );
		sort( $slugs );
		$this->assertSame( array( 'a', 'b', 'c' ), $slugs );
	}

	public function test_planner_collapses_a_third_level_into_its_menu(): void {
		$defs = array(
			'one'   => $this->page( 'one' ),
			'two'   => $this->page( 'two', array( 'parent_slug' => 'one' ) ),
			'three' => $this->page( 'three', array( 'parent_slug' => 'two' ) ),
		);
		$plan = OptionsMenuPlanner::plan( $defs );
		$this->assertSame( array( 'one', 'two', 'three' ), $this->slugs( $plan ) );
		$this->assertSame( 'one', $plan[2]['parent'] );
	}

	/* ------------------------------------------------------------------ blocks */

	private function block( array $over = array(), array $context = array( 'is_new' => true ) ) {
		return ( new BlockKind() )->normalize( array_merge( array( 'name' => 'hero', 'namespace' => 'acme', 'title' => 'Hero' ), $over ), $context );
	}

	public function test_block_name_namespace_and_full_name(): void {
		$def = $this->block();
		$this->assertIsArray( $def );
		$this->assertSame( 'acme/hero', ( new BlockKind() )->full_name( $def ) );
		$this->assertSame( 'nsol_def_namespace', $this->code( $this->block( array( 'namespace' => 'core' ) ) ) );
		$this->assertSame( 'nsol_def_name', $this->code( $this->block( array( 'name' => '9lives' ) ) ) );
		$this->assertSame( 'nsol_def_namespace', $this->code( $this->block( array( 'namespace' => '1x' ) ) ) );
	}

	public function test_block_templates_from_the_admin_must_be_safe_relative_paths(): void {
		foreach ( array( 'nsol-blocks/hero.php', 'hero.php' ) as $ok ) {
			$this->assertSame( 'ok', $this->code( $this->block( array( 'render_template' => $ok ) ) ), $ok );
		}
		foreach ( array( '../../wp-config.php', '/etc/passwd.php', 'php://filter/x.php', 'a/../b.php', 'hero.txt', 'C:\\x.php', "hero.php\0.jpg", '.hidden.php', 'a//b.php' ) as $bad ) {
			$this->assertSame( 'nsol_def_template', $this->code( $this->block( array( 'render_template' => $bad ) ) ), $bad );
		}
	}

	public function test_block_absolute_templates_only_from_code(): void {
		$this->assertSame( 'nsol_def_template', $this->code( $this->block( array( 'render_template' => '/var/www/t.php' ) ) ) );
		$this->assertSame( 'ok', $this->code( $this->block( array( 'render_template' => '/var/www/t.php' ), array( 'is_new' => true, 'local' => true ) ) ) );
	}

	public function test_block_lists_are_validated(): void {
		$this->assertSame( 'nsol_def_blocks', $this->code( $this->block( array( 'allowed_blocks' => 'core/paragraph, nonsense' ) ) ) );
		$this->assertSame( 'ok', $this->code( $this->block( array( 'allowed_blocks' => 'core/paragraph, acme/card' ) ) ) );
		$this->assertSame( 'nsol_def_blocks', $this->code( $this->block( array( 'parent' => 'bad name/x' ) ) ) );
		$this->assertSame( 'nsol_def_context', $this->code( $this->block( array( 'uses_context' => 'postId, bad key!' ) ) ) );
		$this->assertSame( 'nsol_def_icon', $this->code( $this->block( array( 'icon' => 'Star Filled' ) ) ) );
		$def = $this->block( array( 'allowed_blocks' => " core/paragraph ,core/heading,, " ) );
		$this->assertSame( 'core/paragraph, core/heading', $def['allowed_blocks'] );
	}

	public function test_enumerated_settings_fall_back_to_their_default(): void {
		$def = $this->block( array( 'mode' => 'hack', 'category' => 'nope' ) );
		$this->assertContains( $def['mode'], array( 'preview', 'edit', 'auto' ) );
		$this->assertContains( $def['category'], BlockKind::CATEGORIES );
	}

	public function test_json_block_config_mapping(): void {
		$dir = sys_get_temp_dir() . '/nsol-json-' . uniqid();
		mkdir( $dir );
		file_put_contents( $dir . '/render.php', '<?php // t' );
		$dir  = realpath( $dir );
		$json = array(
			'name'     => 'acme/hero-banner',
			'title'    => 'Hero banner',
			'icon'     => 'dashicons-star-filled',
			'category' => 'text',
			'keywords' => array( 'hero', 5, 'banner' ),
			'supports' => array( 'align' => array( 'wide', 'full' ), 'anchor' => true, 'multiple' => false ),
			'nsol'     => array( 'renderTemplate' => 'render.php', 'mode' => 'edit', 'jsx' => true, 'allowedBlocks' => array( 'core/paragraph' ) ),
		);
		$cfg = \Nsol\CustomFields\Blocks\JsonBlockLoader::to_config( $json, $dir );
		$this->assertSame( 'hero-banner', $cfg['name'] );
		$this->assertSame( 'acme', $cfg['namespace'] );
		$this->assertSame( 'star-filled', $cfg['icon'] );
		$this->assertSame( 'hero, banner', $cfg['keywords'] );
		$this->assertSame( $dir . '/render.php', $cfg['render_template'] );
		$this->assertTrue( $cfg['jsx'] );
		$this->assertFalse( $cfg['multiple'] );
		$this->assertTrue( $cfg['anchor'] );
		$this->assertSame( array( 'wide', 'full' ), $cfg['align'] );
		$this->assertSame( 'core/paragraph', $cfg['allowed_blocks'] );

		// A template that is not safe, or does not exist, is dropped rather than followed.
		$json['nsol']['renderTemplate'] = '../escape.php';
		$this->assertSame( '', \Nsol\CustomFields\Blocks\JsonBlockLoader::to_config( $json, $dir )['render_template'] );
		$json['nsol']['renderTemplate'] = 'missing.php';
		$this->assertSame( '', \Nsol\CustomFields\Blocks\JsonBlockLoader::to_config( $json, $dir )['render_template'] );

		$this->assertNull( \Nsol\CustomFields\Blocks\JsonBlockLoader::to_config( array( 'name' => 'NoNamespace', 'nsol' => array() ), $dir ) );
		$this->assertNull( \Nsol\CustomFields\Blocks\JsonBlockLoader::to_config( array( 'name' => 'a/b/c', 'nsol' => array() ), $dir ) );

		unlink( $dir . '/render.php' );
		rmdir( $dir );
	}
}
