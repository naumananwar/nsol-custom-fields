<?php
/**
 * Phase 5 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase5.php
 *
 * Custom content against a real database: definitions CRUD (repository and REST), real post type / taxonomy
 * registration, options pages (menu plan, render, permissions, save), blocks (registration, rendering through
 * render_block, templates, REST form / values / render, permissions), and the user / term / comment / menu item
 * screens. Creates records prefixed "NSOLTEST5" / "nt5" and removes everything, even on failure.
 */

use Nsol\CustomFields\Admin\Screens\CommentScreen;
use Nsol\CustomFields\Admin\Screens\TermScreen;
use Nsol\CustomFields\Admin\Screens\UserScreen;
use Nsol\CustomFields\Blocks\BlockRegistry;
use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Content\OptionsMenuPlanner;
use Nsol\CustomFields\Content\OptionsPages;
use Nsol\CustomFields\Content\PostTypeRegistrar;
use Nsol\CustomFields\Content\RewriteFlusher;
use Nsol\CustomFields\Content\TaxonomyRegistrar;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\ValueStore;

$GLOBALS['t5'] = array( 'pass' => 0, 'fail' => array() );

function t5( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t5']['pass'];
		return;
	}
	$GLOBALS['t5']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
}

/** Error code of a WP_Error, or "ok". */
function t5_code( $r ): string {
	return is_wp_error( $r ) ? (string) $r->get_error_code() : 'ok';
}

$plugin_dir = realpath( WP_PLUGIN_DIR . '/nsol-custom-fields' );
$php_issues = array();
set_error_handler(
	static function ( $no, $str, $file, $line ) use ( &$php_issues, $plugin_dir ) {
		if ( $plugin_dir && 0 === strpos( (string) realpath( $file ), $plugin_dir ) ) {
			$php_issues[] = "$str @ " . basename( $file ) . ":$line";
		}
		return false;
	}
);

/** Stop wp_die / redirects from ending the process so their outcome can be asserted. */
class T5_Stop extends Exception {}
$die_filter = static fn() => static function ( $message, $title = '', $args = array() ) {
	$code = is_array( $args ) ? ( $args['response'] ?? 0 ) : (int) $args;
	throw new T5_Stop( 'die:' . $code );
};
$redirect_filter = static function ( $location ) {
	throw new T5_Stop( 'redirect:' . $location );
};

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$admin  = (int) ( $admins[0] ?? 0 );
if ( 0 === $admin ) {
	echo "No administrator exists on this site; cannot run the smoke test.\n";
	exit( 1 );
}

/** Remove what an earlier, interrupted run left behind (terms of an unregistered taxonomy cannot be deleted by API). */
$sweep = static function (): void {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT t.term_id FROM {$wpdb->terms} t LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'nt5genre' OR t.name LIKE 'NSOLTEST5%'" ); // phpcs:ignore WordPress.DB
	foreach ( $ids as $tid ) {
		$tid = (int) $tid;
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $tid ) );
		$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $tid ) ) ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => $tid ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => $tid ) );
	}
	delete_option( 'nt5genre_children' );
};
$sweep();

$repo_pt   = new DefinitionRepository( KindRegistry::post_types() );
$repo_tax  = new DefinitionRepository( KindRegistry::taxonomies() );
$repo_opt  = new DefinitionRepository( KindRegistry::get( 'options-pages' ) );
$repo_blk  = new DefinitionRepository( KindRegistry::blocks() );
$groups    = new FieldGroupRepository();
$made      = array( 'defs' => array(), 'groups' => array(), 'posts' => array(), 'users' => array(), 'terms' => array(), 'comments' => array(), 'dirs' => array() );
$registered_pt = $registered_tax = $registered_blocks = array();

try {
	wp_set_current_user( $admin );

	/* ============================ post types ============================ */
	$pt = $repo_pt->save( array( 'key' => 'nt5book', 'singular' => 'NSOLTEST5 Book', 'plural' => 'NSOLTEST5 Books', 'public' => true, 'show_in_rest' => true, 'rest_base' => 'nt5books', 'has_archive' => 'default', 'supports' => array( 'title', 'editor', 'custom-fields' ), 'menu_icon' => 'dashicons-book' ) );
	t5( 'post type saves', ! is_wp_error( $pt ), t5_code( $pt ) );
	$pt_id = (int) ( $pt['id'] ?? 0 );
	$made['defs'][] = array( $repo_pt, $pt_id );
	t5( 'post type is stored in the internal type', get_post_type( $pt_id ) === PostTypes::POST_TYPE );
	t5( 'post type is found by key', ( $repo_pt->find_by_identifier( 'nt5book' )['id'] ?? 0 ) === $pt_id );
	t5( 'saving schedules a rewrite flush', (bool) get_option( RewriteFlusher::OPTION ) );

	t5( 'reserved key rejected', 'nsol_def_reserved' === t5_code( $repo_pt->save( array( 'key' => 'page', 'singular' => 'P', 'plural' => 'Ps' ) ) ) );
	t5( 'nsol_ prefix rejected', 'nsol_def_reserved' === t5_code( $repo_pt->save( array( 'key' => 'nsol_x', 'singular' => 'P', 'plural' => 'Ps' ) ) ) );
	t5( 'key of 21 characters rejected, not shortened', 'nsol_def_key' === t5_code( $repo_pt->save( array( 'key' => str_repeat( 'k', 21 ), 'singular' => 'P', 'plural' => 'Ps' ) ) ) );
	register_post_type( 'nt5foreign', array( 'public' => false ) );
	$registered_pt[] = 'nt5foreign';
	t5( 'a post type owned by another plugin is rejected', 'nsol_def_exists' === t5_code( $repo_pt->save( array( 'key' => 'nt5foreign', 'singular' => 'P', 'plural' => 'Ps' ) ) ) );
	t5( 'duplicate key rejected', 'nsol_def_duplicate' === t5_code( $repo_pt->save( array( 'key' => 'nt5book', 'singular' => 'B', 'plural' => 'Bs' ) ) ) );
	t5( 'missing singular label rejected', in_array( t5_code( $repo_pt->save( array( 'key' => 'nt5x', 'singular' => '', 'plural' => 'Xs' ) ) ), array( 'nsol_def_required' ), true ) );
	t5( 'nothing was stored for the rejected ones', null === $repo_pt->find_by_identifier( 'nt5x' ) && null === $repo_pt->find_by_identifier( 'page' ) );

	$updated = $repo_pt->save( array( 'key' => 'nt5book', 'singular' => 'NSOLTEST5 Book', 'plural' => 'NSOLTEST5 Books Renamed', 'public' => true, 'show_in_rest' => true, 'rest_base' => 'nt5books', 'has_archive' => 'default', 'supports' => array( 'title', 'editor', 'custom-fields' ), 'menu_icon' => 'dashicons-book' ), $pt_id );
	t5( 'post type updates in place', ! is_wp_error( $updated ) && $updated['plural'] === 'NSOLTEST5 Books Renamed' && $updated['id'] === $pt_id, t5_code( $updated ) );

	PostTypeRegistrar::register_all();
	$registered_pt[] = 'nt5book';
	t5( 'post type is really registered', post_type_exists( 'nt5book' ) );
	$obj = get_post_type_object( 'nt5book' );
	t5( 'registered with the saved labels', $obj && 'NSOLTEST5 Books Renamed' === $obj->labels->name && 'Add New NSOLTEST5 Book' === $obj->labels->add_new_item );
	t5( 'registered with REST exposure', $obj && $obj->show_in_rest && 'nt5books' === $obj->rest_base );
	t5( 'registered with the saved supports', post_type_supports( 'nt5book', 'custom-fields' ) && ! post_type_supports( 'nt5book', 'thumbnail' ) );
	$post = wp_insert_post( array( 'post_type' => 'nt5book', 'post_title' => 'NSOLTEST5 a book', 'post_status' => 'publish' ) );
	$made['posts'][] = $post;
	t5( 'a post of the new type can be created', is_int( $post ) && $post > 0 && 'nt5book' === get_post_type( $post ) );

	$off = $repo_pt->set_active( $pt_id, false );
	t5( 'deactivating works', $off && ! isset( $repo_pt->active()[ $pt_id ] ) && ! in_array( 'nt5book', array_column( $repo_pt->active(), 'key' ), true ) );
	$repo_pt->set_active( $pt_id, true );
	t5( 'reactivating works', in_array( 'nt5book', array_column( $repo_pt->active(), 'key' ), true ) );

	$copy = $repo_pt->duplicate( $pt_id );
	t5( 'duplicate is inactive with a new key', ! is_wp_error( $copy ) && ! $copy['active'] && $copy['key'] !== 'nt5book' && strlen( $copy['key'] ) <= 20, t5_code( $copy ) );
	if ( ! is_wp_error( $copy ) ) {
		$made['defs'][] = array( $repo_pt, (int) $copy['id'] );
		$copy2 = $repo_pt->duplicate( $pt_id );
		t5( 'duplicating twice gives a different key', ! is_wp_error( $copy2 ) && $copy2['key'] !== $copy['key'] );
		if ( ! is_wp_error( $copy2 ) ) {
			$made['defs'][] = array( $repo_pt, (int) $copy2['id'] );
		}
	}

	/* ============================ taxonomies ============================ */
	$tx = $repo_tax->save( array( 'key' => 'nt5genre', 'singular' => 'NSOLTEST5 Genre', 'plural' => 'NSOLTEST5 Genres', 'post_types' => array( 'nt5book' ), 'hierarchical' => true, 'show_in_rest' => true ) );
	t5( 'taxonomy saves', ! is_wp_error( $tx ), t5_code( $tx ) );
	$made['defs'][] = array( $repo_tax, (int) ( $tx['id'] ?? 0 ) );
	t5( 'taxonomy reserved key rejected', 'nsol_def_reserved' === t5_code( $repo_tax->save( array( 'key' => 'category', 'singular' => 'C', 'plural' => 'Cs' ) ) ) );
	t5( 'taxonomy key of 33 characters rejected', 'nsol_def_key' === t5_code( $repo_tax->save( array( 'key' => str_repeat( 't', 33 ), 'singular' => 'C', 'plural' => 'Cs' ) ) ) );
	TaxonomyRegistrar::register_all();
	$registered_tax[] = 'nt5genre';
	t5( 'taxonomy is really registered', taxonomy_exists( 'nt5genre' ) );
	t5( 'taxonomy is attached to the post type', in_array( 'nt5genre', get_object_taxonomies( 'nt5book' ), true ) );
	t5( 'taxonomy is hierarchical with REST exposure', is_taxonomy_hierarchical( 'nt5genre' ) && get_taxonomy( 'nt5genre' )->show_in_rest );
	$term = wp_insert_term( 'NSOLTEST5 Fiction', 'nt5genre' );
	t5( 'a term in the new taxonomy can be created', ! is_wp_error( $term ) );
	if ( ! is_wp_error( $term ) ) {
		$made['terms'][] = array( (int) $term['term_id'], 'nt5genre' );
	}

	/* ============================ definitions over REST ============================ */
	$rest = static function ( string $method, string $route, array $body = array() ) {
		$request = new WP_REST_Request( $method, '/nsol/v1' . $route );
		if ( $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_do_request( $request );
	};
	rest_get_server(); // Registers every route.
	$res = $rest( 'GET', '/definitions/config' );
	t5( 'config route lists the four kinds', 200 === $res->get_status() && array( 'post-types', 'taxonomies', 'options-pages', 'blocks' ) === array_keys( $res->get_data() ) );
	$res = $rest( 'POST', '/definitions/post-types', array( 'key' => 'nt5rest', 'singular' => 'NSOLTEST5 Rest', 'plural' => 'NSOLTEST5 Rests' ) );
	t5( 'REST create returns 201', 201 === $res->get_status(), (string) $res->get_status() );
	$rest_id = (int) ( $res->get_data()['id'] ?? 0 );
	$made['defs'][] = array( $repo_pt, $rest_id );
	$res = $rest( 'POST', '/definitions/post-types', array( 'key' => 'nt5rest', 'singular' => 'x', 'plural' => 'x' ) );
	t5( 'REST duplicate returns 409', 409 === $res->get_status(), (string) $res->get_status() );
	$res = $rest( 'POST', '/definitions/post-types', array( 'key' => 'post', 'singular' => 'x', 'plural' => 'x' ) );
	t5( 'REST reserved key returns 400', 400 === $res->get_status(), (string) $res->get_status() );
	$res = $rest( 'GET', "/definitions/post-types/$rest_id" );
	t5( 'REST show returns the definition', 200 === $res->get_status() && 'nt5rest' === ( $res->get_data()['key'] ?? '' ) );
	$res = $rest( 'GET', "/definitions/taxonomies/$rest_id" );
	t5( 'a definition is not readable through another kind', 404 === $res->get_status(), (string) $res->get_status() );
	$res = $rest( 'POST', "/definitions/post-types/$rest_id/active", array( 'active' => false ) );
	t5( 'REST active toggle works', 200 === $res->get_status() && false === $repo_pt->find( $rest_id )['active'], (string) $res->get_status() );
	$res = $rest( 'GET', '/definitions/post-types' );
	t5( 'REST index lists the definitions', 200 === $res->get_status() && in_array( 'nt5rest', array_column( $res->get_data(), 'identifier' ), true ) );
	$res = $rest( 'POST', "/definitions/post-types/$rest_id/duplicate" );
	t5( 'REST duplicate returns 201', 201 === $res->get_status(), (string) $res->get_status() );
	if ( 201 === $res->get_status() ) {
		$made['defs'][] = array( $repo_pt, (int) $res->get_data()['id'] );
	}
	$res = $rest( 'DELETE', "/definitions/post-types/$rest_id" );
	t5( 'REST delete works', 200 === $res->get_status() && null === $repo_pt->find( $rest_id ) );
	t5( 'REST delete of a missing definition is 404', 404 === $rest( 'DELETE', "/definitions/post-types/$rest_id" )->get_status() );

	wp_set_current_user( 0 );
	t5( 'definitions are not readable without login', in_array( $rest( 'GET', '/definitions/post-types' )->get_status(), array( 401, 403 ), true ) );
	t5( 'definitions cannot be created without login', in_array( $rest( 'POST', '/definitions/post-types', array( 'key' => 'nt5anon', 'singular' => 'x', 'plural' => 'x' ) )->get_status(), array( 401, 403 ), true ) && null === $repo_pt->find_by_identifier( 'nt5anon' ) );
	$subscriber = wp_insert_user( array( 'user_login' => 'nsoltest5sub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest5sub@example.invalid', 'role' => 'subscriber' ) );
	$made['users'][] = $subscriber;
	wp_set_current_user( (int) $subscriber );
	t5( 'a subscriber cannot manage definitions', 403 === $rest( 'POST', '/definitions/post-types', array( 'key' => 'nt5sub', 'singular' => 'x', 'plural' => 'x' ) )->get_status() && null === $repo_pt->find_by_identifier( 'nt5sub' ) );
	wp_set_current_user( $admin );

	/* ============================ options pages ============================ */
	$op = $repo_opt->save( array( 'slug' => 'nt5-site', 'page_title' => 'NSOLTEST5 Site', 'menu_icon' => 'dashicons-admin-site', 'capability' => 'manage_options' ) );
	t5( 'options page saves', ! is_wp_error( $op ), t5_code( $op ) );
	$made['defs'][] = array( $repo_opt, (int) ( $op['id'] ?? 0 ) );
	$sub = $repo_opt->save( array( 'slug' => 'nt5-sub', 'page_title' => 'NSOLTEST5 Sub', 'parent_slug' => 'nt5-site' ) );
	$made['defs'][] = array( $repo_opt, (int) ( $sub['id'] ?? 0 ) );
	t5( 'sub page saves', ! is_wp_error( $sub ), t5_code( $sub ) );
	t5( 'options page cannot be its own parent', 'nsol_def_parent' === t5_code( $repo_opt->save( array( 'slug' => 'nt5-self', 'page_title' => 'x', 'parent_slug' => 'nt5-self' ) ) ) );
	t5( 'options page with a bad icon rejected', 'nsol_def_icon' === t5_code( $repo_opt->save( array( 'slug' => 'nt5-icon', 'page_title' => 'x', 'menu_icon' => 'javascript:alert(1)' ) ) ) );
	t5( 'options page with a plugin slug rejected', 'nsol_def_reserved' === t5_code( $repo_opt->save( array( 'slug' => 'nsol-custom-fields-x', 'page_title' => 'x' ) ) ) );

	$plan = OptionsMenuPlanner::plan( array( 'nt5-site' => $repo_opt->find( (int) $op['id'] ), 'nt5-sub' => $repo_opt->find( (int) $sub['id'] ) ) );
	t5( 'menu plan nests the sub page below its parent', array( 'nt5-site', 'nt5-sub' ) === array_column( $plan, 'slug' ) && 'nt5-site' === $plan[1]['parent'] );

	$g = $groups->save(
		array(
			'title'    => 'NSOLTEST5 Site settings',
			'location' => array( array( array( 'param' => 'options_page', 'operator' => '==', 'value' => 'nt5-site' ) ) ),
			'fields'   => array(
				array( 'label' => 'Nt5 Tagline', 'type' => 'text', 'required' => true ),
				array( 'label' => 'Nt5 Phone', 'type' => 'text' ),
			),
		)
	);
	t5( 'options field group saves', ! is_wp_error( $g ), t5_code( $g ) );
	$made['groups'][] = (int) $g['id'];
	Cache::flush();
	t5( 'the group applies to its page only', count( Registry::groups_for_context( array( 'screen' => 'options_page', 'options_page' => 'nt5-site' ) ) ) >= 1 && ! in_array( (int) $g['id'], array_column( Registry::groups_for_context( array( 'screen' => 'options_page', 'options_page' => 'nt5-sub' ) ), 'id' ), true ) );
	t5( 'the group does not appear on posts', ! in_array( (int) $g['id'], array_column( Registry::groups_for_context( array( 'screen' => 'post', 'post_type' => 'post' ) ), 'id' ), true ) );

	$pages = new OptionsPages();
	ob_start();
	$pages->render( 'nt5-site' );
	$html = ob_get_clean();
	t5( 'options page renders its heading, form, nonce and fields', false !== strpos( $html, 'NSOLTEST5 Site' ) && false !== strpos( $html, 'admin-post.php' ) && false !== strpos( $html, 'name="nsol_cf_page" value="nt5-site"' ) && false !== strpos( $html, '_wpnonce' ) && 2 === substr_count( $html, 'name="nsol_cf[field_' ) );

	// Save: permission, nonce and success paths run the real handler.
	$tagline_key = null;
	foreach ( Registry::groups_for_context( array( 'screen' => 'options_page', 'options_page' => 'nt5-site' ) ) as $grp ) {
		foreach ( $grp['fields'] as $f ) {
			if ( 'nt5_tagline' === $f['name'] ) {
				$tagline_key = $f['key'];
			}
		}
	}
	t5( 'tagline field key found', null !== $tagline_key );
	add_filter( 'wp_die_handler', $die_filter );
	add_filter( 'wp_redirect', $redirect_filter );
	$run_save = static function ( array $post, ?string $nonce_page = 'nt5-site' ) {
		$_POST    = $post;
		$_REQUEST = $post;
		if ( null !== $nonce_page && ! isset( $_POST['_wpnonce'] ) ) {
			$_POST['_wpnonce'] = $_REQUEST['_wpnonce'] = wp_create_nonce( 'nsol_cf_save_options_' . $nonce_page );
		}
		try {
			( new OptionsPages() )->handle_save();
			return 'returned';
		} catch ( T5_Stop $e ) {
			return $e->getMessage();
		} finally {
			$_POST = $_REQUEST = array();
		}
	};
	$input = array( 'action' => 'nsol_cf_save_options', 'nsol_cf_page' => 'nt5-site', 'nsol_cf' => array( $tagline_key => 'Hello world' ) );
	t5( 'unknown options page is a 404', 'die:404' === $run_save( array( 'nsol_cf_page' => 'nt5-nope' ), null ) );
	t5( 'a bad nonce is refused', 0 === strpos( $run_save( $input + array( '_wpnonce' => 'bogus' ), null ), 'die:' ) && false === get_option( 'nsol_opt_nt5_tagline' ) );
	wp_set_current_user( (int) $subscriber );
	t5( 'a user without the capability is refused', 'die:403' === $run_save( $input ) && false === get_option( 'nsol_opt_nt5_tagline' ) );
	wp_set_current_user( $admin );
	$outcome = $run_save( $input );
	t5( 'a valid save redirects back with saved=1', 0 === strpos( $outcome, 'redirect:' ) && false !== strpos( $outcome, 'nsol_saved=1' ), $outcome );
	t5( 'the value is stored in wp_options under the nsol_opt_ prefix', 'Hello world' === get_option( 'nsol_opt_nt5_tagline' ) );
	t5( 'the field reference is stored with it', $tagline_key === get_option( 'nsol_opt__nt5_tagline' ) );
	t5( 'option values are not autoloaded', 'no' === $GLOBALS['wpdb']->get_var( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'nsol_opt_nt5_tagline'" ) || in_array( $GLOBALS['wpdb']->get_var( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'nsol_opt_nt5_tagline'" ), array( 'off', 'auto-off' ), true ) );
	t5( 'the value is readable through the API', 'Hello world' === ValueStore::get( new ObjectRef( ObjectRef::OPTION ), 'nt5_tagline' ) );
	$outcome = $run_save( array( 'nsol_cf_page' => 'nt5-site', 'nsol_cf' => array( $tagline_key => '' ) ) );
	t5( 'a failed validation reports saved=0 and keeps the old value', false !== strpos( $outcome, 'nsol_saved=0' ) && 'Hello world' === get_option( 'nsol_opt_nt5_tagline' ), $outcome );
	remove_filter( 'wp_die_handler', $die_filter );
	remove_filter( 'wp_redirect', $redirect_filter );

	/* ============================ blocks ============================ */
	$tpl_dir = trailingslashit( get_temp_dir() ) . 'nsol-nt5-' . wp_generate_password( 6, false );
	wp_mkdir_p( $tpl_dir . '/nsol-blocks' );
	$made['dirs'][] = $tpl_dir;
	file_put_contents( $tpl_dir . '/nsol-blocks/nt5hero.php', '<section <?php echo $wrapper_attributes; ?>>[<?php echo esc_html( $fields["nt5_headline"] ?? "none" ); ?>]|<?php echo $is_preview ? "preview" : "front"; ?>|<?php echo esc_html( $block["name"] ); ?></section>' );
	file_put_contents( $tpl_dir . '/nsol-blocks/nt5broken.php', '<?php throw new RuntimeException( "boom" );' );
	$dirs_filter = static fn( $dirs ) => array( $tpl_dir );
	add_filter( 'nsol/block_template_dirs', $dirs_filter );

	$bk = $repo_blk->save( array( 'name' => 'nt5hero', 'namespace' => 'nsoltest5', 'title' => 'NSOLTEST5 Hero', 'mode' => 'preview', 'align' => array( 'wide' ) ) );
	t5( 'block definition saves', ! is_wp_error( $bk ), t5_code( $bk ) );
	$made['defs'][] = array( $repo_blk, (int) ( $bk['id'] ?? 0 ) );
	t5( 'block with the core namespace rejected', 'nsol_def_namespace' === t5_code( $repo_blk->save( array( 'name' => 'x', 'namespace' => 'core', 'title' => 'x' ) ) ) );
	t5( 'block template escaping the theme rejected', 'nsol_def_template' === t5_code( $repo_blk->save( array( 'name' => 'nt5esc', 'namespace' => 'nsoltest5', 'title' => 'x', 'render_template' => '../../wp-config.php' ) ) ) );
	t5( 'absolute block template rejected from the admin', 'nsol_def_template' === t5_code( $repo_blk->save( array( 'name' => 'nt5abs', 'namespace' => 'nsoltest5', 'title' => 'x', 'render_template' => '/etc/hosts.php' ) ) ) );
	t5( 'block with an invalid allowed block rejected', 'nsol_def_blocks' === t5_code( $repo_blk->save( array( 'name' => 'nt5al', 'namespace' => 'nsoltest5', 'title' => 'x', 'allowed_blocks' => 'nonsense' ) ) ) );
	$broken = $repo_blk->save( array( 'name' => 'nt5broken', 'namespace' => 'nsoltest5', 'title' => 'NSOLTEST5 Broken' ) );
	$made['defs'][] = array( $repo_blk, (int) ( $broken['id'] ?? 0 ) );
	$missing = $repo_blk->save( array( 'name' => 'nt5missing', 'namespace' => 'nsoltest5', 'title' => 'NSOLTEST5 Missing' ) );
	$made['defs'][] = array( $repo_blk, (int) ( $missing['id'] ?? 0 ) );

	$bg = $groups->save(
		array(
			'title'    => 'NSOLTEST5 Hero fields',
			'location' => array( array( array( 'param' => 'block', 'operator' => '==', 'value' => 'nsoltest5/nt5hero' ) ) ),
			'fields'   => array(
				array( 'label' => 'Nt5 Headline', 'type' => 'text', 'required' => true, 'maxlength' => 20 ),
				array( 'label' => 'Nt5 Items', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Item', 'type' => 'text' ) ) ),
			),
		)
	);
	t5( 'block field group saves', ! is_wp_error( $bg ), t5_code( $bg ) );
	$made['groups'][] = (int) $bg['id'];
	Cache::flush();

	BlockRegistry::register_all();
	foreach ( array( 'nsoltest5/nt5hero', 'nsoltest5/nt5broken', 'nsoltest5/nt5missing' ) as $b ) {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( $b ) ) {
			$registered_blocks[] = $b;
		}
	}
	t5( 'blocks are really registered', 3 === count( $registered_blocks ), implode( ',', $registered_blocks ) );
	$type = WP_Block_Type_Registry::get_instance()->get_registered( 'nsoltest5/nt5hero' );
	t5( 'registered with the saved title and alignment support', $type && 'NSOLTEST5 Hero' === $type->title && ! empty( $type->supports['align'] ) );
	t5( 'registered with a server render callback and the data attribute', $type && is_callable( $type->render_callback ) && isset( $type->attributes['data'] ) );

	$render = static fn( string $name, array $attrs ) => render_block( array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
	$out = $render( 'nsoltest5/nt5hero', array( 'data' => array( 'nt5_headline' => 'Big news', '_nt5_headline' => 'x' ) ) );
	t5( 'block renders its template with the stored data', false !== strpos( $out, '[Big news]' ) && false !== strpos( $out, '|front|nsoltest5/nt5hero' ), $out );
	t5( 'block output has the wrapper class', false !== strpos( $out, 'wp-block-nsoltest5-nt5hero' ), $out );
	t5( 'block escapes data in the template', false !== strpos( $render( 'nsoltest5/nt5hero', array( 'data' => array( 'nt5_headline' => '<script>x</script>' ) ) ), '&lt;script&gt;' ) );
	t5( 'block with no data still renders', false !== strpos( $render( 'nsoltest5/nt5hero', array() ), '|front|' ) );
	$out2 = $render( 'nsoltest5/nt5hero', array( 'data' => array( 'nt5_headline' => 'Second' ) ) );
	t5( 'two renders do not leak values into each other', false !== strpos( $out2, '[Second]' ) && false === strpos( $out2, 'Big news' ) );
	t5( 'a throwing template does not break the page', '' === trim( $render( 'nsoltest5/nt5broken', array() ) ) );
	t5( 'a missing template is explained to an editor', false !== strpos( $render( 'nsoltest5/nt5missing', array() ), 'nsol-block-missing' ) );
	wp_set_current_user( 0 );
	t5( 'a missing template shows nothing to visitors', '' === $render( 'nsoltest5/nt5missing', array() ) );
	wp_set_current_user( $admin );

	// Block REST: form, values, render and permissions.
	$post_rest = static function ( string $route, array $body ) {
		$request = new WP_REST_Request( 'POST', '/nsol/v1/blocks/' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_do_request( $request );
	};
	$res = $post_rest( 'form', array( 'name' => 'nsoltest5/nt5hero', 'data' => array( 'nt5_headline' => 'Prefilled' ) ) );
	$form_html = (string) ( $res->get_data()['html'] ?? '' );
	t5( 'block form route returns the fields with the stored value', 200 === $res->get_status() && false !== strpos( $form_html, 'Prefilled' ) && false !== strpos( $form_html, 'name="nsol_cf[field_' ), (string) $res->get_status() );
	$head_key = null;
	foreach ( Registry::groups_for_context( array( 'screen' => 'block', 'block' => 'nsoltest5/nt5hero' ) ) as $grp ) {
		foreach ( $grp['fields'] as $f ) {
			if ( 'nt5_headline' === $f['name'] ) {
				$head_key = $f['key'];
			}
		}
	}
	t5( 'block field key found', null !== $head_key );
	$res  = $post_rest( 'values', array( 'name' => 'nsoltest5/nt5hero', 'form' => http_build_query( array( 'nsol_cf' => array( $head_key => '  Typed <b>text</b> ' ) ) ), 'data' => array() ) );
	$data = (array) ( $res->get_data()['data'] ?? array() );
	t5( 'block values route returns clean ACF-shaped data', 200 === $res->get_status() && isset( $data['nt5_headline'] ) && false === strpos( (string) $data['nt5_headline'], '<b>' ) && ( $data['_nt5_headline'] ?? '' ) === $head_key, wp_json_encode( $data ) );
	$res = $post_rest( 'values', array( 'name' => 'nsoltest5/nt5hero', 'form' => http_build_query( array( 'nsol_cf' => array( $head_key => '' ) ) ), 'data' => array() ) );
	t5( 'block values route reports validation errors', 200 === $res->get_status() && ! empty( (array) $res->get_data()['errors'] ) );
	$res = $post_rest( 'values', array( 'name' => 'nsoltest5/nt5hero', 'form' => http_build_query( array( 'nsol_cf' => array( $head_key => str_repeat( 'x', 40 ) ) ) ), 'data' => array() ) );
	t5( 'block values route enforces field rules (max length)', ! empty( (array) $res->get_data()['errors'] ), wp_json_encode( $res->get_data() ) );
	t5( 'block values route refuses oversized input', 413 === $post_rest( 'values', array( 'name' => 'nsoltest5/nt5hero', 'form' => str_repeat( 'a', 1048577 ), 'data' => array() ) )->get_status() );
	$res = $post_rest( 'render', array( 'name' => 'nsoltest5/nt5hero', 'attributes' => array( 'data' => array( 'nt5_headline' => 'Preview me' ) ) ) );
	t5( 'block render route returns the preview', 200 === $res->get_status() && false !== strpos( (string) $res->get_data()['html'], '[Preview me]' ) && false !== strpos( (string) $res->get_data()['html'], '|preview|' ) );
	t5( 'unknown block is a 404', 404 === $post_rest( 'form', array( 'name' => 'nsoltest5/nt5nope' ) )->get_status() );
	t5( 'invalid block name is rejected by the schema', 400 === $post_rest( 'form', array( 'name' => '../../x' ) )->get_status() );
	wp_set_current_user( 0 );
	t5( 'block routes need a login', in_array( $post_rest( 'form', array( 'name' => 'nsoltest5/nt5hero' ) )->get_status(), array( 401, 403 ), true ) );
	wp_set_current_user( (int) $subscriber );
	t5( 'a subscriber cannot use the block routes', 403 === $post_rest( 'render', array( 'name' => 'nsoltest5/nt5hero', 'attributes' => array() ) )->get_status() );
	$private_post = wp_insert_post( array( 'post_title' => 'NSOLTEST5 private', 'post_status' => 'draft', 'post_author' => $admin ) );
	$made['posts'][] = $private_post;
	t5( 'a user who cannot edit the post cannot use it as context', 403 === $post_rest( 'form', array( 'name' => 'nsoltest5/nt5hero', 'post_id' => $private_post ) )->get_status() );
	wp_set_current_user( $admin );

	// Block field group scoping.
	t5( 'block groups apply to the block only', ! in_array( (int) $bg['id'], array_column( Registry::groups_for_context( array( 'screen' => 'block', 'block' => 'nsoltest5/other' ) ), 'id' ), true ) && ! in_array( (int) $bg['id'], array_column( Registry::groups_for_context( array( 'screen' => 'post', 'post_type' => 'post' ) ), 'id' ), true ) );

	// Blocks registered from code win over stored ones, are read-only, and can use absolute templates.
	LocalRegistry::reset();
	file_put_contents( $tpl_dir . '/code-template.php', '<p>code:<?php echo esc_html( $fields["nt5_headline"] ?? "-" ); ?></p>' );
	$local = LocalRegistry::add( 'blocks', array( 'name' => 'nt5code', 'namespace' => 'nsoltest5', 'title' => 'NSOLTEST5 Code', 'render_template' => $tpl_dir . '/code-template.php' ) );
	t5( 'code registration accepts an absolute template', ! is_wp_error( $local ) && 'local' === $local['source'], t5_code( $local ) );
	t5( 'code registration is not written to the database', null === $repo_blk->find_by_identifier( 'nt5code' ) );
	t5( 'code registration is rejected for a bad name', is_wp_error( LocalRegistry::add( 'blocks', array( 'name' => '!!!', 'namespace' => 'nsoltest5', 'title' => 'x' ) ) ) && is_wp_error( LocalRegistry::add( 'blocks', array( 'name' => '9x', 'namespace' => 'nsoltest5', 'title' => 'x' ) ) ) && null === LocalRegistry::get( 'blocks', '9x' ) );
	t5( 'a stored definition cannot reuse a code identifier', 'nsol_def_local' === t5_code( $repo_blk->save( array( 'name' => 'nt5code', 'namespace' => 'nsoltest5', 'title' => 'x' ) ) ) );
	if ( ! is_wp_error( $local ) && BlockRegistry::register( $local ) ) {
		$registered_blocks[] = 'nsoltest5/nt5code';
		t5( 'a code block renders from its absolute template', false !== strpos( $render( 'nsoltest5/nt5code', array() ), '<p>code:' ) );
	} else {
		t5( 'code block registers', false );
	}
	$cb = LocalRegistry::add( 'blocks', array( 'name' => 'nt5cb', 'namespace' => 'nsoltest5', 'title' => 'NSOLTEST5 Callback', 'render_callback' => static fn( $block ) => '<i>cb:' . esc_html( $block['name'] ) . '</i>' ) );
	if ( ! is_wp_error( $cb ) && BlockRegistry::register( $cb ) ) {
		$registered_blocks[] = 'nsoltest5/nt5cb';
		t5( 'a render callback is used when given', false !== strpos( $render( 'nsoltest5/nt5cb', array() ), '<i>cb:nsoltest5/nt5cb</i>' ) );
	} else {
		t5( 'callback block registers', false );
	}
	LocalRegistry::reset();

	// block.json files are only picked up when they carry an "nsol" section.
	$json_dir = $tpl_dir . '/json-blocks/jb';
	wp_mkdir_p( $json_dir );
	file_put_contents( $json_dir . '/block.json', wp_json_encode( array( 'name' => 'nsoltest5/nt5json', 'title' => 'NSOLTEST5 Json', 'nsol' => array( 'renderTemplate' => 'tpl.php' ) ) ) );
	file_put_contents( $json_dir . '/tpl.php', '<b>json</b>' );
	wp_mkdir_p( $tpl_dir . '/json-blocks/plain' );
	file_put_contents( $tpl_dir . '/json-blocks/plain/block.json', wp_json_encode( array( 'name' => 'nsoltest5/nt5plain', 'title' => 'Plain WordPress block' ) ) );
	t5( 'block.json loader registers only blocks with an nsol section', 1 === \Nsol\CustomFields\Blocks\JsonBlockLoader::load_directory( $tpl_dir . '/json-blocks' ) );
	$jb = LocalRegistry::get( 'blocks', 'nt5json' );
	t5( 'block.json block is read-only json source with the template resolved', $jb && 'json' === $jb['source'] && $jb['render_template'] === realpath( $json_dir ) . '/tpl.php', wp_json_encode( $jb ) );
	LocalRegistry::reset();

	remove_filter( 'nsol/block_template_dirs', $dirs_filter );

	/* ============================ users ============================ */
	$ug = $groups->save(
		array(
			'title'    => 'NSOLTEST5 User fields',
			'location' => array( array( array( 'param' => 'user_role', 'operator' => '==', 'value' => 'editor' ) ) ),
			'fields'   => array( array( 'label' => 'Nt5 Bio', 'type' => 'text' ) ),
		)
	);
	$made['groups'][] = (int) $ug['id'];
	Cache::flush();
	$editor = wp_insert_user( array( 'user_login' => 'nsoltest5ed', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest5ed@example.invalid', 'role' => 'editor' ) );
	$made['users'][] = $editor;
	$bio_key = $ug['fields'][0]['key'] ?? null;
	$ed_obj  = get_userdata( (int) $editor );
	t5( 'user groups apply to the matching role', in_array( (int) $ug['id'], array_column( Registry::groups_for_context( Nsol\CustomFields\Location\ContextBuilder::for_user( $ed_obj ) ), 'id' ), true ) );
	t5( 'user groups do not apply to other roles', ! in_array( (int) $ug['id'], array_column( Registry::groups_for_context( Nsol\CustomFields\Location\ContextBuilder::for_user( get_userdata( (int) $subscriber ) ) ), 'id' ), true ) );
	t5( 'user groups do not apply to posts', ! in_array( (int) $ug['id'], array_column( Registry::groups_for_context( array( 'screen' => 'post', 'post_type' => 'post' ) ), 'id' ), true ) );
	$_POST = array( 'nsol_cf_nonce' => 'x' );
	$ref   = ( new ReflectionClass( UserScreen::class ) );
	$nonce_field  = $ref->getConstant( 'NONCE_FIELD' );
	$nonce_action = $ref->getConstant( 'NONCE_ACTION' );
	$_POST = array( $nonce_field => wp_create_nonce( $nonce_action ), 'nsol_cf' => array( $bio_key => 'Wrote a book' ) );
	( new UserScreen() )->save_edit( (int) $editor );
	t5( 'user profile save stores the value in user meta', 'Wrote a book' === get_user_meta( (int) $editor, 'nt5_bio', true ) );
	$_POST = array( $nonce_field => 'bogus', 'nsol_cf' => array( $bio_key => 'Hacked' ) );
	( new UserScreen() )->save_edit( (int) $editor );
	t5( 'user profile save with a bad nonce changes nothing', 'Wrote a book' === get_user_meta( (int) $editor, 'nt5_bio', true ) );
	wp_set_current_user( (int) $subscriber );
	$_POST = array( $nonce_field => wp_create_nonce( $nonce_action ), 'nsol_cf' => array( $bio_key => 'Hacked' ) );
	( new UserScreen() )->save_edit( (int) $editor );
	t5( 'user profile save without permission changes nothing', 'Wrote a book' === get_user_meta( (int) $editor, 'nt5_bio', true ) );
	wp_set_current_user( $admin );

	/* ============================ terms ============================ */
	$tg = $groups->save(
		array(
			'title'    => 'NSOLTEST5 Term fields',
			'location' => array( array( array( 'param' => 'taxonomy', 'operator' => '==', 'value' => 'nt5genre' ) ) ),
			'fields'   => array( array( 'label' => 'Nt5 Color', 'type' => 'text' ) ),
		)
	);
	$made['groups'][] = (int) $tg['id'];
	Cache::flush();
	$term_id = (int) ( $term['term_id'] ?? 0 );
	t5( 'term groups apply to their taxonomy only', 1 <= count( Registry::groups_for_context( Nsol\CustomFields\Location\ContextBuilder::for_term( 'nt5genre', $term_id ) ) ) && ! in_array( (int) $tg['id'], array_column( Registry::groups_for_context( Nsol\CustomFields\Location\ContextBuilder::for_term( 'category' ) ), 'id' ), true ) );
	$tref = new ReflectionClass( TermScreen::class );
	$_POST = array( $tref->getConstant( 'NONCE_FIELD' ) => wp_create_nonce( $tref->getConstant( 'NONCE_ACTION' ) ), 'nsol_cf' => array( $tg['fields'][0]['key'] => 'teal' ) );
	$save_term = new ReflectionMethod( TermScreen::class, 'save' );
	$save_term->setAccessible( true );
	$save_term->invoke( new TermScreen(), $term_id, 'nt5genre' );
	t5( 'term save stores the value in term meta', 'teal' === get_term_meta( $term_id, 'nt5_color', true ) );

	/* ============================ comments ============================ */
	$cg = $groups->save(
		array(
			'title'    => 'NSOLTEST5 Comment fields',
			'location' => array( array( array( 'param' => 'comment', 'operator' => '==', 'value' => 'comment' ) ) ),
			'fields'   => array( array( 'label' => 'Nt5 Rating', 'type' => 'number', 'min' => 1, 'max' => 5 ) ),
		)
	);
	$made['groups'][] = (int) $cg['id'];
	Cache::flush();
	$comment_id = wp_insert_comment( array( 'comment_post_ID' => $post, 'comment_content' => 'NSOLTEST5 comment', 'comment_approved' => 1, 'comment_author' => 'nt5' ) );
	$made['comments'][] = $comment_id;
	$cref = new ReflectionClass( CommentScreen::class );
	$_POST = array( $cref->getConstant( 'NONCE_FIELD' ) => wp_create_nonce( $cref->getConstant( 'NONCE_ACTION' ) ), 'nsol_cf' => array( $cg['fields'][0]['key'] => '4' ) );
	( new CommentScreen() )->save( (int) $comment_id );
	t5( 'comment save stores the value in comment meta', '4' === (string) get_comment_meta( (int) $comment_id, 'nt5_rating', true ) );
	$_POST = array( $cref->getConstant( 'NONCE_FIELD' ) => wp_create_nonce( $cref->getConstant( 'NONCE_ACTION' ) ), 'nsol_cf' => array( $cg['fields'][0]['key'] => '99' ) );
	( new CommentScreen() )->save( (int) $comment_id );
	t5( 'comment save keeps the old value when validation fails', '4' === (string) get_comment_meta( (int) $comment_id, 'nt5_rating', true ) );
	$_POST = array();

	t5( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t5( 'smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	$_POST = $_REQUEST = array();
	restore_error_handler();
	remove_filter( 'wp_die_handler', $die_filter );
	remove_filter( 'wp_redirect', $redirect_filter );
	wp_set_current_user( $admin );

	foreach ( $made['comments'] as $cid ) {
		wp_delete_comment( (int) $cid, true );
	}
	foreach ( $made['terms'] as $tt ) {
		if ( taxonomy_exists( $tt[1] ) ) {
			wp_delete_term( $tt[0], $tt[1] );
		}
	}
	foreach ( $made['posts'] as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $registered_blocks as $b ) {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( $b ) ) {
			unregister_block_type( $b );
		}
	}
	foreach ( $registered_tax as $t ) {
		unregister_taxonomy( $t );
		delete_option( $t . '_children' );
	}
	foreach ( $registered_pt as $p ) {
		unregister_post_type( $p );
	}
	foreach ( $made['groups'] as $gid ) {
		$groups->delete( (int) $gid );
	}
	foreach ( $made['defs'] as $d ) {
		if ( $d[1] ) {
			$d[0]->delete( (int) $d[1] );
		}
	}
	// Anything created by this run that slipped through (title or identifier based sweep).
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD, PostTypes::POST_TYPE, PostTypes::TAXONOMY, PostTypes::OPTIONS_PAGE, PostTypes::BLOCK ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST5' ) ) as $leftover ) {
		wp_delete_post( $leftover, true );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::POST_TYPE, PostTypes::TAXONOMY, PostTypes::OPTIONS_PAGE, PostTypes::BLOCK ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $maybe ) {
		if ( 0 === strpos( (string) get_post_field( 'post_name', $maybe ), 'nt5' ) ) {
			wp_delete_post( $maybe, true );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $made['users'] as $uid ) {
		if ( is_int( $uid ) ) {
			wp_delete_user( $uid );
		}
	}
	foreach ( $made['dirs'] as $dir ) {
		if ( is_dir( $dir ) ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $it as $f ) {
				$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
			}
			rmdir( $dir );
		}
	}
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%nt5\\_%' " ); // phpcs:ignore WordPress.DB
	delete_option( RewriteFlusher::OPTION );
	Cache::flush();
	Registry::reset();
	LocalRegistry::reset();
}

// Cleanup verification: nothing of this run may remain.
global $wpdb;
$left_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST5%' OR post_name LIKE 'nt5%'" ); // phpcs:ignore WordPress.DB
$left_opts  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%nt5%'" ); // phpcs:ignore WordPress.DB
$left_users = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest5%'" ); // phpcs:ignore WordPress.DB
$left_meta  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE 'nt5\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} WHERE meta_key LIKE 'nt5\\_%'" ); // phpcs:ignore WordPress.DB
t5( 'cleanup left no posts', 0 === $left_posts, (string) $left_posts );
t5( 'cleanup left no options', 0 === $left_opts, (string) $left_opts );
t5( 'cleanup left no users', 0 === $left_users, (string) $left_users );
t5( 'cleanup left no term or comment meta', 0 === $left_meta, (string) $left_meta );

$res = $GLOBALS['t5'];
echo sprintf( "Phase 5 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
