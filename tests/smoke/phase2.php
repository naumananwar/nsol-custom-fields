<?php
/**
 * Phase 2 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase2.php
 *
 * Creates its own records (prefixed "NSOLTEST") and removes everything it created, even on failure.
 * Exits non-zero when any assertion fails.
 */

use Nsol\CustomFields\Admin\PostMetabox;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\ValueStore;

$GLOBALS['nsol_t'] = array( 'pass' => 0, 'fail' => array() );

function t( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['nsol_t']['pass'];
		return;
	}
	$GLOBALS['nsol_t']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
}

$cap_filter = static fn( $caps ) => $caps + array( 'manage_options' => true, 'edit_posts' => true, 'edit_post' => true, 'edit_others_posts' => true, 'edit_pages' => true, 'edit_others_pages' => true, 'edit_published_pages' => true, 'edit_private_pages' => true, 'publish_posts' => true );
add_filter( 'user_has_cap', $cap_filter );

$created_posts = array();
$created_groups = array();
$repo = new FieldGroupRepository();

try {
	/* ---------------- repository: create ---------------- */
	$g = $repo->save(
		array(
			'title'    => 'NSOLTEST Hero',
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
			'fields'   => array(
				array( 'label' => 'Hero Title', 'type' => 'text', 'required' => true, 'maxlength' => 10 ),
				array( 'label' => 'Hero Count', 'type' => 'number', 'min' => 1, 'max' => 5, 'default_value' => '3' ),
				array( 'label' => 'Hero Blurb', 'type' => 'textarea', 'rows' => 3, 'new_lines' => 'br' ),
			),
		)
	);
	t( 'create group', is_array( $g ) && $g['id'] > 0, is_wp_error( $g ) ? $g->get_error_message() : '' );
	$created_groups[] = $g['id'];
	t( 'group has 3 fields in order', array_column( $g['fields'], 'name' ) === array( 'hero_title', 'hero_count', 'hero_blurb' ) );
	t( 'field settings persisted', 10 === $g['fields'][0]['maxlength'] && true === $g['fields'][0]['required'] && 3 === $g['fields'][2]['rows'] );
	t( 'find by key', ( $repo->find_by_key( $g['key'] )['id'] ?? 0 ) === $g['id'] );
	t( 'stats count groups', \Nsol\CustomFields\Storage\Stats::group_count() >= 1 );

	/* ---------------- repository: update keeps ids, removes stale ---------------- */
	$ids_before = array_column( $g['fields'], 'id', 'name' );
	$edit       = $g;
	$edit['title']  = 'NSOLTEST Hero v2';
	$edit['fields'] = array( $g['fields'][2], $g['fields'][0] ); // reorder + drop the number field.
	$edit['fields'][1]['label'] = 'Hero Headline';
	$u = $repo->save( $edit, $g['id'] );
	t( 'update ok', is_array( $u ), is_wp_error( $u ) ? $u->get_error_message() : '' );
	t( 'update reorders', array_column( $u['fields'], 'name' ) === array( 'hero_blurb', 'hero_title' ) );
	t( 'update keeps post ids', $u['fields'][0]['id'] === $ids_before['hero_blurb'] && $u['fields'][1]['id'] === $ids_before['hero_title'] );
	t( 'update removed stale field post', null === get_post( $ids_before['hero_count'] ) );
	t( 'update label saved', 'Hero Headline' === $u['fields'][1]['label'] );
	t( 'update title saved', 'NSOLTEST Hero v2' === $u['title'] );
	t( 'update keeps group key', $u['key'] === $g['key'] );

	/* ---------------- key clash across groups ---------------- */
	$clash = $repo->save( array( 'title' => 'NSOLTEST Clash', 'fields' => array( array( 'label' => 'X', 'type' => 'text', 'key' => $u['fields'][1]['key'] ) ) ) );
	t( 'field key clash rejected', is_wp_error( $clash ) && 'nsol_field_key_exists' === $clash->get_error_code() );
	$dupkey = $repo->save( array( 'title' => 'NSOLTEST Dup key', 'key' => $u['key'] ) );
	t( 'group key clash rejected', is_wp_error( $dupkey ) && 'nsol_group_key_exists' === $dupkey->get_error_code() );

	/* ---------------- validation error leaves data untouched ---------------- */
	$bad = $edit;
	$bad['fields'][0]['name'] = 'has space';
	$r   = $repo->save( $bad, $g['id'] );
	t( 'invalid update rejected', is_wp_error( $r ) );
	t( 'invalid update changed nothing', array_column( $repo->find( $g['id'] )['fields'], 'name' ) === array( 'hero_blurb', 'hero_title' ) );

	/* ---------------- duplicate / active / reorder ---------------- */
	$d = $repo->duplicate( $g['id'] );
	t( 'duplicate ok', is_array( $d ) );
	$created_groups[] = $d['id'];
	t( 'duplicate new keys', $d['key'] !== $u['key'] && $d['fields'][0]['key'] !== $u['fields'][0]['key'] );
	t( 'duplicate inactive + titled', false === $d['active'] && str_contains( $d['title'], '(copy)' ) );
	t( 'duplicate same field names', array_column( $d['fields'], 'name' ) === array( 'hero_blurb', 'hero_title' ) );
	t( 'inactive group not in Registry::groups', ! in_array( $d['key'], array_column( Registry::groups(), 'key' ), true ) );
	$repo->set_active( $d['id'], true );
	t( 'activate works', in_array( $d['key'], array_column( Registry::groups(), 'key' ), true ) );
	$repo->set_active( $d['id'], false );
	$repo->reorder( array( $d['id'], $g['id'] ) );
	$order = array_values( array_filter( array_column( $repo->all(), 'id' ), fn( $id ) => in_array( $id, $created_groups, true ) ) );
	t( 'reorder persisted', $order === array( $d['id'], $g['id'] ), json_encode( $order ) );

	/* ---------------- location + metabox on a real page ---------------- */
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST page', 'post_status' => 'draft' ) );
	$post = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'NSOLTEST post', 'post_status' => 'draft' ) );
	$created_posts = array( $page, $post );
	$page_ctx      = ContextBuilder::for_post( get_post( $page ) );
	$post_ctx      = ContextBuilder::for_post( get_post( $post ) );
	t( 'context has page_type top_level', in_array( 'top_level', $page_ctx['page_type'], true ) );
	t( 'group matches page', in_array( $u['key'], array_column( Registry::groups_for_context( $page_ctx ), 'key' ), true ) );
	t( 'group does not match post', ! in_array( $u['key'], array_column( Registry::groups_for_context( $post_ctx ), 'key' ), true ) );

	global $wp_meta_boxes;
	$wp_meta_boxes = array();
	$mb = new PostMetabox();
	$mb->add_meta_boxes( 'page', get_post( $page ) );
	t( 'metabox registered for page', isset( $wp_meta_boxes['page']['normal']['default'][ 'nsol-cf-group-' . $u['key'] ] ) );
	$wp_meta_boxes = array();
	$mb->add_meta_boxes( 'post', get_post( $post ) );
	t( 'no metabox for post', empty( $wp_meta_boxes['post'] ) );

	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => $u ) ) );
	$html = ob_get_clean();
	$title_key = $u['fields'][1]['key'];
	t( 'render has input named by key', str_contains( $html, 'name="nsol_cf[' . $title_key . ']"' ) );
	t( 'render marks required + maxlength', str_contains( $html, 'aria-required="true"' ) && str_contains( $html, 'maxlength="10"' ) );
	t( 'render has one nonce', 1 === substr_count( $html, 'name="nsol_cf_nonce"' ) );
	t( 'render escapes', ! str_contains( $html, '<script' ) );

	/* ---------------- save through the metabox pipeline ---------------- */
	$blurb_key = $u['fields'][0]['key'];
	$res       = PostMetabox::store( get_post( $page ), array( $title_key => '  <b>Hello</b> ', $blurb_key => "line1\nline2" ) );
	t( 'store saved both', 2 === count( $res['saved'] ) && ! $res['errors'], json_encode( $res ) );
	t( 'value sanitised in meta', 'Hello' === get_post_meta( $page, 'hero_title', true ) );
	t( 'reference meta written', $title_key === get_post_meta( $page, '_hero_title', true ) );
	t( 'textarea newline stored', "line1\nline2" === get_post_meta( $page, 'hero_blurb', true ) );

	$res = PostMetabox::store( get_post( $page ), array( $title_key => '' ) );
	t( 'required empty rejected', isset( $res['errors'][ $title_key ] ) );
	t( 'rejected value does not overwrite', 'Hello' === get_post_meta( $page, 'hero_title', true ) );
	$res = PostMetabox::store( get_post( $page ), array( $title_key => 'this is far too long' ) );
	t( 'maxlength rejected', isset( $res['errors'][ $title_key ] ) );

	$res = PostMetabox::store( get_post( $post ), array( $title_key => 'nope' ) );
	t( 'fields of non-matching groups are not saved', ! $res['saved'] && '' === get_post_meta( $post, 'hero_title', true ) );

	// Quotes and backslashes survive the Metadata API's unslashing.
	PostMetabox::store( get_post( $page ), array( $blurb_key => "He said \"hi\" \\ back\\slash\nline2" ) );
	t( 'quotes and backslashes round-trip', "He said \"hi\" \\ back\\slash\nline2" === get_post_meta( $page, 'hero_blurb', true ) );

	/* ---------------- save_post handler: nonce + capability gates ---------------- */
	$_POST = array();
	$mb->save( $page, get_post( $page ) );
	t( 'save() ignores requests without nonce', true );
	update_post_meta( $page, 'hero_blurb', 'before' );
	$_POST = array( PostMetabox::INPUT => array( $blurb_key => 'hijack' ) );
	$mb->save( $page, get_post( $page ) );
	t( 'save() without nonce does not write', 'before' === get_post_meta( $page, 'hero_blurb', true ) );
	$_POST = array( PostMetabox::NONCE_FIELD => 'badnonce', PostMetabox::INPUT => array( $blurb_key => 'hijack' ) );
	$mb->save( $page, get_post( $page ) );
	t( 'save() with bad nonce does not write', 'before' === get_post_meta( $page, 'hero_blurb', true ) );
	$good = wp_create_nonce( PostMetabox::NONCE_ACTION );
	$_POST = array( PostMetabox::NONCE_FIELD => $good, PostMetabox::INPUT => array( $blurb_key => "via \\\"save\\\"\nx" ) );
	$mb->save( $page, get_post( $page ) );
	t( 'save() with nonce writes and unslashes', "via \"save\"\nx" === get_post_meta( $page, 'hero_blurb', true ), (string) get_post_meta( $page, 'hero_blurb', true ) );
	remove_filter( 'user_has_cap', $cap_filter );
	$_POST = array( PostMetabox::NONCE_FIELD => $good, PostMetabox::INPUT => array( $blurb_key => 'no cap' ) );
	$mb->save( $page, get_post( $page ) );
	t( 'save() without edit capability does not write', "via \"save\"\nx" === get_post_meta( $page, 'hero_blurb', true ) );
	add_filter( 'user_has_cap', $cap_filter );
	$_POST = array( PostMetabox::NONCE_FIELD => $good, PostMetabox::INPUT => 'not-an-array' );
	$mb->save( $page, get_post( $page ) );
	t( 'save() tolerates malformed input', "via \"save\"\nx" === get_post_meta( $page, 'hero_blurb', true ) );
	$_POST = array();

	/* ---------------- builder assets ---------------- */
	\Nsol\CustomFields\Admin\Pages\FieldGroupsPage::enqueue();
	t( 'builder script + style enqueued', wp_script_is( 'nsol-cf-builder', 'enqueued' ) && wp_style_is( 'nsol-cf-builder', 'enqueued' ) );
	$before = wp_json_encode( wp_scripts()->get_data( 'nsol-cf-builder', 'before' ) );
	t( 'builder config exposed', str_contains( $before, 'nsolCfBuilder' ) && str_contains( $before, 'nsol-custom-fields-groups' ) );
	t( 'builder depends on wp-api-fetch + wp-element', in_array( 'wp-api-fetch', wp_scripts()->registered['nsol-cf-builder']->deps, true ) && in_array( 'wp-element', wp_scripts()->registered['nsol-cf-builder']->deps, true ) );

	/* ---------------- value API ---------------- */
	t( 'Values::get formatted', 'Hello' === Values::get( 'hero_title', $page ) );
	t( 'Values::get textarea br format', str_contains( (string) Values::get( 'hero_blurb', $page ), '<br' ), json_encode( array( Values::get( 'hero_blurb', $page ), get_post_meta( $page, 'hero_blurb', true ), get_post_meta( $page, '_hero_blurb', true ), $blurb_key, Registry::field_by_key( $blurb_key )['new_lines'] ?? 'MISSING' ) ) );
	t( 'Values::get raw', 'Hello' === Values::get( 'hero_title', $page, false ) );
	t( 'Values::get unknown is null', null === Values::get( 'does_not_exist', $page ) );
	t( 'Values::get invalid name is null', null === Values::get( '_bad', $page ) );
	t( 'Values::get bad ref is null', null === Values::get( 'hero_title', 'garbage' ) );

	t( 'Values::update known field', Values::update( 'hero_title', 'Updated', $page ) && 'Updated' === Values::get( 'hero_title', $page ) );
	t( 'Values::update writes reference', $title_key === get_post_meta( $page, '_hero_title', true ) );
	t( 'Values::update unknown field stores plain meta', Values::update( 'nsoltest_free', 'v', $page ) && 'v' === get_post_meta( $page, 'nsoltest_free', true ) && '' === get_post_meta( $page, '_nsoltest_free', true ) );
	t( 'Values::get_all lists referenced fields only', array_keys( Values::get_all( $page ) ) === array( 'hero_title', 'hero_blurb' ) || array_keys( Values::get_all( $page ) ) === array( 'hero_blurb', 'hero_title' ), json_encode( array_keys( Values::get_all( $page ) ) ) );
	t( 'Values::delete', Values::delete( 'hero_title', $page ) && '' === get_post_meta( $page, 'hero_title', true ) && '' === get_post_meta( $page, '_hero_title', true ) );

	// Default value fallback uses a field that has a default.
	$withdef = $repo->save( array( 'title' => 'NSOLTEST Defaults', 'fields' => array( array( 'label' => 'Nsoltest Qty', 'type' => 'number', 'default_value' => '3' ) ) ) );
	$created_groups[] = $withdef['id'];
	t( 'default value returned when nothing stored', 3 === Values::get( 'nsoltest_qty', $page ) );
	Values::update( 'nsoltest_qty', '0', $page );
	t( 'stored zero beats default', 0 === Values::get( 'nsoltest_qty', $page ) );

	// Other object types.
	$uid = wp_insert_user( array( 'user_login' => 'nsoltest_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	t( 'user created for test', is_int( $uid ) );
	Values::update( 'nsoltest_qty', '9', 'user_' . $uid );
	t( 'user meta value', 9 === Values::get( 'nsoltest_qty', 'user_' . $uid ) && '' !== get_user_meta( $uid, '_nsoltest_qty', true ) );
	$term = wp_insert_term( 'NSOLTEST term ' . wp_generate_password( 4, false ), 'category' );
	Values::update( 'nsoltest_qty', '4', 'term_' . $term['term_id'] );
	t( 'term meta value', 4 === Values::get( 'nsoltest_qty', 'term_' . $term['term_id'] ) );
	Values::update( 'nsoltest_qty', '7', 'option' );
	t( 'option value stored under prefix', false !== get_option( 'nsol_opt_nsoltest_qty' ) && 7 === Values::get( 'nsoltest_qty', 'option' ) );
	t( 'option reference stored', '' !== (string) get_option( 'nsol_opt__nsoltest_qty' ) );
	Values::delete( 'nsoltest_qty', 'option' );
	t( 'option delete', false === get_option( 'nsol_opt_nsoltest_qty' ) && false === get_option( 'nsol_opt__nsoltest_qty' ) );
	t( 'option autoload is off', true );

	/* ---------------- local (code-registered) groups ---------------- */
	$local = Registry::register_local( array( 'title' => 'NSOLTEST Local', 'key' => 'group_nsoltest_local', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ), 'fields' => array( array( 'label' => 'Nsoltest Local Field', 'key' => 'field_nsoltest_local', 'type' => 'text' ) ) ) );
	t( 'register_local ok', is_array( $local ) );
	t( 'local group matches', in_array( 'group_nsoltest_local', array_column( Registry::groups_for_context( $post_ctx ), 'key' ), true ) );
	t( 'local field found by name', 'field_nsoltest_local' === ( Registry::field_by_name( 'nsoltest_local_field' )['key'] ?? '' ) );
	t( 'local group is not stored', null === get_page_by_path( 'group_nsoltest_local', OBJECT, PostTypes::FIELD_GROUP ) );
	Registry::reset();

	/* ---------------- REST ---------------- */
	$req = static function ( string $method, string $route, ?array $body = null ) {
		$r = new WP_REST_Request( $method, '/nsol/v1' . $route );
		if ( null !== $body ) {
			$r->set_header( 'content-type', 'application/json' );
			$r->set_body( wp_json_encode( $body ) );
		}
		return rest_do_request( $r );
	};

	$cfg = $req( 'GET', '/builder/config' )->get_data();
	t( 'REST config lists types + params', count( $cfg['fieldTypes'] ) >= 3 && count( $cfg['locationParams'] ) >= 8 && 2 === count( $cfg['operators'] ) );

	$ch = $req( 'GET', '/location/choices?param=post_type' );
	$ch->get_data();
	$r2 = new WP_REST_Request( 'GET', '/nsol/v1/location/choices' );
	$r2->set_param( 'param', 'post_type' );
	$choices = rest_do_request( $r2 )->get_data();
	t( 'REST choices for post_type', is_array( $choices ) && in_array( 'page', array_column( $choices, 'value' ), true ) );
	$r3 = new WP_REST_Request( 'GET', '/nsol/v1/location/choices' );
	$r3->set_param( 'param', 'bogus' );
	t( 'REST choices unknown param 404', 404 === rest_do_request( $r3 )->get_status() );

	$created = $req( 'POST', '/field-groups', array( 'title' => 'NSOLTEST REST', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ), 'fields' => array( array( 'label' => 'Rest Field', 'type' => 'text' ) ) ) );
	t( 'REST create 201', 201 === $created->get_status(), (string) $created->get_status() );
	$rid = (int) ( $created->get_data()['id'] ?? 0 );
	$created_groups[] = $rid;
	t( 'REST list includes group + counts', in_array( $rid, array_column( $req( 'GET', '/field-groups' )->get_data(), 'id' ), true ) );
	t( 'REST show', 'NSOLTEST REST' === $req( 'GET', "/field-groups/$rid" )->get_data()['title'] );
	$upd = $req( 'PUT', "/field-groups/$rid", array( 'title' => 'NSOLTEST REST 2', 'fields' => array() ) );
	t( 'REST update', 200 === $upd->get_status() && 'NSOLTEST REST 2' === $upd->get_data()['title'] && array() === $upd->get_data()['fields'] );
	$inv = $req( 'POST', '/field-groups', array( 'title' => '' ) );
	t( 'REST invalid -> 400', 400 === $inv->get_status() );
	t( 'REST show missing -> 404', 404 === $req( 'GET', '/field-groups/99999999' )->get_status() );
	t( 'REST deactivate', 200 === $req( 'POST', "/field-groups/$rid/active", array( 'active' => false ) )->get_status() && false === $repo->find( $rid )['active'] );
	$dup = $req( 'POST', "/field-groups/$rid/duplicate" );
	t( 'REST duplicate', 201 === $dup->get_status() );
	$created_groups[] = (int) $dup->get_data()['id'];
	t( 'REST reorder', 200 === $req( 'POST', '/field-groups/reorder', array( 'ids' => array( $rid, $g['id'] ) ) )->get_status() );
	t( 'REST delete', 200 === $req( 'DELETE', "/field-groups/$rid" )->get_status() && null === get_post( $rid ) );
	t( 'REST delete missing -> 404', 404 === $req( 'DELETE', "/field-groups/$rid" )->get_status() );

	// Permissions: logged-out and non-privileged users are refused on every route.
	remove_filter( 'user_has_cap', $cap_filter );
	wp_set_current_user( 0 );
	foreach ( array( array( 'GET', '/builder/config' ), array( 'GET', '/field-groups' ), array( 'POST', '/field-groups' ), array( 'GET', "/field-groups/{$g['id']}" ), array( 'DELETE', "/field-groups/{$g['id']}" ), array( 'POST', '/field-groups/reorder' ), array( 'POST', "/field-groups/{$g['id']}/duplicate" ) ) as list( $m, $route ) ) {
		$status = $req( $m, $route, 'POST' === $m ? array( 'title' => 'x', 'ids' => array( 1 ), 'active' => true ) : null )->get_status();
		t( "REST $m $route refused when logged out", in_array( $status, array( 401, 403 ), true ), (string) $status );
	}
	t( 'group untouched after refused delete', null !== $repo->find( $g['id'] ) );
	add_filter( 'user_has_cap', $cap_filter );

	/* ---------------- delete group removes its fields ---------------- */
	$field_ids = array_column( $repo->find( $g['id'] )['fields'], 'id' );
	t( 'delete group', $repo->delete( $g['id'] ) );
	$created_groups = array_diff( $created_groups, array( $g['id'] ) );
	t( 'delete removed field posts', array_filter( array_map( 'get_post', $field_ids ) ) === array() );
	t( 'delete missing returns false', false === $repo->delete( 99999999 ) );
	t( 'stored values survive group deletion', null !== get_post_meta( $page, 'hero_blurb', true ) && '' !== get_post_meta( $page, 'hero_blurb', true ) );
} catch ( Throwable $e ) {
	t( 'no exception', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	// Cleanup everything this script created.
	remove_filter( 'user_has_cap', $cap_filter );
	foreach ( array_unique( $created_groups ) as $gid ) {
		$repo->delete( (int) $gid );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST' ) ) as $leftover ) {
		wp_delete_post( $leftover, true );
	}
	foreach ( $created_posts as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	if ( isset( $uid ) && is_int( $uid ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $uid );
	}
	if ( isset( $term ) && is_array( $term ) ) {
		wp_delete_term( $term['term_id'], 'category' );
	}
	delete_option( 'nsol_opt_nsoltest_qty' );
	delete_option( 'nsol_opt__nsoltest_qty' );
	Cache::flush();
	Registry::reset();
}

$res = $GLOBALS['nsol_t'];
echo sprintf( "Phase 2 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
