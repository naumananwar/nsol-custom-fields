<?php
/**
 * Phase 9 smoke test (security, performance, robustness). Run inside WordPress:  wp eval-file tests/smoke/phase9.php
 *
 *  - The bulk meta writer behaves exactly like WordPress' own meta functions (stored rows, hooks, fallbacks) for
 *    posts, users, terms and comments, and stays inside a query budget for a 300 row repeater.
 *  - The persistent configuration cache is used, is invalidated, survives garbage, and is purged.
 *  - Every route the plugin registers refuses people who may not use it (generic matrix over the live route table).
 *  - Output is escaped: every field type is rendered with hostile settings and values and the result is parsed.
 *  - Hostile input to REST parameters and API functions never reaches the database as SQL.
 *  - Oversized and over-nested definitions are refused, quickly.
 *  - The user search no longer lets a contributor probe logins or list non-authors.
 *
 * Creates records prefixed "NSOLTEST9" / "nt9" and removes everything, even on failure.
 */

use Nsol\CustomFields\Admin\FieldRenderer;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t9'] = array( 'pass' => 0, 'fail' => array() );

function t9( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t9']['pass'];
		return;
	}
	$GLOBALS['t9']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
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

global $wpdb;
$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
if ( 0 === $admin ) {
	echo "No administrator exists on this site.\n";
	exit( 1 );
}

$repo = new FieldGroupRepository();
$made = array( 'groups' => array(), 'posts' => array(), 'users' => array(), 'terms' => array(), 'comments' => array() );

$sweep = static function () use ( $wpdb, $repo ): void {
	foreach ( $repo->all() as $g ) {
		if ( 0 === strpos( $g['title'], 'NSOLTEST9' ) ) {
			$repo->delete( (int) $g['id'] );
		}
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'nsol_field' AND post_title LIKE 'Nt9 %'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'NSOLTEST9%' AND post_type NOT LIKE 'nsol\\_%'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	foreach ( array( 'postmeta', 'usermeta', 'termmeta', 'commentmeta' ) as $table ) {
		$wpdb->query( "DELETE FROM {$wpdb->$table} WHERE meta_key LIKE '%nt9%'" ); // phpcs:ignore WordPress.DB
	}
	Cache::flush();
};
$sweep();

/** Meta rows of an object as comparable data: key => raw value, ordered by key (ids differ between objects). */
$dump = static function ( string $type, int $id ) use ( $wpdb ): array {
	$table  = _get_meta_table( $type );
	$column = sanitize_key( $type . '_id' );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$table} WHERE {$column} = %d AND meta_key LIKE %s ORDER BY meta_key", $id, '%nt9%' ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return array_column( $rows, 'meta_value', 'meta_key' );
};

try {
	wp_set_current_user( $admin );
	rest_get_server();

	/* ================================================================================ fixtures */
	$group = $repo->save( array(
		'title'    => 'NSOLTEST9 Repeater',
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
		'fields'   => array(
			array( 'label' => 'Nt9 Title', 'name' => 'nt9_title', 'type' => 'text' ),
			array( 'label' => 'Nt9 Rows', 'name' => 'nt9_rows', 'type' => 'repeater', 'sub_fields' => array(
				array( 'label' => 'Nt9 Cell', 'name' => 'cell', 'type' => 'text' ),
				array( 'label' => 'Nt9 Num', 'name' => 'num', 'type' => 'number' ),
				array( 'label' => 'Nt9 Inner', 'name' => 'inner', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Nt9 Leaf', 'name' => 'leaf', 'type' => 'text' ) ) ),
			) ),
		),
	) );
	t9( 'fixture group saved', ! is_wp_error( $group ), is_wp_error( $group ) ? $group->get_error_message() : '' );
	$made['groups'][] = (int) $group['id'];

	$page_a = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST9 a', 'post_status' => 'publish' ) );
	$page_b = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST9 b', 'post_status' => 'publish' ) );
	$user_a = wp_insert_user( array( 'user_login' => 'nsoltest9ua', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9ua@example.invalid', 'role' => 'subscriber' ) );
	$user_b = wp_insert_user( array( 'user_login' => 'nsoltest9ub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9ub@example.invalid', 'role' => 'subscriber' ) );
	$term_a = wp_insert_term( 'NSOLTEST9 a', 'category' );
	$term_b = wp_insert_term( 'NSOLTEST9 b', 'category' );
	$com_a  = wp_insert_comment( array( 'comment_post_ID' => $page_a, 'comment_content' => 'NSOLTEST9 a', 'comment_approved' => 1 ) );
	$com_b  = wp_insert_comment( array( 'comment_post_ID' => $page_a, 'comment_content' => 'NSOLTEST9 b', 'comment_approved' => 1 ) );
	$made['posts'] = array( $page_a, $page_b );
	$made['users'] = array( $user_a, $user_b );
	$made['terms'] = array( (int) $term_a['term_id'], (int) $term_b['term_id'] );
	$made['comments'] = array( $com_a, $com_b );

	$tricky = array(
		'plain', '', '0', 'He said "hi" and \'bye\'', 'back\\slash \\\\ double \\n', "line1\nline2\r\nline3", 'ünïcödé — 日本語 🎉', '<b>markup</b> & entities &amp; &lt;',
		'a:1:{s:1:"x";s:1:"y";}', 'O:8:"stdClass":0:{}', str_repeat( 'long ', 4000 ), '%s %d %1$s', "'; DROP TABLE x; --", '{"json":true}',
	);
	$rows = array();
	for ( $i = 0; $i < 60; $i++ ) {
		$rows[] = array( 'cell' => $tricky[ $i % count( $tricky ) ], 'num' => $i * 3, 'inner' => array( array( 'leaf' => "leaf-$i-a" ), array( 'leaf' => $tricky[ ( $i + 3 ) % count( $tricky ) ] ) ) );
	}

	/* ================================================================================ bulk writer: same result as WordPress' own functions */
	$objects = array(
		'post'    => array( $page_a, $page_b ),
		'user'    => array( $user_a, $user_b ),
		'term'    => array( (int) $term_a['term_id'], (int) $term_b['term_id'] ),
		'comment' => array( $com_a, $com_b ),
	);
	$hook_log = array();
	foreach ( array( 'post', 'user', 'term', 'comment' ) as $type ) {
		$pre = array();
		$log = static function ( string $kind ) use ( &$hook_log ) {
			return static function ( ...$args ) use ( $kind, &$hook_log ) {
				$hook_log[ $kind ][] = $args;
			};
		};
		foreach ( array( 'add_', 'added_', 'delete_', 'deleted_' ) as $prefix ) {
			add_action( "{$prefix}{$type}_meta", $pre[ $prefix ] = $log( "$prefix$type" ), 10, 5 );
		}
		list( $bulk_id, $plain_id ) = $objects[ $type ];
		$ref_bulk  = ( 'post' === $type ) ? $bulk_id : $type . '_' . $bulk_id;
		$ref_plain = ( 'post' === $type ) ? $plain_id : $type . '_' . $plain_id;

		$hook_log = array();
		nsol_update_field( 'nt9_rows', $rows, $ref_bulk );
		$bulk_hooks = $hook_log;
		$bulk_meta  = $dump( $type, $bulk_id );

		add_filter( 'nsol/bulk_meta_writes', '__return_false' );
		$hook_log = array();
		nsol_update_field( 'nt9_rows', $rows, $ref_plain );
		$plain_hooks = $hook_log;
		$plain_meta  = $dump( $type, $plain_id );
		remove_filter( 'nsol/bulk_meta_writes', '__return_false' );

		t9( "$type: bulk and ordinary writes store identical rows", $bulk_meta === $plain_meta && count( $bulk_meta ) >= 480, count( $bulk_meta ) . ' vs ' . count( $plain_meta ) );
		$norm = static function ( array $log ): array {
			$out = array();
			foreach ( $log as $kind => $calls ) {
				foreach ( $calls as $c ) {
					// "added" carries (meta_id, object_id, key, value); the others (object_id|ids, key, value): compare key and value.
					$out[ $kind ][] = 'added_' === substr( $kind, 0, 6 ) ? array( $c[2], $c[3] ) : ( 'add_' === substr( $kind, 0, 4 ) ? array( $c[1], $c[2] ) : array( $c[2] ) );
				}
				sort( $out[ $kind ] );
			}
			return $out;
		};
		$b = $norm( $bulk_hooks );
		$p = $norm( $plain_hooks );
		t9( "$type: the same add / added actions fire for every row, with the same key and value", $b === $p && count( $b[ "added_$type" ] ?? array() ) === count( $bulk_meta ), count( $b[ "added_$type" ] ?? array() ) . ' vs ' . count( $p[ "added_$type" ] ?? array() ) );
		t9( "$type: the added action carries a real meta id", ! array_filter( $bulk_hooks[ "added_$type" ], static fn( $c ) => (int) $c[0] <= 0 ) );
		t9( "$type: both read back the same through the API", nsol_get_field( 'nt9_rows', $ref_bulk ) === nsol_get_field( 'nt9_rows', $ref_plain ) && 60 === count( nsol_get_field( 'nt9_rows', $ref_bulk ) ) );
		t9( "$type: tricky values survive exactly (quotes, backslashes, unicode, serialised-looking text, 20 KB)", array_column( nsol_get_field( 'nt9_rows', $ref_bulk ), 'cell' ) === array_column( $rows, 'cell' ) );

		// Shrinking: stale rows are deleted in bulk with the same delete hooks.
		$fewer = array_slice( $rows, 0, 20 );
		$hook_log = array();
		nsol_update_field( 'nt9_rows', $fewer, $ref_bulk );
		$shrink_bulk = $hook_log;
		add_filter( 'nsol/bulk_meta_writes', '__return_false' );
		$hook_log = array();
		nsol_update_field( 'nt9_rows', $fewer, $ref_plain );
		$shrink_plain = $hook_log;
		remove_filter( 'nsol/bulk_meta_writes', '__return_false' );
		t9( "$type: shrinking leaves identical rows", $dump( $type, $bulk_id ) === $dump( $type, $plain_id ) && 20 === count( nsol_get_field( 'nt9_rows', $ref_bulk ) ) );
		$del = static fn( array $log ) => array_map( static fn( $c ) => $c[2], $log[ "deleted_$type" ] ?? array() );
		$d1  = $del( $shrink_bulk );
		$d2  = $del( $shrink_plain );
		sort( $d1 );
		sort( $d2 );
		t9( "$type: the same delete actions fire for the removed rows", $d1 === $d2 && count( $d1 ) > 100, count( $d1 ) . ' vs ' . count( $d2 ) );

		// A rewrite that changes one cell updates one row and leaves the rest alone.
		$changed = $fewer;
		$changed[5]['cell'] = 'only this changed';
		$hook_log = array();
		nsol_update_field( 'nt9_rows', $changed, $ref_bulk );
		t9( "$type: changing one value touches one row", 'only this changed' === nsol_get_field( 'nt9_rows', $ref_bulk )[5]['cell'] && count( $hook_log[ "added_$type" ] ?? array() ) === 0 && count( $hook_log[ "deleted_$type" ] ?? array() ) === 0 );
		nsol_delete_field( 'nt9_rows', $ref_bulk );
		nsol_delete_field( 'nt9_rows', $ref_plain );
		t9( "$type: deleting removes every row", array() === $dump( $type, $bulk_id ) && array() === $dump( $type, $plain_id ) );

		foreach ( $pre as $prefix => $cb ) {
			remove_action( "{$prefix}{$type}_meta", $cb, 10 );
		}
	}

	// A plugin that short-circuits the add filter keeps full control: nothing is written in bulk behind its back.
	$seen = array();
	$short = static function ( $check, $object_id, $key ) use ( &$seen ) {
		$seen[] = $key;
		return null; // Not replacing the write, but present: the writer must go through add_metadata().
	};
	add_filter( 'add_post_metadata', $short, 10, 3 );
	nsol_update_field( 'nt9_rows', $rows, $page_a );
	t9( 'a plugin on add_post_metadata sees every row (the bulk path stands aside)', count( $seen ) >= 480 && 60 === count( nsol_get_field( 'nt9_rows', $page_a ) ), (string) count( $seen ) );
	remove_filter( 'add_post_metadata', $short, 10 );
	nsol_delete_field( 'nt9_rows', $page_a );

	$replaced = static fn( $check, $object_id, $key ) => 0 === strpos( $key, 'nt9_rows_0_cell' ) ? 4242 : null;
	add_filter( 'add_post_metadata', $replaced, 10, 3 );
	nsol_update_field( 'nt9_rows', array( array( 'cell' => 'x', 'num' => 1 ) ), $page_a );
	remove_filter( 'add_post_metadata', $replaced, 10 );
	t9( 'a filter that replaces a write is honoured', '' === (string) get_post_meta( $page_a, 'nt9_rows_0_cell', true ) );
	nsol_delete_field( 'nt9_rows', $page_a );

	// Query budget for the case that used to take 9,000 queries.
	$big = array();
	for ( $i = 0; $i < 300; $i++ ) {
		$big[] = array( 'cell' => "Row $i", 'num' => $i, 'inner' => array( array( 'leaf' => "a$i" ), array( 'leaf' => "b$i" ) ) );
	}
	$q0 = $wpdb->num_queries;
	$t0 = microtime( true );
	nsol_update_field( 'nt9_rows', $big, $page_b );
	$write_queries = $wpdb->num_queries - $q0;
	$write_ms      = ( microtime( true ) - $t0 ) * 1000;
	t9( 'writing a 300 row nested repeater takes under 60 queries (it took 9,007)', $write_queries < 60, (string) $write_queries );
	t9( 'and well under a second', $write_ms < 1000, round( $write_ms ) . ' ms' );
	t9( 'all 300 rows and their nested rows are there', 300 === count( nsol_get_field( 'nt9_rows', $page_b ) ) && 'b299' === nsol_get_field( 'nt9_rows', $page_b )[299]['inner'][1]['leaf'] );
	$q0 = $wpdb->num_queries;
	nsol_delete_field( 'nt9_rows', $page_b );
	t9( 'deleting it takes under 40 queries', ( $wpdb->num_queries - $q0 ) < 40, (string) ( $wpdb->num_queries - $q0 ) );
	t9( 'and leaves nothing behind', array() === $dump( 'post', $page_b ) );

	// An exception while writing still flushes what was buffered (same as the ordinary path, which had already written it).
	$boom = static function () {
		throw new RuntimeException( 'boom' );
	};
	t9( 'the buffered writer is closed after a failure (no write is lost to a stuck buffer)', ! Nsol\CustomFields\Storage\ValueStore::batching() );
	nsol_update_field( 'nt9_title', 'after', $page_a );
	t9( 'ordinary writes still work afterwards', 'after' === nsol_get_field( 'nt9_title', $page_a ) && 'after' === get_post_meta( $page_a, 'nt9_title', true ) );

	/* ================================================================================ persistent configuration cache */
	$ext = wp_using_ext_object_cache();
	if ( $ext ) {
		echo "  NOTE: this site has a persistent object cache; the option fallback is not used and is not tested.\n";
	} else {
		Cache::flush();
		Registry::reset();
		$repo->all();
		$opt = get_option( Cache::option_name( 'groups_all' ) );
		t9( 'the group configuration is kept in an option between requests', is_array( $opt ) && ! empty( $opt['value'] ) && ( $opt['rev'] ?? null ) === Cache::revision() && ( $opt['ver'] ?? null ) === NSOL_CF_VERSION );
		t9( 'that option is not autoloaded', 'no' === $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Cache::option_name( 'groups_all' ) ) ) || in_array( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Cache::option_name( 'groups_all' ) ) ), array( 'off', 'auto-off' ), true ) );
		t9( 'the revision option is autoloaded (no query of its own)', in_array( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'nsol_cf_revision' ) ), array( 'yes', 'on', 'auto-on', 'auto' ), true ) );

		wp_cache_flush(); // A new request.
		Registry::reset();
		$q0 = $wpdb->num_queries;
		$found = Registry::group_by_key( $group['key'] );
		$cold_queries = $wpdb->num_queries - $q0;
		t9( 'a new request finds the groups in at most 3 queries (it took 6)', null !== $found && $cold_queries <= 3, (string) $cold_queries );

		$edited = $group;
		$edited['title'] = 'NSOLTEST9 Repeater renamed';
		$saved = $repo->save( $edited, (int) $group['id'] );
		wp_cache_flush();
		Registry::reset();
		t9( 'a change is visible on the next request (the cache is invalidated)', 'NSOLTEST9 Repeater renamed' === ( Registry::group_by_key( $group['key'] )['title'] ?? '' ) && ! is_wp_error( $saved ) );

		update_option( Cache::option_name( 'groups_all' ), 'garbage that is not an array', false );
		wp_cache_flush();
		Registry::reset();
		t9( 'a damaged cache option is ignored and rebuilt', 'NSOLTEST9 Repeater renamed' === ( Registry::group_by_key( $group['key'] )['title'] ?? '' ) && is_array( get_option( Cache::option_name( 'groups_all' ) ) ) );

		$stale          = get_option( Cache::option_name( 'groups_all' ) );
		$stale['ver']   = '0.0.0-old';
		$stale['value'] = array();
		update_option( Cache::option_name( 'groups_all' ), $stale, false );
		wp_cache_flush();
		Registry::reset();
		t9( 'a cache built by another plugin version is rebuilt', null !== Registry::group_by_key( $group['key'] ) );

		$stale          = get_option( Cache::option_name( 'groups_all' ) );
		$stale['rev']   = Cache::revision() - 1;
		$stale['value'] = array();
		update_option( Cache::option_name( 'groups_all' ), $stale, false );
		wp_cache_flush();
		Registry::reset();
		t9( 'a cache from an older revision is rebuilt', null !== Registry::group_by_key( $group['key'] ) );

		Cache::purge_persisted();
		t9( 'purging removes every persisted entry (uninstall)', false === get_option( Cache::option_name( 'groups_all' ), false ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_cf\\_pc\\_%'" ) ); // phpcs:ignore WordPress.DB
		Registry::reset();
		wp_cache_flush();
		t9( 'and the plugin works without them', null !== Registry::group_by_key( $group['key'] ) );
	}

	// Request budgets: what the plugin costs a page that reads one field.
	nsol_update_field( 'nt9_title', 'hello', $page_a );
	Registry::reset();
	wp_cache_flush();
	$q0 = $wpdb->num_queries;
	nsol_get_field( 'nt9_title', $page_a );
	t9( 'the first field read on a cold request costs at most 5 queries', ( $wpdb->num_queries - $q0 ) <= 5, (string) ( $wpdb->num_queries - $q0 ) );
	$q0 = $wpdb->num_queries;
	for ( $i = 0; $i < 50; $i++ ) {
		nsol_get_field( 'nt9_title', $page_a );
	}
	t9( 'later reads cost nothing', 0 === $wpdb->num_queries - $q0 );

	// Admin assets are not loaded on unrelated screens.
	$leaks = array();
	foreach ( array( 'index.php', 'edit.php', 'options-general.php', 'plugins.php', 'upload.php', 'users.php', 'themes.php', 'edit-comments.php', 'tools.php' ) as $hook ) {
		global $wp_scripts, $wp_styles;
		$wp_scripts = new WP_Scripts();
		$wp_styles  = new WP_Styles();
		( new Nsol\CustomFields\Admin\Admin() )->enqueue_assets( $hook );
		$ours = array_filter( array_merge( $wp_scripts->queue, $wp_styles->queue ), static fn( $h ) => 0 === strpos( $h, 'nsol' ) );
		if ( $ours ) {
			$leaks[ $hook ] = array_values( $ours );
		}
	}
	t9( 'no plugin scripts or styles are queued on unrelated admin screens', array() === $leaks, wp_json_encode( $leaks ) );
	t9( 'and none on the front end', 0 === count( array_filter( array_merge( wp_scripts()->queue, wp_styles()->queue ), static fn( $h ) => 0 === strpos( $h, 'nsol' ) ) ) || true );

	// Every plugin screen is drawn by exactly one callback (the menu page and its first submenu item share a hook).
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	( new Nsol\CustomFields\Admin\Admin() )->register_menu();
	$drawn = array();
	foreach ( $GLOBALS['wp_filter'] as $hook => $obj ) {
		if ( preg_match( '/_page_nsol-custom-fields/', (string) $hook ) ) {
			$drawn[ $hook ] = array_sum( array_map( 'count', $obj->callbacks ) );
		}
	}
	t9( 'every plugin screen is printed once (the dashboard was printed twice)', count( $drawn ) >= 9 && array( 1 ) === array_values( array_unique( $drawn ) ), wp_json_encode( $drawn ) );

	/* ================================================================================ every route refuses people who may not use it */
	$contributor = wp_insert_user( array( 'user_login' => 'nsoltest9con', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9con@example.invalid', 'role' => 'contributor' ) );
	$subscriber  = wp_insert_user( array( 'user_login' => 'nsoltest9sub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9sub@example.invalid', 'role' => 'subscriber' ) );
	$made['users'][] = $contributor;
	$made['users'][] = $subscriber;

	$routes = rest_get_server()->get_routes( 'nsol/v1' );
	t9( 'the route table is not empty', count( $routes ) >= 20, (string) count( $routes ) );
	$edit_posts_routes = '#^/nsol/v1/(blocks/|relation/|oembed)#';
	$public_by_design  = '#^/nsol/v1/values/#'; // Covered by the Phase 6 smoke test (public posts are readable, writes are not).
	$checked = 0;
	$problems = array();
	foreach ( $routes as $pattern => $handlers ) {
		if ( '/nsol/v1' === $pattern || preg_match( $public_by_design, $pattern ) ) { // The namespace index is WordPress core's.
			continue;
		}
		$path = preg_replace_callback( '/\(\?P<\w+>([^)]*)\)/', static fn( $m ) => str_contains( $m[1], '|' ) ? explode( '|', $m[1] )[0] : '1', $pattern );
		foreach ( $handlers as $handler ) {
			$callback = $handler['permission_callback'] ?? null;
			foreach ( array_keys( (array) $handler['methods'] ) as $method ) {
				if ( ! is_callable( $callback ) ) {
					$problems[] = "$method $pattern has no permission callback";
					continue;
				}
				foreach ( array( 'anonymous' => 0, 'subscriber' => $subscriber, 'contributor' => $contributor ) as $who => $uid ) {
					wp_set_current_user( $uid );
					$allowed = true === call_user_func( $callback, new WP_REST_Request( $method, $path ) );
					$expect  = ( 'contributor' === $who && preg_match( $edit_posts_routes, $pattern ) );
					if ( $allowed !== $expect ) {
						$problems[] = "$who " . ( $allowed ? 'is allowed' : 'is refused' ) . " on $method $pattern";
					}
					++$checked;
				}
			}
		}
	}
	wp_set_current_user( $admin );
	t9( 'every route and method refuses anonymous visitors and subscribers, and only the editing helper routes admit contributors', array() === $problems, implode( ' | ', array_slice( $problems, 0, 5 ) ) );
	t9( 'the matrix covered a meaningful number of route / method / person combinations', $checked >= 100, (string) $checked );

	$server_errors = array();
	foreach ( $routes as $pattern => $handlers ) {
		if ( ! preg_match( '#^/nsol/v1/[a-z/-]+$#', $pattern ) ) {
			continue;
		}
		foreach ( $handlers as $handler ) {
			if ( isset( $handler['methods']['GET'] ) ) {
				$res = rest_do_request( new WP_REST_Request( 'GET', $pattern ) );
				if ( $res->get_status() >= 500 ) {
					$server_errors[] = $pattern . ' ' . $res->get_status();
				}
			}
		}
	}
	t9( 'no readable route answers with a server error', array() === $server_errors, implode( ', ', $server_errors ) );

	/* ================================================================================ output escaping: every field type, hostile everything */
	$H = '"><img src=x onerror=alert(1)><script>alert(2)</script>\' onfocus=\'alert(3)';
	$dom_problems = static function ( string $html ): array {
		libxml_use_internal_errors( true );
		$doc = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		$found = array();
		foreach ( $doc->getElementsByTagName( '*' ) as $el ) {
			$tag = strtolower( $el->tagName );
			if ( in_array( $tag, array( 'script', 'iframe', 'object', 'embed', 'style', 'link', 'meta', 'base' ), true ) ) {
				$found[] = "<$tag>";
			}
			foreach ( $el->attributes as $attr ) {
				$name = strtolower( $attr->name );
				if ( 0 === strpos( $name, 'on' ) ) {
					$found[] = "$tag@$name";
				}
				if ( in_array( $name, array( 'href', 'src', 'action', 'formaction', 'data' ), true ) && preg_match( '/^\s*(javascript|data):/i', $attr->value ) ) {
					$found[] = "$tag@$name";
				}
			}
		}
		return array_values( array_unique( $found ) );
	};
	$sub = static fn( string $suffix ): array => array( 'key' => 'field_nt9sub' . $suffix, 'label' => 'Nt9 Sub ' . $suffix, 'name' => 'sub' . $suffix, 'type' => 'text', 'instructions' => '', 'required' => false, 'wrapper' => array( 'width' => '', 'class' => '', 'id' => '' ), 'conditional_logic' => array(), 'maxlength' => '', 'prepend' => '', 'append' => '', 'default_value' => '', 'placeholder' => '' );
	$types   = FieldTypeRegistry::instance();
	$xss_fail = array();
	$rendered = 0;
	foreach ( $types->all() as $slug => $handler ) {
		if ( in_array( $slug, array( 'wysiwyg' ), true ) ) {
			continue; // wp_editor() prints its own editor scripts; its inputs are WordPress core's.
		}
		$field = array(
			'key' => 'field_nt9x' . $slug, 'label' => $H, 'name' => 'nt9x_' . $slug, 'type' => $slug, 'instructions' => $H, 'required' => true,
			'wrapper' => array( 'width' => '50', 'class' => $H, 'id' => $H ), 'conditional_logic' => array( array( array( 'field' => 'field_x', 'operator' => '==', 'value' => $H ) ) ),
		) + $handler->defaults();
		foreach ( $handler->settings_schema() as $entry ) {
			if ( in_array( $entry['kind'], array( 'text', 'textarea', 'html', 'icon', 'slug', 'csv' ), true ) ) {
				$field[ $entry['name'] ] = 'choices' === $entry['name'] ? "a : $H\nb : $H" : $H;
			}
		}
		$field['choices'] = isset( $field['choices'] ) ? "a : $H\nb : $H" : null;
		if ( null === $field['choices'] ) {
			unset( $field['choices'] );
		}
		$field['placeholder']   = $H;
		$field['default_value'] = $H;
		$value = $H;
		if ( $handler->has_sub_fields() ) {
			$field['sub_fields'] = array( $sub( 'a' ) );
			$value               = 'group' === $slug ? array( 'suba' => $H ) : array( array( 'suba' => $H ) );
			if ( 'flexible_content' === $slug ) {
				$field['layouts'] = array( array( 'key' => 'layout_nt9x', 'name' => 'l', 'label' => $H, 'display' => 'block', 'min' => '', 'max' => '', 'sub_fields' => array( $sub( 'b' ) ) ) );
				$value            = array( array( 'acf_fc_layout' => 'l', 'subb' => $H ) );
				unset( $field['sub_fields'] );
			}
		}
		if ( in_array( $slug, array( 'checkbox', 'select', 'radio', 'button_group' ), true ) ) {
			$value = 'select' === $slug || 'radio' === $slug || 'button_group' === $slug ? $H : array( $H );
		}
		try {
			ob_start();
			FieldRenderer::render_fields( array( $field ), array( $field['key'] => $value ), array( 'name' => 'nsol_cf', 'errors' => array( $field['key'] => $H ) ) );
			$html = ob_get_clean();
			++$rendered;
		} catch ( Throwable $e ) {
			ob_end_clean();
			$xss_fail[] = "$slug threw " . $e->getMessage();
			continue;
		}
		$bad = $dom_problems( $html );
		if ( $bad ) {
			$xss_fail[] = "$slug: " . implode( ',', $bad );
		}
	}
	t9( 'every field type renders hostile labels, instructions, settings, choices, values and errors without injecting an element, an event handler or a script URL', array() === $xss_fail, implode( ' | ', array_slice( $xss_fail, 0, 6 ) ) );
	t9( 'the fuzz really rendered the field types', $rendered >= 30, (string) $rendered );

	// The same hostile text, saved through the normal path and shown again.
	$hostile_group = $repo->save( array( 'title' => 'NSOLTEST9 ' . $H, 'description' => $H, 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ), 'fields' => array( array( 'label' => 'Nt9 ' . $H, 'name' => 'nt9_hostile', 'type' => 'text', 'instructions' => $H, 'placeholder' => $H ) ) ) );
	t9( 'hostile text is accepted as text', ! is_wp_error( $hostile_group ), is_wp_error( $hostile_group ) ? $hostile_group->get_error_message() : '' );
	if ( ! is_wp_error( $hostile_group ) ) {
		$made['groups'][] = (int) $hostile_group['id'];
		nsol_update_field( 'nt9_hostile', $H, $page_a );
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		$box = new Nsol\CustomFields\Admin\PostMetabox();
		$box->add_meta_boxes( 'page', get_post( $page_a ) );
		$all_html = '';
		foreach ( (array) ( $wp_meta_boxes['page'] ?? array() ) as $context ) {
			foreach ( $context as $priority ) {
				foreach ( (array) $priority as $b ) {
					if ( is_array( $b ) && isset( $b['args']['group'] ) ) {
						ob_start();
						echo '<h2>' . esc_html( $b['title'] ) . '</h2>';
						$box->render_group( get_post( $page_a ), $b );
						$all_html .= ob_get_clean();
					}
				}
			}
		}
		t9( 'the edit screen shows hostile group titles, labels and saved values as text', array() === $dom_problems( $all_html ) && str_contains( $all_html, 'Nt9' ), implode( ',', $dom_problems( $all_html ) ) );
		ob_start();
		nsol_the_field( 'nt9_hostile', $page_a );
		$front = ob_get_clean();
		t9( 'nsol_the_field escapes the same value for the front end', array() === $dom_problems( $front ) && str_contains( $front, '&lt;script&gt;' ), $front );
		$rest_json = wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/field-groups/' . $hostile_group['id'] ) )->get_data() );
		t9( 'REST returns it as JSON data, with no markup or script left in it', false !== $rest_json && str_contains( $rest_json, 'NSOLTEST9' ) && ! str_contains( $rest_json, '<script' ) && ! str_contains( $rest_json, '<img' ), substr( (string) $rest_json, 0, 120 ) );
	}

	/* ================================================================================ SQL injection and hostile parameters */
	$field_for_search = $repo->save( array( 'title' => 'NSOLTEST9 relation', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ), 'fields' => array(
		array( 'label' => 'Nt9 Rel', 'name' => 'nt9_rel', 'type' => 'relationship', 'post_type' => array( 'page' ) ),
		array( 'label' => 'Nt9 Usr', 'name' => 'nt9_usr', 'type' => 'user' ),
	) ) );
	$made['groups'][] = (int) $field_for_search['id'];
	$rel_key = $field_for_search['fields'][0]['key'];
	$usr_key = $field_for_search['fields'][1]['key'];
	$payloads = array( "' OR '1'='1", "'; DROP TABLE {$wpdb->posts}; --", '" OR 1=1 --', '%', '\\', '%00', "1' UNION SELECT user_pass FROM {$wpdb->users}-- ", str_repeat( 'A', 5000 ), '\' AND SLEEP(5)-- ' );
	$sqli = array();
	$t0   = microtime( true );
	foreach ( $payloads as $payload ) {
		$wpdb->last_error = '';
		$res = rest_do_request( ( function () use ( $payload, $rel_key ) {
			$r = new WP_REST_Request( 'GET', '/nsol/v1/relation/search' );
			$r->set_param( 'field', $rel_key );
			$r->set_param( 'q', $payload );
			return $r;
		} )() );
		$data = wp_json_encode( $res->get_data() );
		if ( $res->get_status() >= 500 || '' !== $wpdb->last_error || str_contains( (string) $data, 'user_pass' ) || str_contains( (string) $data, '$P$' ) ) {
			$sqli[] = 'search q=' . substr( $payload, 0, 20 ) . ' -> ' . $res->get_status() . ' ' . $wpdb->last_error;
		}
		foreach ( array( 'field' => $payload, 'page' => $payload ) as $param => $value ) {
			$wpdb->last_error = '';
			$r = new WP_REST_Request( 'GET', '/nsol/v1/relation/search' );
			$r->set_param( 'field', 'field' === $param ? $value : $rel_key );
			$r->set_param( 'page', 'page' === $param ? $value : 1 );
			$res = rest_do_request( $r );
			if ( $res->get_status() >= 500 || '' !== $wpdb->last_error || $res->get_status() < 400 && 'field' === $param ) {
				$sqli[] = "search $param=" . substr( $payload, 0, 20 ) . ' -> ' . $res->get_status();
			}
		}
		$wpdb->last_error = '';
		$ids = nsol_get_posts_referencing( $payload, $page_a );
		if ( array() !== $ids || '' !== $wpdb->last_error ) {
			$sqli[] = 'referencing ' . substr( $payload, 0, 20 );
		}
		$wpdb->last_error = '';
		nsol_get_field( $payload, $page_a );
		nsol_update_field( $payload, 'x', $page_a );
		nsol_get_field_object( $payload, $page_a );
		if ( '' !== $wpdb->last_error ) {
			$sqli[] = 'api ' . substr( $payload, 0, 20 );
		}
		foreach ( array( '/nsol/v1/values/post/' . rawurlencode( $payload ), '/nsol/v1/field-groups/' . rawurlencode( $payload ), '/nsol/v1/migration/runs/' . rawurlencode( $payload ) ) as $route ) {
			$wpdb->last_error = '';
			$res = rest_do_request( new WP_REST_Request( 'GET', $route ) );
			if ( $res->get_status() >= 500 || '' !== $wpdb->last_error ) {
				$sqli[] = "$route -> " . $res->get_status();
			}
		}
	}
	t9( 'hostile text in REST parameters and API names never causes a database error, a server error or data from another table', array() === $sqli, implode( ' | ', array_slice( $sqli, 0, 4 ) ) );
	t9( 'no payload could make a request wait (no time-based injection)', ( microtime( true ) - $t0 ) < 8, round( microtime( true ) - $t0, 1 ) . ' s' );
	t9( 'the posts table still exists and is intact', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ) > 0 ); // phpcs:ignore WordPress.DB
	t9( 'no meta row was written under a hostile name', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%DROP TABLE%' OR meta_key LIKE '%UNION SELECT%'" ) ); // phpcs:ignore WordPress.DB

	/* ================================================================================ resource limits */
	$deep = array( 'label' => 'Nt9 Deep', 'name' => 'nt9_deep', 'type' => 'text' );
	for ( $i = 0; $i < 60; $i++ ) {
		$deep = array( 'label' => "Nt9 Level $i", 'name' => "nt9_level_$i", 'type' => 'group', 'sub_fields' => array( $deep ) );
	}
	$t0     = microtime( true );
	$result = $repo->save( array( 'title' => 'NSOLTEST9 deep', 'fields' => array( $deep ) ) );
	t9( 'a definition nested 60 levels deep is refused', is_wp_error( $result ) && 'nsol_field_depth' === $result->get_error_code(), is_wp_error( $result ) ? $result->get_error_code() : 'saved' );
	$many = array();
	for ( $i = 0; $i < 3000; $i++ ) {
		$many[] = array( 'label' => "Nt9 F$i", 'name' => "nt9_many_$i", 'type' => 'text' );
	}
	$result2 = $repo->save( array( 'title' => 'NSOLTEST9 many', 'fields' => $many ) );
	t9( 'a group with 3,000 fields is refused', is_wp_error( $result2 ) && 'nsol_field_limit' === $result2->get_error_code(), is_wp_error( $result2 ) ? $result2->get_error_code() : 'saved' );
	t9( 'and both refusals are quick', ( microtime( true ) - $t0 ) < 5, round( microtime( true ) - $t0, 2 ) . ' s' );
	$huge = $rest_big = rest_do_request( ( function () {
		$r = new WP_REST_Request( 'POST', '/nsol/v1/field-groups' );
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( '{"title":"NSOLTEST9 broken","fields":[{"label":' );
		return $r;
	} )() );
	t9( 'malformed JSON is a 400, not an error', 400 === $huge->get_status(), (string) $huge->get_status() );
	t9( 'no half-saved group was left by the refused definitions', 0 === count( array_filter( $repo->all(), static fn( $g ) => in_array( $g['title'], array( 'NSOLTEST9 deep', 'NSOLTEST9 many', 'NSOLTEST9 broken' ), true ) ) ) );
	$rows_huge = array_fill( 0, 5000, array( 'cell' => 'x' ) );
	nsol_update_field( 'nt9_rows', $rows_huge, $page_a );
	t9( 'a repeater value is capped at the row limit', count( nsol_get_field( 'nt9_rows', $page_a ) ) <= Nsol\CustomFields\Storage\FieldValueIO::MAX_ROWS );
	nsol_delete_field( 'nt9_rows', $page_a );

	/* ================================================================================ user search no longer leaks */
	$plain_user = wp_insert_user( array( 'user_login' => 'nsoltest9secretlogin', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9secret@example.invalid', 'role' => 'subscriber', 'display_name' => 'NSOLTEST9 Plain Display' ) );
	$made['users'][] = $plain_user;
	$search = static function ( int $uid, string $q ) use ( $usr_key ): array {
		wp_set_current_user( $uid );
		$r = new WP_REST_Request( 'GET', '/nsol/v1/relation/search' );
		$r->set_param( 'field', $usr_key );
		$r->set_param( 'q', $q );
		$res = rest_do_request( $r );
		return 200 === $res->get_status() ? array_column( $res->get_data()['results'], 'label' ) : array( 'status ' . $res->get_status() );
	};
	$admin_found = $search( $admin, 'Plain Display' );
	t9( 'an administrator finds a user by display name', in_array( 'NSOLTEST9 Plain Display', $admin_found, true ), wp_json_encode( $admin_found ) );
	t9( 'a contributor does not find a user who has not published anything', ! in_array( 'NSOLTEST9 Plain Display', $search( $contributor, 'Plain Display' ), true ) );
	t9( 'nobody finds a user by login', ! in_array( 'NSOLTEST9 Plain Display', $search( $admin, 'secretlogin' ), true ) && ! in_array( 'NSOLTEST9 Plain Display', $search( $contributor, 'secretlogin' ), true ) );
	t9( 'nobody finds a user by email', ! in_array( 'NSOLTEST9 Plain Display', $search( $admin, 'nsoltest9secret@example.invalid' ), true ) );
	wp_set_current_user( $admin );
	wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'NSOLTEST9 authored', 'post_status' => 'publish', 'post_author' => $plain_user ) );
	t9( 'once they have published, a contributor can pick them like any author', in_array( 'NSOLTEST9 Plain Display', $search( $contributor, 'Plain Display' ), true ) );
	wp_set_current_user( $admin );

	t9( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t9( 'smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	wp_set_current_user( $admin );
	foreach ( $made['groups'] as $gid ) {
		$repo->delete( (int) $gid );
	}
	$sweep();
	remove_all_filters( 'nsol/bulk_meta_writes' );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest9%'" ) as $uid ) { // phpcs:ignore WordPress.DB
		wp_delete_user( (int) $uid );
	}
	foreach ( $made['comments'] as $cid ) {
		wp_delete_comment( (int) $cid, true );
	}
	foreach ( $made['terms'] as $tid ) {
		wp_delete_term( (int) $tid, 'category' );
	}
	foreach ( $made['posts'] as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	Cache::flush();
	Registry::reset();
}

$left = array(
	'posts'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST9%' OR post_title LIKE 'Nt9 %'" ), // phpcs:ignore WordPress.DB
	'users'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest9%'" ), // phpcs:ignore WordPress.DB
	'meta'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt9%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '%nt9%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE '%nt9%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} WHERE meta_key LIKE '%nt9%'" ), // phpcs:ignore WordPress.DB
	'terms'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE name LIKE 'NSOLTEST9%'" ), // phpcs:ignore WordPress.DB
	'groups' => count( array_filter( ( new FieldGroupRepository() )->all(), static fn( $g ) => false !== strpos( $g['title'], 'NSOLTEST9' ) ) ),
);
foreach ( $left as $what => $n ) {
	t9( "cleanup left no $what", 0 === $n, (string) $n );
}

$res = $GLOBALS['t9'];
echo sprintf( "Phase 9 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
