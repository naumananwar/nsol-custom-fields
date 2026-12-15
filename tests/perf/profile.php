<?php
/**
 * Performance profile. Run inside WordPress:  wp eval-file tests/perf/profile.php [--large]
 *
 * Builds a large fixture (50 field groups, ~1,000 fields, a 300 row nested repeater), then measures what a request
 * pays: database queries, time and memory for the things the plugin does on every request, in the admin and on the
 * front end. Prints a table; nothing is asserted here (tests/smoke/phase9.php asserts budgets). Everything it creates is
 * prefixed "NSOLPERF" / "nsolperf" and removed afterwards.
 *
 * Numbers are for the machine and database it runs on: compare runs of the same script, not machines.
 */

use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

global $wpdb;
if ( ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}

$results = array();

/** Measure a callable: queries (counted from $wpdb->queries), milliseconds, peak memory growth in KB. */
$measure = static function ( string $label, callable $fn ) use ( &$results, $wpdb ): mixed {
	$q0  = count( (array) $wpdb->queries );
	$m0  = memory_get_usage();
	$t0  = microtime( true );
	$out = $fn();
	$ms  = ( microtime( true ) - $t0 ) * 1000;
	$results[] = array( $label, count( (array) $wpdb->queries ) - $q0, round( $ms, 1 ), round( ( memory_get_usage() - $m0 ) / 1024 ) );
	return $out;
};

/** Forget every per-request cache the plugin keeps, so a measurement starts from a cold request. */
$cold = static function (): void {
	Registry::reset();
	FieldTypeRegistry::reset();
	wp_cache_flush();
};

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0;
wp_set_current_user( (int) $admin );

$repo   = new FieldGroupRepository();
$groups = array();
$posts  = array();

// ------------------------------------------------------------------ fixture
$build_started = microtime( true );
$types = array( 'text', 'textarea', 'number', 'email', 'url', 'select', 'true_false', 'color_picker', 'date_picker', 'wysiwyg' );
$count_groups = in_array( '--large', $GLOBALS['argv'] ?? array(), true ) ? 100 : 50;
for ( $g = 1; $g <= $count_groups; $g++ ) {
	$fields = array();
	for ( $f = 1; $f <= 20; $f++ ) {
		$type     = $types[ ( $g + $f ) % count( $types ) ];
		$field    = array( 'label' => "Perf G{$g} F{$f}", 'name' => "nsolperf_g{$g}_f{$f}", 'type' => $type );
		if ( 'select' === $type ) {
			$field['choices'] = "a : A\nb : B";
		}
		$fields[] = $field;
	}
	if ( 1 === $g ) {
		$fields[] = array(
			'label' => 'Perf Rows', 'name' => 'nsolperf_rows', 'type' => 'repeater',
			'sub_fields' => array(
				array( 'label' => 'Perf Title', 'name' => 'title', 'type' => 'text' ),
				array( 'label' => 'Perf Qty', 'name' => 'qty', 'type' => 'number' ),
				array( 'label' => 'Perf Items', 'name' => 'items', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Perf Item', 'name' => 'item', 'type' => 'text' ) ) ),
			),
		);
	}
	$saved = $repo->save(
		array(
			'title'    => "NSOLPERF group {$g}",
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 0 === $g % 2 ? 'page' : 'post' ) ) ),
			'fields'   => $fields,
		)
	);
	if ( is_wp_error( $saved ) ) {
		echo 'Fixture failed: ', $saved->get_error_message(), "\n";
		exit( 1 );
	}
	$groups[] = (int) $saved['id'];
}
$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLPERF page', 'post_status' => 'publish' ) );
$posts[] = $page;
Cache::flush();
$build_seconds = round( microtime( true ) - $build_started, 1 );

try {
	$total_fields = array_sum( array_map( static fn( $g ) => count( \Nsol\CustomFields\Storage\FieldTree::flatten( $g['fields'] ) ), $repo->all() ) );

	// ------------------------------------------------------------------ what every request pays
	$cold();
	$measure( 'field type registry: first use (all types)', static fn() => FieldTypeRegistry::instance() );
	$measure( 'field type registry: second use', static fn() => FieldTypeRegistry::instance() );

	$cold();
	$measure( 'registry index: first use, cold request', static fn() => Registry::groups() );
	$measure( 'registry index: second use, same request', static fn() => Registry::groups() );
	// A later request on a site with a persistent object cache: the stored groups are cached, the index is rebuilt.
	Registry::reset();
	$measure( 'registry index: new request, group data already cached', static fn() => Registry::groups() );

	$cold();
	$post = get_post( $page );
	$measure( 'groups for a page (context + matching), cold request', static fn() => Registry::groups_for_context( ContextBuilder::for_post( $post ) ) );
	$measure( 'groups for a page, warm', static fn() => Registry::groups_for_context( ContextBuilder::for_post( $post ) ) );

	// ------------------------------------------------------------------ front end: reading one value
	nsol_update_field( 'nsolperf_g2_f1', 'hello', $page );
	$cold();
	$measure( 'nsol_get_field(), first call, cold request', static fn() => nsol_get_field( 'nsolperf_g2_f1', $page ) );
	$measure( 'nsol_get_field(), second call', static fn() => nsol_get_field( 'nsolperf_g2_f1', $page ) );
	$measure( 'nsol_get_field() x100, same post', static function () use ( $page ) {
		for ( $i = 0; $i < 100; $i++ ) {
			nsol_get_field( 'nsolperf_g2_f' . ( 1 + $i % 20 ), $page );
		}
	} );

	// ------------------------------------------------------------------ large repeater
	$rows = array();
	for ( $i = 0; $i < 300; $i++ ) {
		$rows[] = array( 'title' => "Row $i", 'qty' => $i, 'items' => array( array( 'item' => "a$i" ), array( 'item' => "b$i" ) ) );
	}
	$measure( 'repeater write: 300 rows x (2 + 2 nested)', static fn() => nsol_update_field( 'nsolperf_rows', $rows, $page ) );
	$cold();
	$read = $measure( 'repeater read: 300 rows (cold)', static fn() => nsol_get_field( 'nsolperf_rows', $page ) );
	$measure( 'repeater read: 300 rows (warm)', static fn() => nsol_get_field( 'nsolperf_rows', $page ) );
	$measure( 'repeater loop: nsol_have_rows over 300 rows', static function () use ( $page ) {
		while ( nsol_have_rows( 'nsolperf_rows', $page ) ) {
			nsol_the_row();
			nsol_get_sub_field( 'title' );
		}
	} );
	$measure( 'repeater delete: 300 rows', static fn() => nsol_delete_field( 'nsolperf_rows', $page ) );

	// ------------------------------------------------------------------ admin
	$cold();
	global $wp_meta_boxes;
	$wp_meta_boxes = array();
	$box = new Nsol\CustomFields\Admin\PostMetabox();
	$measure( 'edit screen: register boxes for a page (cold)', static fn() => $box->add_meta_boxes( 'page', $post ) );
	$measure( 'edit screen: render all boxes', static function () use ( $box, $post ) {
		global $wp_meta_boxes;
		ob_start();
		foreach ( (array) ( $wp_meta_boxes['page'] ?? array() ) as $context ) {
			foreach ( $context as $priority ) {
				foreach ( (array) $priority as $b ) {
					if ( is_array( $b ) && isset( $b['args']['group'] ) ) {
						$box->render_group( $post, $b );
					}
				}
			}
		}
		ob_end_clean();
	} );
	$cold();
	$measure( 'REST: field group list (cold)', static fn() => rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/field-groups' ) ) );
	$measure( 'REST: builder config (field types, rules)', static fn() => rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/config' ) ) );
	$measure( 'REST: values of a page', static fn() => rest_do_request( new WP_REST_Request( 'GET', "/nsol/v1/values/post/$page" ) ) );

	// ------------------------------------------------------------------ assets on unrelated screens
	$enqueued = array();
	foreach ( array( 'index.php', 'edit.php', 'options-general.php', 'plugins.php', 'upload.php', 'users.php', 'themes.php', 'edit-comments.php' ) as $hook ) {
		global $wp_scripts, $wp_styles;
		$wp_scripts = new WP_Scripts();
		$wp_styles  = new WP_Styles();
		set_current_screen( $hook );
		( new Nsol\CustomFields\Admin\Admin() )->enqueue_assets( $hook );
		$ours = array_filter( array_merge( $wp_scripts->queue, $wp_styles->queue ), static fn( $h ) => 0 === strpos( $h, 'nsol' ) );
		$enqueued[ $hook ] = count( $ours );
	}

	// ------------------------------------------------------------------ files and memory
	$plugin_files = array_filter( get_included_files(), static fn( $f ) => false !== strpos( $f, '/plugins/nsol-custom-fields/' ) && false === strpos( $f, '/tests/' ) && false === strpos( $f, '/vendor/' ) );

	echo "\nNsol Custom Fields performance profile\n";
	echo str_repeat( '=', 86 ), "\n";
	printf( "Fixture: %d groups, %d fields, built in %ss. Database: %s\n", count( $repo->all() ), $total_fields, $build_seconds, $wpdb->db_version() );
	printf( "Persistent object cache: %s\n", wp_using_ext_object_cache() ? 'yes' : 'no (each request starts cold)' );
	echo str_repeat( '-', 86 ), "\n";
	printf( "%-62s %8s %8s %8s\n", 'Measurement', 'queries', 'ms', 'KB' );
	echo str_repeat( '-', 86 ), "\n";
	foreach ( $results as $r ) {
		printf( "%-62s %8d %8.1f %8d\n", $r[0], $r[1], $r[2], $r[3] );
	}
	echo str_repeat( '-', 86 ), "\n";
	echo 'Plugin assets queued on unrelated admin screens: ', wp_json_encode( $enqueued ), "\n";
	printf( "Plugin PHP files loaded so far in this process: %d; peak memory %.1f MB\n", count( $plugin_files ), memory_get_peak_usage() / 1048576 );
	if ( isset( $GLOBALS['nsol_perf_json'] ) ) {
		$GLOBALS['nsol_perf_json'] = array( 'results' => $results, 'assets' => $enqueued, 'files' => count( $plugin_files ), 'fields' => $total_fields );
	}
} finally {
	foreach ( $posts as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $groups as $gid ) {
		$repo->delete( (int) $gid );
	}
	global $wpdb;
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'nsol_field' AND post_title LIKE 'Perf %'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nsolperf%'" ); // phpcs:ignore WordPress.DB
	Cache::flush();
	Registry::reset();
}
