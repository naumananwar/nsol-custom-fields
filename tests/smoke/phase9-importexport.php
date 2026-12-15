<?php
/**
 * Native export / import smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase9-importexport.php
 *
 * Exports real field groups and definitions, reads the file back through the parser, imports it into the same site in every
 * conflict mode, adds individual fields, feeds in hostile and broken files, and renders the admin screens.
 * Records are prefixed "NSOLTEST9X" / "nt9x" and removed afterwards, even on failure.
 */

use Nsol\CustomFields\Admin\Pages\ImportExportPage;
use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\ImportExport\Bundle;
use Nsol\CustomFields\ImportExport\Importer;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t9x'] = array( 'pass' => 0, 'fail' => array() );

function t9x( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t9x']['pass'];
		return;
	}
	$GLOBALS['t9x']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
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
wp_set_current_user( $admin );

$repo = new FieldGroupRepository();
$pts  = new DefinitionRepository( KindRegistry::get( 'post-types' ) );
$taxs = new DefinitionRepository( KindRegistry::get( 'taxonomies' ) );
$opts = new DefinitionRepository( KindRegistry::get( 'options-pages' ) );
$blks = new DefinitionRepository( KindRegistry::get( 'blocks' ) );

$sweep = static function () use ( $repo, $pts, $taxs, $opts, $blks, $wpdb ): void {
	foreach ( $repo->all() as $g ) {
		if ( 0 === strpos( $g['title'], 'NSOLTEST9X' ) || false !== strpos( $g['title'], 'NSOLTEST9X' ) ) {
			$repo->delete( (int) $g['id'] );
		}
	}
	foreach ( array( $pts, $taxs, $opts, $blks ) as $r ) {
		foreach ( $r->all() as $d ) {
			$ident = (string) $d[ $r->kind()->identifier() ];
			if ( 0 === strpos( $ident, 'nt9x' ) ) {
				$r->delete( (int) $d['id'] );
			}
		}
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'nsol_field' AND post_title LIKE 'Nt9x %'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt9x%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_nsol_cf_imp_%' OR option_name LIKE '_transient_timeout_nsol_cf_imp_%'" ); // phpcs:ignore WordPress.DB
	Cache::flush();
	Registry::reset();
};
$sweep();

$by_title = static function ( string $title ) use ( $repo ): ?array {
	foreach ( $repo->all() as $g ) {
		if ( $g['title'] === $title ) {
			return $g;
		}
	}
	return null;
};
$titles = static fn( array $items ) => array_column( $items, 'title' );
$actions = static fn( array $plan ) => array_column( $plan['items'], 'action', 'id' );

try {
	/* ================================================================================ fixtures */
	$main = $repo->save( array(
		'title'    => 'NSOLTEST9X Main',
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
		'fields'   => array(
			array( 'label' => 'Nt9x Heading', 'name' => 'nt9x_heading', 'type' => 'text', 'wrapper' => array( 'width' => '50', 'class' => 'keep-class', 'id' => 'keep-wrapper-id' ), 'instructions' => 'Shown first' ),
			array( 'label' => 'Nt9x Mood', 'name' => 'nt9x_mood', 'type' => 'select', 'choices' => "calm : Calm\nbold : Bold" ),
			array( 'label' => 'Nt9x Rows', 'name' => 'nt9x_rows', 'type' => 'repeater', 'sub_fields' => array(
				array( 'label' => 'Nt9x Cell', 'name' => 'cell', 'type' => 'text' ),
				array( 'label' => 'Nt9x Inner', 'name' => 'inner', 'type' => 'group', 'sub_fields' => array( array( 'label' => 'Nt9x Leaf', 'name' => 'leaf', 'type' => 'text' ) ) ),
			) ),
			array( 'label' => 'Nt9x Blocks', 'name' => 'nt9x_blocks', 'type' => 'flexible_content', 'layouts' => array(
				array( 'label' => 'Quote', 'name' => 'quote', 'sub_fields' => array( array( 'label' => 'Nt9x Quote Text', 'name' => 'quote_text', 'type' => 'textarea' ) ) ),
			) ),
		),
	) );
	$other = $repo->save( array(
		'title'    => 'NSOLTEST9X Other',
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ),
		'fields'   => array( array( 'label' => 'Nt9x Other Text', 'name' => 'nt9x_other', 'type' => 'text' ) ),
	) );
	t9x( 'group fixtures saved', ! is_wp_error( $main ) && ! is_wp_error( $other ), is_wp_error( $main ) ? $main->get_error_message() : ( is_wp_error( $other ) ? $other->get_error_message() : '' ) );
	$pt  = $pts->save( array( 'key' => 'nt9xbook', 'singular' => 'NSOLTEST9X Book', 'plural' => 'NSOLTEST9X Books', 'public' => true, 'supports' => array( 'title', 'editor' ) ) );
	$tx  = $taxs->save( array( 'key' => 'nt9xgenre', 'singular' => 'NSOLTEST9X Genre', 'plural' => 'NSOLTEST9X Genres', 'post_types' => array( 'nt9xbook' ) ) );
	$op  = $opts->save( array( 'slug' => 'nt9x-site', 'page_title' => 'NSOLTEST9X Site', 'capability' => 'manage_options' ) );
	$blk = $blks->save( array( 'name' => 'nt9x-hero', 'namespace' => 'nsoltest9x', 'title' => 'NSOLTEST9X Hero' ) );
	t9x( 'definition fixtures saved', ! is_wp_error( $pt ) && ! is_wp_error( $tx ) && ! is_wp_error( $op ) && ! is_wp_error( $blk ), implode( '|', array_map( static fn( $r ) => is_wp_error( $r ) ? $r->get_error_message() : '', array( $pt, $tx, $op, $blk ) ) ) );
	$main_key  = $main['key'];
	$other_key = $other['key'];

	/* ================================================================================ export */
	$all = Bundle::export();
	t9x( 'the export names its format and plugin version', 1 === $all[ Bundle::ROOT ]['format'] && '' !== $all[ Bundle::ROOT ]['plugin_version'] && '' !== $all[ Bundle::ROOT ]['exported_at'] );
	t9x( 'it contains every section that has content', isset( $all['field_groups'], $all['post_types'], $all['taxonomies'], $all['options_pages'], $all['blocks'] ) && ! isset( $all['fields'] ) );
	t9x( 'it contains our groups and definitions', in_array( 'NSOLTEST9X Main', $titles( $all['field_groups'] ), true ) && in_array( 'nt9xbook', array_column( $all['post_types'], 'key' ), true ) && in_array( 'nt9x-hero', array_column( $all['blocks'], 'name' ), true ) );
	$no_ids = static function ( array $node ) use ( &$no_ids ): bool {
		foreach ( $node as $k => $v ) {
			if ( 'id' === $k && is_int( $v ) ) {
				return false;
			}
			if ( is_array( $v ) && ! $no_ids( $v ) ) {
				return false;
			}
		}
		return true;
	};
	$exported_main = array_values( array_filter( $all['field_groups'], static fn( $g ) => 'NSOLTEST9X Main' === $g['title'] ) )[0];
	t9x( 'no database id is exported (groups, fields, definitions)', $no_ids( $all ) );
	t9x( 'a field wrapper\'s CSS id is kept (it is not a database id)', 'keep-wrapper-id' === $exported_main['fields'][0]['wrapper']['id'] );
	t9x( 'nested fields and layouts are exported', 'leaf' === $exported_main['fields'][2]['sub_fields'][1]['sub_fields'][0]['name'] && 'quote_text' === $exported_main['fields'][3]['layouts'][0]['sub_fields'][0]['name'] );
	t9x( 'no value, modified time or other site data leaks in', ! str_contains( Bundle::to_json( $all ), home_url() ) && ! isset( $exported_main['modified'] ) );

	$only = Bundle::export( array( 'field_groups' => array( $main_key ) ) );
	t9x( 'a selection exports only what was chosen', array( 'NSOLTEST9X Main' ) === $titles( $only['field_groups'] ) && ! isset( $only['post_types'] ) );
	$one_def = Bundle::export( array( 'post_types' => array( 'nt9xbook' ) ) );
	t9x( 'a single post type can be exported alone', array( 'nt9xbook' ) === array_column( $one_def['post_types'], 'key' ) && ! isset( $one_def['field_groups'] ) );
	$leaf_key = $exported_main['fields'][2]['sub_fields'][1]['sub_fields'][0]['key'];
	$one_field = Bundle::export( array( 'fields' => array( $leaf_key, $exported_main['fields'][0]['key'] ) ) );
	t9x( 'individual fields (even nested ones) are exported with the group they came from', 2 === count( $one_field['fields'] ?? array() ) && $main_key === $one_field['fields'][0]['group'] && ! isset( $one_field['field_groups'] ) );
	add_filter( 'nsol/export_bundle', $f = static function ( $b ) {
		$b['custom'] = array( 'x' => 1 );
		return $b;
	} );
	t9x( 'the nsol/export_bundle filter can change an export', isset( Bundle::export()['custom'] ) );
	remove_filter( 'nsol/export_bundle', $f );

	$json = Bundle::to_json( $all );
	$parsed = Bundle::parse( $json );
	t9x( 'the file parses back to the same data', ! is_wp_error( $parsed ) && $parsed['bundle']['field_groups'] === $all['field_groups'] && $parsed['bundle']['post_types'] === $all['post_types'] );

	/* ================================================================================ reading files: refused safely */
	$code = static fn( $r ) => is_wp_error( $r ) ? $r->get_error_code() : 'ok';
	t9x( 'text that is not JSON is refused', 'nsol_import_not_json' === $code( Bundle::parse( 'not json {' ) ) && 'nsol_import_not_json' === $code( Bundle::parse( '' ) ) && 'nsol_import_not_json' === $code( Bundle::parse( '"just a string"' ) ) );
	$acf = Bundle::parse( wp_json_encode( array( array( 'key' => 'group_abc', 'title' => 'ACF', 'fields' => array() ) ) ) );
	t9x( 'an ACF export is refused with a pointer to Import / Migration', 'nsol_import_not_ours' === $code( $acf ) && str_contains( $acf->get_error_message(), 'Migration' ) );
	t9x( 'JSON from something else is refused', 'nsol_import_not_ours' === $code( Bundle::parse( '{"a":1}' ) ) && 'nsol_import_not_ours' === $code( Bundle::parse( '[1,2]' ) ) );
	t9x( 'a file from a newer plugin is refused, not half read', 'nsol_import_newer' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 2 ), 'field_groups' => array() ) ) ) ) );
	t9x( 'a bad format version is refused', 'nsol_import_bad_format' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 'one' ) ) ) ) ) && 'nsol_import_bad_format' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 0 ) ) ) ) ) );
	t9x( 'a section that is not a list is refused', 'nsol_import_bad_section' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ), 'field_groups' => array( 'a' => 1 ) ) ) ) ) );
	t9x( 'an item that is not an object is refused', 'nsol_import_bad_item' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ), 'post_types' => array( 'text' ) ) ) ) ) );
	t9x( 'a file with only the header is refused as empty', 'nsol_import_empty' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ) ) ) ) ) );
	t9x( 'too many items are refused', 'nsol_import_too_many' === $code( Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ), 'blocks' => array_fill( 0, Bundle::MAX_ITEMS + 1, array( 'name' => 'x' ) ) ) ) ) ) );
	t9x( 'a file over 5 MB is refused without being decoded', 'nsol_import_too_big' === $code( Bundle::parse( str_repeat( ' ', Bundle::MAX_BYTES + 1 ) ) ) );
	t9x( 'JSON nested deeper than 64 levels is refused', 'nsol_import_not_json' === $code( Bundle::parse( str_repeat( '[', 100 ) . str_repeat( ']', 100 ) ) ) );
	t9x( 'a byte order mark from a text editor is tolerated', 'ok' === $code( Bundle::parse( "\xEF\xBB\xBF" . $json ) ) );
	$extra = Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ), 'blocks' => array( array( 'name' => 'x' ) ), 'surprise' => array( 1 ) ) ) );
	t9x( 'unknown sections are ignored and mentioned', ! is_wp_error( $extra ) && ! isset( $extra['bundle']['surprise'] ) && str_contains( implode( ' ', $extra['notes'] ), 'surprise' ) );

	/* ================================================================================ round trip: delete everything, import the file */
	$before_main  = Bundle::clean_group( $by_title( 'NSOLTEST9X Main' ) );
	$before_other = Bundle::clean_group( $by_title( 'NSOLTEST9X Other' ) );
	$file         = Bundle::export( array( 'field_groups' => array( $main_key, $other_key ), 'post_types' => array( 'nt9xbook' ), 'taxonomies' => array( 'nt9xgenre' ), 'options_pages' => array( 'nt9x-site' ), 'blocks' => array( 'nt9x-hero' ) ) );
	$file_json    = Bundle::to_json( $file );
	foreach ( array( $main, $other ) as $g ) {
		$repo->delete( (int) $g['id'] );
	}
	foreach ( array( array( $pts, 'nt9xbook' ), array( $taxs, 'nt9xgenre' ), array( $opts, 'nt9x-site' ), array( $blks, 'nt9x-hero' ) ) as list( $r, $ident ) ) {
		$r->delete( (int) $r->find_by_identifier( $ident )['id'] );
	}
	t9x( 'everything is gone before the import', null === $by_title( 'NSOLTEST9X Main' ) && null === $pts->find_by_identifier( 'nt9xbook' ) );

	$parsed = Bundle::parse( $file_json );
	$bundle = $parsed['bundle'];
	$plan   = ( new Importer() )->plan( $bundle );
	t9x( 'the preview says create for all 6 items and writes nothing', 6 === $plan['counts']['create'] && 0 === $plan['counts']['fail'] && null === $by_title( 'NSOLTEST9X Main' ) && null === $pts->find_by_identifier( 'nt9xbook' ), wp_json_encode( $plan['counts'] ) . wp_json_encode( array_column( $plan['items'], 'reason' ) ) );
	$res = ( new Importer() )->apply( $bundle );
	t9x( 'importing creates all 6', 6 === $res['counts']['created'] && 0 === $res['counts']['failed'], wp_json_encode( $res['counts'] ) . wp_json_encode( array_filter( array_column( $res['results'], 'message' ) ) ) );
	$after_main  = $by_title( 'NSOLTEST9X Main' );
	$after_other = $by_title( 'NSOLTEST9X Other' );
	t9x( 'the groups come back exactly as they were, with their original keys', null !== $after_main && $before_main === Bundle::clean_group( $after_main ) && $main_key === $after_main['key'] );
	t9x( 'the second group too', null !== $after_other && $before_other === Bundle::clean_group( $after_other ) );
	t9x( 'definitions are back', null !== $pts->find_by_identifier( 'nt9xbook' ) && null !== $taxs->find_by_identifier( 'nt9xgenre' ) && null !== $opts->find_by_identifier( 'nt9x-site' ) && null !== $blks->find_by_identifier( 'nt9x-hero' ) );
	t9x( 'a second export of the imported site equals the file (nothing lost or added)', Bundle::export( array( 'field_groups' => array( $main_key, $other_key ), 'post_types' => array( 'nt9xbook' ), 'taxonomies' => array( 'nt9xgenre' ), 'options_pages' => array( 'nt9x-site' ), 'blocks' => array( 'nt9x-hero' ) ) )['field_groups'] === $file['field_groups'] );
	t9x( 'the imported group works: saved values read back by name', true === nsol_update_field( 'nt9x_heading', 'Hello', wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST9X page', 'post_status' => 'publish' ) ) ) );
	$page = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_title = 'NSOLTEST9X page'" ); // phpcs:ignore WordPress.DB
	t9x( 'and the value uses the imported field key', $main_key && get_post_meta( $page, '_nt9x_heading', true ) === $before_main['fields'][0]['key'] );

	/* ================================================================================ conflicts: skip, update, duplicate */
	$count_groups = static fn() => count( array_filter( $repo->all(), static fn( $g ) => str_contains( $g['title'], 'NSOLTEST9X' ) ) );
	$n0 = $count_groups();
	$plan = ( new Importer() )->plan( $bundle, array( 'mode' => 'skip' ) );
	t9x( 'skip: everything that exists is skipped', 6 === $plan['counts']['skip'] && 0 === $plan['counts']['create'] );
	$res = ( new Importer() )->apply( $bundle, array( 'mode' => 'skip' ) );
	t9x( 'skip: nothing changed', 6 === $res['counts']['skipped'] && $n0 === $count_groups() );
	t9x( 'skip is the default mode, and an unknown mode falls back to it', 6 === ( new Importer() )->plan( $bundle )['counts']['skip'] && 6 === ( new Importer() )->plan( $bundle, array( 'mode' => 'delete-everything' ) )['counts']['skip'] );

	// A field that exists only on this site, a changed label in the file, and a saved value.
	$site_main = $by_title( 'NSOLTEST9X Main' );
	$site_main['fields'][] = array( 'label' => 'Nt9x Site Only', 'name' => 'nt9x_site_only', 'type' => 'text', 'key' => 'field_nt9xsiteonly1' );
	$saved = $repo->save( $site_main, (int) $site_main['id'] );
	t9x( 'a site-only field was added to the fixture', ! is_wp_error( $saved ), is_wp_error( $saved ) ? $saved->get_error_message() : '' );
	$edited = $bundle;
	foreach ( $edited['field_groups'] as $i => $g ) {
		if ( 'NSOLTEST9X Main' === $g['title'] ) {
			$edited['field_groups'][ $i ]['title'] = 'NSOLTEST9X Main Renamed';
			$edited['field_groups'][ $i ]['fields'][0]['label'] = 'Nt9x Heading Changed';
		}
	}
	$edited['post_types'][0]['plural'] = 'NSOLTEST9X Books Updated';
	$plan = ( new Importer() )->plan( $edited, array( 'mode' => 'update' ) );
	t9x( 'update: the preview says update for what exists', 6 === $plan['counts']['update'] );
	$res = ( new Importer() )->apply( $edited, array( 'mode' => 'update' ) );
	t9x( 'update: all six updated', 6 === $res['counts']['updated'] && 0 === $res['counts']['failed'], wp_json_encode( array_filter( array_column( $res['results'], 'message' ) ) ) );
	$upd = $by_title( 'NSOLTEST9X Main Renamed' );
	t9x( 'update: the group took the file\'s title and field label, same record', null !== $upd && (int) $upd['id'] === (int) $site_main['id'] && 'Nt9x Heading Changed' === $upd['fields'][0]['label'] );
	t9x( 'update: the field that only exists on this site is kept', in_array( 'nt9x_site_only', array_column( $upd['fields'], 'name' ), true ) );
	t9x( 'update: the post type took the file\'s labels', 'NSOLTEST9X Books Updated' === $pts->find_by_identifier( 'nt9xbook' )['plural'] );
	t9x( 'update: saved values are untouched', 'Hello' === get_post_meta( $page, 'nt9x_heading', true ) && 'Hello' === nsol_get_field( 'nt9x_heading', $page ) );

	$n1 = $count_groups();
	$plan = ( new Importer() )->plan( $bundle, array( 'mode' => 'duplicate' ) );
	t9x( 'duplicate: the preview says copy', $plan['counts']['duplicate'] >= 4, wp_json_encode( $plan['counts'] ) );
	$res = ( new Importer() )->apply( $bundle, array( 'mode' => 'duplicate' ) );
	t9x( 'duplicate: copies were added', $res['counts']['duplicated'] >= 4 && 0 === $res['counts']['failed'], wp_json_encode( $res['counts'] ) . wp_json_encode( array_filter( array_column( $res['results'], 'message' ) ) ) );
	$copy = $by_title( 'NSOLTEST9X Other (copy)' );
	t9x( 'duplicate: a group copy is inactive, with new keys, and its title says copy', null !== $copy && ! $copy['active'] && $copy['key'] !== $other_key && $copy['fields'][0]['key'] !== $before_other['fields'][0]['key'] );
	t9x( 'duplicate: the original is untouched', $by_title( 'NSOLTEST9X Other' )['active'] && $before_other === Bundle::clean_group( $by_title( 'NSOLTEST9X Other' ) ) );
	t9x( 'duplicate: no field key is used by two groups', ( static function () use ( $repo ) { $keys = array(); foreach ( $repo->all() as $g ) { foreach ( FieldTree::flatten( $g['fields'] ) as $f ) { $keys[] = $f['key']; } } return count( $keys ) === count( array_unique( $keys ) ); } )() );
	$book_copy = $pts->find_by_identifier( 'nt9xbook_copy' );
	t9x( 'duplicate: a definition copy is inactive with a new identifier', null !== $book_copy && ! $book_copy['active'] && 'nt9xbook' !== $book_copy['key'] );
	foreach ( $repo->all() as $g ) {
		if ( false !== strpos( $g['title'], '(copy)' ) && false !== strpos( $g['title'], 'NSOLTEST9X' ) ) {
			$repo->delete( (int) $g['id'] );
		}
	}
	foreach ( array( $pts, $taxs, $opts, $blks ) as $r ) {
		foreach ( $r->all() as $d ) {
			if ( str_contains( (string) $d[ $r->kind()->identifier() ], '_copy' ) || str_contains( (string) $d[ $r->kind()->identifier() ], '-copy' ) ) {
				$r->delete( (int) $d['id'] );
			}
		}
	}

	/* ================================================================================ selection, failures, hostile content */
	$res = ( new Importer() )->apply( $edited, array( 'mode' => 'update', 'select' => array( 'field_groups' => array( $other_key ), 'post_types' => array(), 'taxonomies' => array(), 'options_pages' => array(), 'blocks' => array() ) ) );
	t9x( 'only the selected items are imported (the rest of the file is ignored)', 1 === count( $res['results'] ) && $other_key === $res['results'][0]['id'] );
	$sel = ( new Importer() )->plan( $bundle, array( 'select' => array( 'field_groups' => array() ) ) );
	t9x( 'an empty selection for a section leaves that section out, and a section not mentioned is not restricted', 4 === count( $sel['items'] ) && 0 === count( array_filter( $sel['items'], static fn( $i ) => 'field_groups' === $i['section'] ) ) );

	$mixed = array( Bundle::ROOT => array( 'format' => 1 ), 'field_groups' => array(
		array( 'key' => 'not a valid key!', 'title' => 'NSOLTEST9X Bad key', 'fields' => array() ),
		array( 'key' => 'group_nt9xok1', 'title' => 'NSOLTEST9X Fine', 'location' => array(), 'fields' => array( array( 'key' => 'field_nt9xfine1', 'label' => 'Nt9x Fine', 'name' => 'nt9x_fine', 'type' => 'text' ) ) ),
		array( 'key' => 'group_nt9xbad2', 'title' => 'NSOLTEST9X Unknown type', 'fields' => array( array( 'key' => 'field_nt9xbad2', 'label' => 'Nt9x Bad', 'name' => 'nt9x_bad', 'type' => 'does_not_exist' ) ) ),
		array( 'key' => 'group_nt9xthief', 'title' => 'NSOLTEST9X Thief', 'fields' => array( array( 'key' => $before_other['fields'][0]['key'], 'label' => 'Nt9x Stolen', 'name' => 'nt9x_stolen', 'type' => 'text' ) ) ),
		array( 'title' => 'NSOLTEST9X No key' ),
	), 'post_types' => array( array( 'key' => 'post', 'singular' => 'x', 'plural' => 'x' ), array( 'key' => 'nt9xfine', 'singular' => 'Fine', 'plural' => 'Fines' ) ), 'taxonomies' => array( array( 'key' => 'category', 'singular' => 'x', 'plural' => 'x' ) ) );
	$m = Bundle::parse( wp_json_encode( $mixed ) )['bundle'];
	$plan = ( new Importer() )->plan( $m );
	$acts = $actions( $plan );
	t9x( 'the preview marks bad items as cannot-import with a reason', 'fail' === $acts['not a valid key!'] && 'create' === $acts['group_nt9xok1'] && 'fail' === $acts['group_nt9xbad2'] && 'fail' === $acts['group_nt9xthief'] && 'fail' === $acts['post'] && 'fail' === $acts['category'] && 'create' === $acts['nt9xfine'], wp_json_encode( $acts ) );
	t9x( 'every failure explains itself', 0 === count( array_filter( $plan['items'], static fn( $i ) => 'fail' === $i['action'] && '' === $i['reason'] ) ) );
	t9x( 'a field that already belongs to another group is not taken from it', str_contains( implode( ' ', array_column( array_filter( $plan['items'], static fn( $i ) => 'group_nt9xthief' === $i['id'] ), 'reason' ) ), 'already belongs' ) );
	$res = ( new Importer() )->apply( $m );
	t9x( 'the good items are imported even though others fail', 2 === $res['counts']['created'] && 5 <= $res['counts']['failed'], wp_json_encode( $res['counts'] ) );
	t9x( 'the failed ones left nothing behind', null === $by_title( 'NSOLTEST9X Bad key' ) && null === $by_title( 'NSOLTEST9X Thief' ) && null === $by_title( 'NSOLTEST9X Unknown type' ) && 'Nt9x Other Text' === $by_title( 'NSOLTEST9X Other' )['fields'][0]['label'] );
	$repo->delete( (int) $by_title( 'NSOLTEST9X Fine' )['id'] );
	$pts->delete( (int) $pts->find_by_identifier( 'nt9xfine' )['id'] );

	$H = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
	$hostile = Bundle::parse( wp_json_encode( array( Bundle::ROOT => array( 'format' => 1 ), 'field_groups' => array( array( 'key' => 'group_nt9xhost', 'title' => 'NSOLTEST9X ' . $H, 'description' => $H, 'fields' => array( array( 'key' => 'field_nt9xhost', 'label' => 'Nt9x ' . $H, 'name' => 'nt9x_host', 'type' => 'text', 'instructions' => $H, 'default_value' => 'O:8:"stdClass":0:{}' ) ) ) ) ) ) )['bundle'];
	$res = ( new Importer() )->apply( $hostile );
	t9x( 'hostile text imports as text (and is sanitised like any save)', 1 === $res['counts']['created'] );
	$stored = $repo->find_by_key( 'group_nt9xhost' );
	t9x( 'no script or event handler survives in what was stored', null !== $stored && ! str_contains( wp_json_encode( $stored ), '<script' ) && ! str_contains( wp_json_encode( $stored ), 'onerror' ), substr( wp_json_encode( $stored ), 0, 200 ) );
	t9x( 'a serialised-object string in a file stays a string (nothing is unserialised)', is_string( $stored['fields'][0]['default_value'] ?? '' ) );
	$repo->delete( (int) $stored['id'] );

	/* ================================================================================ individual fields */
	$leaf = $file['field_groups'][0]['title'] === 'NSOLTEST9X Main' ? $file['field_groups'][0] : $file['field_groups'][1];
	$field_bundle = Bundle::parse( Bundle::to_json( Bundle::export( array( 'fields' => array( $leaf['fields'][0]['key'], $leaf['fields'][1]['key'] ) ) ) ) )['bundle'];
	$plan = ( new Importer() )->plan( $field_bundle, array( 'target_group' => $other_key, 'mode' => 'skip' ) );
	t9x( 'a field from another group can be added to a chosen group (it is not in this one yet, but it belongs to Main here)', 2 === $plan['counts']['fail'], wp_json_encode( $plan ) );
	// To really add a field, first remove it from its group (the export is portable: the file travels to another site).
	$main_now = $by_title( 'NSOLTEST9X Main Renamed' );
	$main_now['fields'] = array_values( array_filter( $main_now['fields'], static fn( $f ) => ! in_array( $f['name'], array( 'nt9x_heading', 'nt9x_mood' ), true ) ) );
	$repo->save( $main_now, (int) $main_now['id'] );
	$plan = ( new Importer() )->plan( $field_bundle, array( 'target_group' => $other_key ) );
	t9x( 'once free, the fields can be added to the chosen group', 2 === $plan['counts']['create'], wp_json_encode( $plan['counts'] ) . wp_json_encode( array_column( $plan['items'], 'reason' ) ) );
	$res = ( new Importer() )->apply( $field_bundle, array( 'target_group' => $other_key ) );
	$other_now = $by_title( 'NSOLTEST9X Other' );
	t9x( 'they are appended to the target group with their keys and settings', 2 === $res['counts']['created'] && array( 'nt9x_other', 'nt9x_heading', 'nt9x_mood' ) === array_column( $other_now['fields'], 'name' ) && 'keep-wrapper-id' === $other_now['fields'][1]['wrapper']['id'] );
	$res = ( new Importer() )->apply( $field_bundle, array( 'target_group' => $other_key, 'mode' => 'skip' ) );
	t9x( 'importing them again with skip changes nothing', 2 === $res['counts']['skipped'] && 3 === count( $by_title( 'NSOLTEST9X Other' )['fields'] ) );
	$changed = $field_bundle;
	$changed['fields'][0]['field']['label'] = 'Nt9x Heading Replaced';
	$res = ( new Importer() )->apply( $changed, array( 'target_group' => $other_key, 'mode' => 'update', 'select' => array( 'fields' => array( $changed['fields'][0]['field']['key'] ) ) ) );
	t9x( 'update replaces the field in place (same position)', 1 === $res['counts']['updated'] && 'Nt9x Heading Replaced' === $by_title( 'NSOLTEST9X Other' )['fields'][1]['label'] && 3 === count( $by_title( 'NSOLTEST9X Other' )['fields'] ) );
	$res = ( new Importer() )->apply( $field_bundle, array( 'target_group' => $other_key, 'mode' => 'duplicate' ) );
	$other_now = $by_title( 'NSOLTEST9X Other' );
	t9x( 'duplicate adds copies with new keys and non-clashing names', 2 === $res['counts']['duplicated'] && 5 === count( $other_now['fields'] ) && count( array_unique( array_column( $other_now['fields'], 'name' ) ) ) === 5 && count( array_unique( array_column( $other_now['fields'], 'key' ) ) ) === 5, wp_json_encode( array_column( $other_now['fields'], 'name' ) ) . wp_json_encode( array_column( $res['results'], 'message' ) ) );
	$clash = $field_bundle;
	$clash['fields'][0]['field']['key'] = 'field_nt9xclash1';
	$plan = ( new Importer() )->plan( $clash, array( 'target_group' => $other_key, 'mode' => 'skip', 'select' => array( 'fields' => array( 'field_nt9xclash1' ) ) ) );
	t9x( 'a different field with a name the group already uses is refused', 'fail' === $plan['items'][0]['action'] && str_contains( $plan['items'][0]['reason'], 'named' ), wp_json_encode( $plan['items'] ) );
	$plan = ( new Importer() )->plan( $field_bundle, array( 'target_group' => 'group_doesnotexist' ) );
	t9x( 'a target group that does not exist is refused', 2 === $plan['counts']['fail'] && str_contains( $plan['items'][0]['reason'], 'does not exist' ) );
	$plan = ( new Importer() )->plan( array( Bundle::ROOT => array( 'format' => 1 ), 'fields' => array( array( 'field' => array( 'key' => 'field_nt9xnogrp1', 'label' => 'x', 'name' => 'x', 'type' => 'text' ) ) ) ) );
	t9x( 'with no target at all it asks for one', 'fail' === $plan['items'][0]['action'] && str_contains( $plan['items'][0]['reason'], 'Choose the group' ) );

	/* ================================================================================ developer API */
	$api = nsol_export( array( 'blocks' => true ) );
	t9x( 'nsol_export() returns a bundle', isset( $api['blocks'] ) && 1 === $api[ Bundle::ROOT ]['format'] );
	$dry = nsol_import( $api, array( 'dry_run' => true ) );
	t9x( 'nsol_import() with dry_run only plans', isset( $dry['items'] ) && ! isset( $dry['results'] ) );
	t9x( 'nsol_import() reads JSON text and reports a bad file as WP_Error', is_wp_error( nsol_import( 'nope' ) ) && is_array( nsol_import( wp_json_encode( $api ), array( 'dry_run' => true ) ) ) );
	t9x( 'nsol_import() checks arrays like files', is_wp_error( nsol_import( array( 'blocks' => array( 'x' ) ) ) ) && is_wp_error( nsol_import( array( Bundle::ROOT => array( 'format' => 1 ), 'blocks' => 'x' ) ) ) );
	$seen = array();
	add_action( 'nsol/imported', $h = static function ( $results, $counts ) use ( &$seen ) {
		$seen = array( $results, $counts );
	}, 10, 2 );
	nsol_import( $api, array( 'mode' => 'skip' ) );
	remove_action( 'nsol/imported', $h );
	t9x( 'the nsol/imported action fires with the results', isset( $seen[1]['skipped'] ) && 1 === $seen[1]['skipped'] );
	add_filter( 'nsol/import_bundle', $g = static fn( $b ) => array_diff_key( $b, array( 'blocks' => 1 ) ) );
	t9x( 'the nsol/import_bundle filter can change what is planned', array() === nsol_import( $api, array( 'dry_run' => true ) )['items'] );
	remove_filter( 'nsol/import_bundle', $g );

	/* ================================================================================ the screens */
	$token = ImportExportPage::stage_json( $file_json, 'export.json' );
	t9x( 'a valid file is staged for the preview', is_string( $token ) && 20 === strlen( $token ), is_wp_error( $token ) ? $token->get_error_message() : '' );
	t9x( 'a bad file is not staged', is_wp_error( ImportExportPage::stage_json( 'nope' ) ) );
	t9x( 'upload problems are explained', 'nsol_import_no_file' === $code( ImportExportPage::stage_upload( array() ) ) && 'nsol_import_upload' === $code( ImportExportPage::stage_upload( array( 'error' => UPLOAD_ERR_INI_SIZE ) ) ) && 'nsol_import_upload' === $code( ImportExportPage::stage_upload( array( 'error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'name' => 'x.json' ) ) ) );
	t9x( 'the staged file belongs to the user who uploaded it', null !== ImportExportPage::staged( $token ) );
	$other_user = wp_insert_user( array( 'user_login' => 'nsoltest9xother', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9x@example.invalid', 'role' => 'administrator' ) );
	wp_set_current_user( $other_user );
	t9x( 'another user cannot read or run it', null === ImportExportPage::staged( $token ) && 'nsol_import_expired' === $code( ImportExportPage::run_import( $token, array() ) ) );
	wp_set_current_user( $admin );
	t9x( 'a token that is not shaped like ours is rejected without a lookup', null === ImportExportPage::staged( "../../x" ) && null === ImportExportPage::staged( '' ) && null === ImportExportPage::staged( str_repeat( 'a', 19 ) ) );

	$_GET = array( 'page' => 'nsol-custom-fields-export' );
	ob_start();
	( new Nsol\CustomFields\Admin\Pages\ImportExportPage() )->render();
	$screen = ob_get_clean();
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $screen );
	libxml_clear_errors();
	$xp = new DOMXPath( $dom );
	t9x( 'the main screen has the export and import forms', str_contains( $screen, 'Download export file' ) && str_contains( $screen, 'Upload and preview' ) && str_contains( $screen, 'enctype="multipart/form-data"' ) );
	$unlabeled = array();
	foreach ( $xp->query( '//input[not(@type="hidden") and not(@type="submit")]|//select|//textarea' ) as $el ) {
		$id = $el->getAttribute( 'id' );
		$wrapped = $xp->query( 'ancestor::label', $el )->length > 0;
		$for = $id && $xp->query( '//label[@for="' . $id . '"]' )->length > 0;
		if ( ! $wrapped && ! $for && '' === $el->getAttribute( 'aria-label' ) ) {
			$unlabeled[] = $el->getAttribute( 'name' );
		}
	}
	t9x( 'every control on the main screen has a label', array() === $unlabeled, implode( ',', $unlabeled ) );
	t9x( 'both forms carry a nonce', substr_count( $screen, '_wpnonce' ) >= 2 );
	t9x( 'the export lists our groups to choose from', str_contains( $screen, 'NSOLTEST9X Main Renamed' ) && str_contains( $screen, 'sel[field_groups][]' ) );

	$_GET = array( 'page' => 'nsol-custom-fields-export', 'stage' => $token, 'mode' => 'update' );
	ob_start();
	( new Nsol\CustomFields\Admin\Pages\ImportExportPage() )->render();
	$screen = ob_get_clean();
	t9x( 'the preview lists every item with what will happen', str_contains( $screen, 'Will update' ) && str_contains( $screen, 'NSOLTEST9X Other' ) && str_contains( $screen, 'Nothing has been changed yet' ) );
	t9x( 'an update warns that it cannot be undone from here', str_contains( $screen, 'cannot be undone' ) );
	t9x( 'the preview form posts only the token, mode and chosen items (never the file)', str_contains( $screen, 'name="stage"' ) && str_contains( $screen, 'name="items[]"' ) && ! str_contains( $screen, 'nsol_custom_fields' ) );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $screen );
	t9x( 'the preview has no scripts, and its checkboxes have labels', 0 === $dom->getElementsByTagName( 'script' )->length && substr_count( $screen, 'class="screen-reader-text">Import ' ) >= 6 );
	$_GET = array( 'page' => 'nsol-custom-fields-export', 'stage' => 'bogus' );
	ob_start();
	( new Nsol\CustomFields\Admin\Pages\ImportExportPage() )->render();
	t9x( 'an unknown stage shows an explanation and the upload form again', str_contains( ob_get_clean(), 'no longer available' ) );

	$post = array( 'mode' => 'update', 'items' => array( 'field_groups|' . $other_key, 'field_groups|group_nobody', 'bogus', 'nothing|x' ), 'target_group' => '' );
	$result = ImportExportPage::run_import( $token, $post );
	t9x( 'running the staged import imports only the ticked items that exist in the file', ! is_wp_error( $result ) && 1 === count( $result['results'] ) && $other_key === $result['results'][0]['id'], is_wp_error( $result ) ? $result->get_error_message() : wp_json_encode( $result['counts'] ) );
	t9x( 'the staged copy is deleted after the import', null === ImportExportPage::staged( $token ) );
	t9x( 'selection from the export form: everything, or only what was ticked, never junk', array_keys( ImportExportPage::selection_from_request( array() ) ) === array( 'field_groups', 'post_types', 'taxonomies', 'options_pages', 'blocks' ) && array() === ImportExportPage::selection_from_request( array( 'scope' => 'choose' ) ) && array( 'blocks' => array( 'a' ) ) === ImportExportPage::selection_from_request( array( 'scope' => 'choose', 'sel' => array( 'blocks' => array( 'a', array( 'x' ), '' ), 'evil' => array( 'x' ) ) ) ) );
	$_GET = array();

	// The handlers refuse people who may not use them.
	$sub = wp_insert_user( array( 'user_login' => 'nsoltest9xsub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest9xsub@example.invalid', 'role' => 'subscriber' ) );
	wp_set_current_user( $sub );
	$died = null;
	add_filter(
		'wp_die_handler',
		static function () use ( &$died ) {
			return static function ( $message, $title = '', $args = array() ) use ( &$died ) {
				$died = is_array( $args ) ? ( $args['response'] ?? 0 ) : (int) $args;
				throw new RuntimeException( 'wp_die' );
			};
		},
		99
	);
	foreach ( array( 'handle_export', 'handle_preview', 'handle_apply' ) as $method ) {
		$died = null;
		try {
			( new ImportExportPage() )->{$method}();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		t9x( "$method refuses a subscriber (403)", 403 === $died, (string) $died );
	}
	$died = null;
	try {
		ob_start();
		( new ImportExportPage() )->render();
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	ob_end_clean();
	t9x( 'the screen refuses a subscriber', 403 === $died );
	wp_set_current_user( $admin );
	$died = null;
	$_POST = array( 'action' => ImportExportPage::ACTION_EXPORT );
	try {
		( new ImportExportPage() )->handle_export();
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	t9x( 'the export refuses a request without a valid nonce', null !== $died, (string) $died );
	$_POST = array();

	t9x( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t9x( 'the smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	wp_set_current_user( $admin );
	remove_all_filters( 'wp_die_handler' );
	$_GET = $_POST = array();
	$sweep();
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest9x%'" ) as $uid ) { // phpcs:ignore WordPress.DB
		wp_delete_user( (int) $uid );
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'NSOLTEST9X%' AND post_type NOT LIKE 'nsol\\_%'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	Cache::flush();
	Registry::reset();
}

$left = array(
	'groups'      => count( array_filter( ( new FieldGroupRepository() )->all(), static fn( $g ) => false !== strpos( $g['title'], 'NSOLTEST9X' ) ) ),
	'definitions' => count( array_filter( array_merge( $pts->all(), $taxs->all(), $opts->all(), $blks->all() ), static fn( $d ) => false !== strpos( wp_json_encode( $d ), 'nt9x' ) ) ),
	'posts'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST9X%' OR post_title LIKE 'Nt9x %'" ), // phpcs:ignore WordPress.DB
	'meta'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt9x%'" ), // phpcs:ignore WordPress.DB
	'users'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest9x%'" ), // phpcs:ignore WordPress.DB
	'transients'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nsol\\_cf\\_imp\\_%'" ), // phpcs:ignore WordPress.DB
);
foreach ( $left as $what => $n ) {
	t9x( "cleanup left no $what", 0 === $n, (string) $n );
}

$res = $GLOBALS['t9x'];
echo sprintf( "Export / import smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
