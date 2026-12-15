<?php
/**
 * Phase 3 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase3.php
 *
 * Exercises the 30 basic field types (the containers are covered by phase4.php) against a real database: storage, validation, formatting, media attachments,
 * relational fields, taxonomy mirroring, conditional logic on save, and the REST endpoints.
 * Creates records prefixed "NSOLTEST3" and removes everything it created, even on failure.
 */

use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Admin\PostMetabox;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Core\Settings;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t3'] = array( 'pass' => 0, 'fail' => array() );

function t3( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t3']['pass'];
		return;
	}
	$GLOBALS['t3']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
}

// Any PHP warning, notice or deprecation raised by plugin code is a failure.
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

$cap_filter = static fn( $caps ) => $caps + array(
	'manage_options' => true, 'edit_posts' => true, 'edit_post' => true, 'edit_others_posts' => true, 'edit_pages' => true,
	'edit_others_pages' => true, 'edit_published_pages' => true, 'edit_private_pages' => true, 'publish_posts' => true,
	'read_post' => true, 'read' => true, 'list_users' => true, 'assign_categories' => true, 'manage_categories' => true,
);
add_filter( 'user_has_cap', $cap_filter );

$repo   = new FieldGroupRepository();
$groups = $posts = $users = $terms = $attach = $files = array();
$tax_of = array();
$old_settings = get_option( Settings::OPTION );

$loc_page = array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) );
$ids_of   = static fn( array $g ) => array_column( $g['fields'], 'key', 'name' );

try {
	/* ============================ registry & config ============================ */
	$registry = FieldTypeRegistry::instance();
	t3( 'all 35 types registered', 35 === count( $registry->all() ) );
	$cfg = rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/builder/config' ) )->get_data();
	t3( 'config lists all types with supports', 35 === count( $cfg['fieldTypes'] ) && isset( $cfg['fieldTypes'][0]['supports']['required'] ) );
	t3( 'config is JSON encodable', false !== wp_json_encode( $cfg ) );
	$by_type = array_column( $cfg['fieldTypes'], null, 'type' );
	t3( 'message does not support required/default', false === $by_type['message']['supports']['required'] && ! array_key_exists( 'default_value', $by_type['message']['defaults'] ) );
	t3( 'post_object offers post types as choices', isset( $by_type['post_object']['schema'][0]['choices']['page'] ) );
	t3( 'taxonomy offers taxonomies', isset( $by_type['taxonomy']['schema'][0]['choices']['category'] ) );
	t3( 'user offers roles', isset( $by_type['user']['schema'][0]['choices']['administrator'] ) );
	t3( 'image offers image sizes', isset( $by_type['image']['schema'][1]['choices']['thumbnail'], $by_type['image']['schema'][1]['choices']['full'] ) );

	/* ============================ fixtures ============================ */
	$cat1 = wp_insert_term( 'NSOLTEST3 Cat A ' . wp_generate_password( 4, false ), 'category' );
	$cat2 = wp_insert_term( 'NSOLTEST3 Cat B ' . wp_generate_password( 4, false ), 'category' );
	$tag  = wp_insert_term( 'NSOLTEST3 Tag ' . wp_generate_password( 4, false ), 'post_tag' );
	$terms = array( array( $cat1['term_id'], 'category' ), array( $cat2['term_id'], 'category' ), array( $tag['term_id'], 'post_tag' ) );

	$page    = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 host page', 'post_status' => 'draft' ) );
	$pg_a    = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 Alpha page', 'post_status' => 'publish' ) );
	$pg_b    = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 Beta page', 'post_status' => 'publish' ) );
	$pg_c    = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 Gamma page', 'post_status' => 'publish' ) );
	$post_a  = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'NSOLTEST3 Alpha post', 'post_status' => 'publish' ) );
	$trashed = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 Trashed page', 'post_status' => 'trash' ) );
	$posts   = array( $page, $pg_a, $pg_b, $pg_c, $post_a, $trashed );

	$email_token = 'nsoltest3mail' . strtolower( wp_generate_password( 6, false ) );
	$u_sub  = wp_insert_user( array( 'user_login' => 'nsoltest3_sub_' . wp_generate_password( 5, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'user_email' => $email_token . '@example.test', 'display_name' => 'NSOLTEST3 Subscriber' ) );
	$u_edit = wp_insert_user( array( 'user_login' => 'nsoltest3_ed_' . wp_generate_password( 5, false ), 'user_pass' => wp_generate_password(), 'role' => 'editor', 'user_email' => 'nsoltest3ed' . strtolower( wp_generate_password( 5, false ) ) . '@example.test', 'display_name' => 'NSOLTEST3 Editor' ) );
	$users  = array( $u_sub, $u_edit );
	t3( 'fixtures created', is_int( $u_sub ) && is_int( $u_edit ) && $page > 0 && ! is_wp_error( $cat1 ) );

	$upload = wp_upload_dir();
	$png    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	$path   = trailingslashit( $upload['path'] ) . 'nsoltest3-' . strtolower( wp_generate_password( 6, false ) ) . '.png';
	file_put_contents( $path, $png );
	$files[] = $path;
	$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'NSOLTEST3 image', 'post_status' => 'inherit' ), $path );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $path ) );
	$attach = array( $att );
	t3( 'attachment created', $att > 0 && 'attachment' === get_post_type( $att ) );

	/* ============================ one group with every storing type ============================ */
	$all = $repo->save(
		array(
			'title'    => 'NSOLTEST3 All types',
			'location' => $loc_page,
			'fields'   => array(
				array( 'label' => 'Nt3 Text', 'type' => 'text', 'maxlength' => 20 ),
				array( 'label' => 'Nt3 Textarea', 'type' => 'textarea' ),
				array( 'label' => 'Nt3 Number', 'type' => 'number', 'min' => 1, 'max' => 10 ),
				array( 'label' => 'Nt3 Range', 'type' => 'range', 'min' => 0, 'max' => 10, 'step' => 2 ),
				array( 'label' => 'Nt3 Email', 'type' => 'email' ),
				array( 'label' => 'Nt3 Url', 'type' => 'url' ),
				array( 'label' => 'Nt3 Password', 'type' => 'password' ),
				array( 'label' => 'Nt3 Color', 'type' => 'color_picker' ),
				array( 'label' => 'Nt3 Flag', 'type' => 'true_false', 'message' => 'Yes please', 'default_on' => true, 'ui' => true, 'ui_on_text' => 'On', 'ui_off_text' => 'Off' ),
				array( 'label' => 'Nt3 Link', 'type' => 'link' ),
				array( 'label' => 'Nt3 Select', 'type' => 'select', 'choices' => "r : Red\ng : Green", 'allow_null' => true, 'return_format' => 'label' ),
				array( 'label' => 'Nt3 Multi', 'type' => 'select', 'choices' => "r : Red\ng : Green\nb : Blue", 'multiple' => true, 'return_format' => 'array' ),
				array( 'label' => 'Nt3 Searchable', 'type' => 'select', 'choices' => "r : Red\ng : Green", 'ui' => true ),
				array( 'label' => 'Nt3 Checks', 'type' => 'checkbox', 'choices' => "a : Alpha\nb : Beta", 'layout' => 'horizontal' ),
				array( 'label' => 'Nt3 Radio', 'type' => 'radio', 'choices' => "x : X\ny : Y", 'allow_null' => true ),
				array( 'label' => 'Nt3 Buttons', 'type' => 'button_group', 'choices' => "l : Left\nr : Right" ),
				array( 'label' => 'Nt3 Date', 'type' => 'date_picker', 'storage_format' => 'Ymd', 'return_format' => 'j M Y' ),
				array( 'label' => 'Nt3 DateTime', 'type' => 'date_time_picker', 'storage_format' => 'Y-m-d H:i:s', 'return_format' => 'Y-m-d H:i' ),
				array( 'label' => 'Nt3 Time', 'type' => 'time_picker', 'storage_format' => 'H:i:s', 'return_format' => 'H:i' ),
				array( 'label' => 'Nt3 Map', 'type' => 'google_map' ),
				array( 'label' => 'Nt3 Embed', 'type' => 'oembed' ),
				array( 'label' => 'Nt3 Wysiwyg', 'type' => 'wysiwyg', 'toolbar' => 'basic' ),
				array( 'label' => 'Nt3 Image', 'type' => 'image', 'return_format' => 'array' ),
				array( 'label' => 'Nt3 File', 'type' => 'file', 'return_format' => 'url' ),
				array( 'label' => 'Nt3 PostObj', 'type' => 'post_object', 'post_type' => array( 'page' ), 'return_format' => 'object' ),
				array( 'label' => 'Nt3 PostObjMulti', 'type' => 'post_object', 'post_type' => array( 'page' ), 'multiple' => true, 'return_format' => 'id' ),
				array( 'label' => 'Nt3 PageLink', 'type' => 'page_link', 'return_format' => 'url' ),
				array( 'label' => 'Nt3 Rel', 'type' => 'relationship', 'post_type' => array( 'page' ), 'max' => 2, 'return_format' => 'id' ),
				array( 'label' => 'Nt3 Tax', 'type' => 'taxonomy', 'taxonomy' => 'category', 'field_type' => 'checkbox', 'save_terms' => true, 'return_format' => 'id' ),
				array( 'label' => 'Nt3 User', 'type' => 'user', 'role' => array( 'subscriber' ), 'return_format' => 'array' ),
				array( 'label' => 'Nt3 Msg', 'type' => 'message', 'message' => 'Hello <strong>world</strong><script>alert(1)</script>' ),
				array( 'label' => 'Nt3 Tab', 'type' => 'tab' ),
				array( 'label' => 'Nt3 Acc', 'type' => 'accordion', 'open' => true ),
			),
		)
	);
	t3( 'group with all types saved', is_array( $all ), is_wp_error( $all ) ? $all->get_error_message() : '' );
	$groups[] = $all['id'];
	$k = $ids_of( $all );
	t3( 'every field persisted', 33 === count( $all['fields'] ), (string) count( $all['fields'] ) );
	t3( 'type settings persisted', 20 === $all['fields'][0]['maxlength'] && 'label' === $all['fields'][10]['return_format'] && true === $all['fields'][11]['multiple'] );
	t3( 'unsupported default is not stored for message', ! array_key_exists( 'default_value', $all['fields'][30] ) );

	/* ============================ rendering ============================ */
	$mb = new PostMetabox();
	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => $all ) ) );
	$html = ob_get_clean();
	t3( 'rendering produced markup', strlen( $html ) > 5000, (string) strlen( $html ) );
	t3( 'no PHP warnings while rendering all types', array() === $php_issues, implode( ' | ', $php_issues ) );
	$must = array(
		'<input type="text"', '<textarea', 'type="number"', 'type="range"', 'type="email"', 'type="url"', 'type="password"', 'autocomplete="new-password"',
		'nsol-color-picker', 'nsol-cf-switch', 'type="hidden" name="nsol_cf[' . $k['nt3_flag'] . ']" value="0"', 'name="nsol_cf[' . $k['nt3_link'] . '][url]"',
		'<select', 'class="nsol-picker"', 'type="checkbox"', 'type="radio"', 'nsol-cf-btn-group', 'type="date"', 'type="datetime-local"', 'type="time"',
		'nsol-map', 'nsol-oembed', 'wp-editor-area', 'nsol-media', 'data-source="rest"', 'data-source="static"', 'nsol-cf-message', 'nsol-cf-tab-marker',
		'nsol-cf-accordion-marker', 'data-type="tab"', 'data-open="1"',
	);
	foreach ( $must as $needle ) {
		t3( "render contains $needle", str_contains( $html, $needle ) );
	}
	t3( 'message HTML is sanitised', str_contains( $html, '<strong>world</strong>' ) && ! str_contains( $html, '<script>alert(1)</script>' ) );
	t3( 'tab renders no label column', 0 === preg_match( '~data-type="tab"[^>]*><div class="nsol-cf-label"~', $html ) );
	t3( 'true/false default-on renders checked for a fresh post', 1 === preg_match( '~type="checkbox" value="1" id="nsol-cf-nsol_cf-' . $k['nt3_flag'] . '"[^>]* checked~', $html ) );
	t3( 'ids are unique', 1 === substr_count( $html, 'id="nsol-cf-nsol_cf-' . $k['nt3_text'] . '"' ) );

	/* ============================ saving realistic input ============================ */
	$input = array(
		$k['nt3_text']         => '  Hello <b>there</b> ',
		$k['nt3_textarea']     => "line1\nline2",
		$k['nt3_number']       => '7',
		$k['nt3_range']        => '4',
		$k['nt3_email']        => ' me@example.com ',
		$k['nt3_url']          => 'https://example.com/path?x=1',
		$k['nt3_password']     => 's3cr3t "quoted" <tag>',
		$k['nt3_color']        => '#ABC',
		$k['nt3_flag']         => '1',
		$k['nt3_link']         => array( 'url' => 'https://example.com', 'title' => 'Example', 'target' => '_blank' ),
		$k['nt3_select']       => 'g',
		$k['nt3_multi']        => array( '', 'r', 'b' ),
		$k['nt3_searchable']   => 'r',
		$k['nt3_checks']       => array( '', 'a', 'b' ),
		$k['nt3_radio']        => 'y',
		$k['nt3_buttons']      => 'r',
		$k['nt3_date']         => '2025-01-31',
		$k['nt3_datetime']     => '2025-01-31T09:30',
		$k['nt3_time']         => '14:05',
		$k['nt3_map']          => array( 'address' => 'Berlin', 'lat' => '52.52', 'lng' => '13.405', 'zoom' => '12' ),
		$k['nt3_embed']        => 'https://video.example/watch?v=1',
		$k['nt3_wysiwyg']      => '<p>Hi</p><script>alert(1)</script><img src=x onerror=alert(1)>',
		$k['nt3_image']        => (string) $att,
		$k['nt3_file']         => (string) $att,
		$k['nt3_postobj']      => (string) $pg_a,
		$k['nt3_postobjmulti'] => array( '', (string) $pg_b, (string) $pg_a ),
		$k['nt3_pagelink']     => (string) $pg_c,
		$k['nt3_rel']          => array( '', (string) $pg_c, (string) $pg_a ),
		$k['nt3_tax']          => array( '', (string) $cat1['term_id'] ),
		$k['nt3_user']         => (string) $u_sub,
		$k['nt3_msg']          => 'tampered',
		$k['nt3_tab']          => 'tampered',
		$k['nt3_acc']          => 'tampered',
	);
	$res = PostMetabox::store( get_post( $page ), $input );
	t3( 'all inputs accepted', array() === $res['errors'], json_encode( $res['errors'] ) );
	t3( 'presentational fields are never stored', ! metadata_exists( 'post', $page, 'nt3_msg' ) && ! metadata_exists( 'post', $page, 'nt3_tab' ) && ! metadata_exists( 'post', $page, 'nt3_acc' ) && ! metadata_exists( 'post', $page, '_nt3_msg' ) );
	t3( 'no PHP warnings while saving', array() === $php_issues, implode( ' | ', $php_issues ) );

	$meta = static fn( string $n ) => get_post_meta( $page, $n, true );
	t3( 'text sanitised', 'Hello there' === $meta( 'nt3_text' ) );
	t3( 'number stored numeric', 7 === (int) $meta( 'nt3_number' ) );
	t3( 'range stored', 4 === (int) $meta( 'nt3_range' ) );
	t3( 'email trimmed', 'me@example.com' === $meta( 'nt3_email' ) );
	t3( 'url stored', 'https://example.com/path?x=1' === $meta( 'nt3_url' ) );
	t3( 'password kept verbatim', 's3cr3t "quoted" <tag>' === $meta( 'nt3_password' ) );
	t3( 'color expanded', '#aabbcc' === $meta( 'nt3_color' ) );
	t3( 'true/false stored as 1', '1' === (string) $meta( 'nt3_flag' ) );
	t3( 'link stored as array', array( 'url' => 'https://example.com', 'title' => 'Example', 'target' => '_blank' ) === $meta( 'nt3_link' ) );
	t3( 'select single', 'g' === $meta( 'nt3_select' ) );
	t3( 'select multiple drops the empty marker', array( 'r', 'b' ) === $meta( 'nt3_multi' ) );
	t3( 'checkbox list', array( 'a', 'b' ) === $meta( 'nt3_checks' ) );
	t3( 'date stored as Ymd', '20250131' === $meta( 'nt3_date' ) );
	t3( 'datetime stored', '2025-01-31 09:30:00' === $meta( 'nt3_datetime' ) );
	t3( 'time stored', '14:05:00' === $meta( 'nt3_time' ) );
	t3( 'map stored as array', 'Berlin' === ( $meta( 'nt3_map' )['address'] ?? '' ) && 52.52 === (float) ( $meta( 'nt3_map' )['lat'] ?? 0 ) );
	$wys = (string) $meta( 'nt3_wysiwyg' );
	t3( 'wysiwyg stripped of scripts for users without unfiltered_html', ! str_contains( $wys, '<script' ) && ! str_contains( $wys, 'onerror' ) && str_contains( $wys, '<p>Hi</p>' ), $wys );
	t3( 'image id stored as int', $att === (int) $meta( 'nt3_image' ) );
	t3( 'post object stored', $pg_a === (int) $meta( 'nt3_postobj' ) );
	t3( 'multi post object keeps order', array( $pg_b, $pg_a ) === array_map( 'intval', (array) $meta( 'nt3_postobjmulti' ) ) );
	t3( 'relationship keeps order', array( $pg_c, $pg_a ) === array_map( 'intval', (array) $meta( 'nt3_rel' ) ) );
	t3( 'taxonomy stored ids', array( $cat1['term_id'] ) === array_map( 'intval', (array) $meta( 'nt3_tax' ) ) );
	t3( 'taxonomy save_terms does nothing for a post type without that taxonomy (pages have no categories)', array() === wp_get_object_terms( $page, 'category', array( 'fields' => 'ids' ) ) );
	t3( 'user stored', $u_sub === (int) $meta( 'nt3_user' ) );
	t3( 'references written for stored fields', $k['nt3_text'] === $meta( '_nt3_text' ) && $k['nt3_rel'] === $meta( '_nt3_rel' ) );

	/* ---- retrieval with return formats ---- */
	$get = static fn( string $n ) => Values::get( $n, $page );
	t3( 'get text', 'Hello there' === $get( 'nt3_text' ) );
	t3( 'get number numeric', 7 === $get( 'nt3_number' ) );
	t3( 'get true_false bool', true === $get( 'nt3_flag' ) );
	t3( 'get color', '#aabbcc' === $get( 'nt3_color' ) );
	t3( 'get link array', 'Example' === ( $get( 'nt3_link' )['title'] ?? '' ) );
	t3( 'get select as label', 'Green' === $get( 'nt3_select' ) );
	t3( 'get multi as array of value+label', array( array( 'value' => 'r', 'label' => 'Red' ), array( 'value' => 'b', 'label' => 'Blue' ) ) === $get( 'nt3_multi' ) );
	t3( 'get checkbox', array( 'a', 'b' ) === $get( 'nt3_checks' ) );
	t3( 'get date in return format', '31 Jan 2025' === $get( 'nt3_date' ), (string) $get( 'nt3_date' ) );
	t3( 'get datetime in return format', '2025-01-31 09:30' === $get( 'nt3_datetime' ) );
	t3( 'get time in return format', '14:05' === $get( 'nt3_time' ) );
	t3( 'get map', array( 'address' => 'Berlin', 'lat' => 52.52, 'lng' => 13.405, 'zoom' => 12 ) === $get( 'nt3_map' ) );
	t3( 'get wysiwyg is wrapped in paragraphs', str_contains( (string) $get( 'nt3_wysiwyg' ), '<p>' ) );
	$image = $get( 'nt3_image' );
	t3( 'get image array', is_array( $image ) && $att === $image['ID'] && 'image' === $image['type'] && 'png' === $image['subtype'] && 1 === $image['width'] && isset( $image['sizes']['thumbnail'], $image['sizes']['thumbnail-width'] ) && str_starts_with( $image['url'], 'http' ), json_encode( array_diff_key( $image, array( 'sizes' => 1 ) ) ) );
	t3( 'get file url', str_ends_with( (string) $get( 'nt3_file' ), '.png' ) && str_starts_with( (string) $get( 'nt3_file' ), 'http' ) );
	t3( 'get post object returns WP_Post', $get( 'nt3_postobj' ) instanceof WP_Post && $pg_a === $get( 'nt3_postobj' )->ID );
	t3( 'get multi post object ids', array( $pg_b, $pg_a ) === $get( 'nt3_postobjmulti' ) );
	t3( 'get page link permalink', get_permalink( $pg_c ) === $get( 'nt3_pagelink' ) );
	t3( 'get relationship ids in order', array( $pg_c, $pg_a ) === $get( 'nt3_rel' ) );
	t3( 'get taxonomy ids', array( $cat1['term_id'] ) === $get( 'nt3_tax' ) );
	$user = $get( 'nt3_user' );
	t3( 'get user array has no email, login or hash', is_array( $user ) && $u_sub === $user['ID'] && ! array_key_exists( 'user_email', $user ) && ! array_key_exists( 'user_login', $user ) && ! array_key_exists( 'user_pass', $user ) );
	t3( 'presentational fields return null', null === $get( 'nt3_msg' ) );

	wp_trash_post( $pg_c );
	t3( 'trashed related posts are skipped when formatting but the id stays stored', array( $pg_a ) === $get( 'nt3_rel' ) && in_array( $pg_c, array_map( 'intval', (array) $meta( 'nt3_rel' ) ), true ) );
	wp_untrash_post( $pg_c );
	wp_update_post( array( 'ID' => $pg_c, 'post_status' => 'publish' ) );

	/* ---- taxonomy load_terms and true/false default on a fresh post ---- */
	$tax_load = $repo->save( array( 'title' => 'NSOLTEST3 Tax load', 'fields' => array( array( 'label' => 'Nt3 Tax Load', 'type' => 'taxonomy', 'taxonomy' => 'category', 'field_type' => 'checkbox', 'load_terms' => true, 'return_format' => 'id' ) ) ) );
	$groups[] = $tax_load['id'];
	wp_set_object_terms( $page, array( $cat2['term_id'] ), 'category', false );
	t3( 'taxonomy load_terms reads the real terms', array( $cat2['term_id'] ) === Values::get( 'nt3_tax_load', $page ), json_encode( Values::get( 'nt3_tax_load', $page ) ) );
	wp_set_object_terms( $page, array(), 'category', false );

	// save_terms on a post type that does have the taxonomy (posts).
	$tax_post = $repo->save( array( 'title' => 'NSOLTEST3 Tax posts', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ), 'fields' => array( array( 'label' => 'Nt3 Post Cats', 'type' => 'taxonomy', 'taxonomy' => 'category', 'field_type' => 'checkbox', 'save_terms' => true, 'return_format' => 'id' ) ) ) );
	$groups[]  = $tax_post['id'];
	$tk        = $tax_post['fields'][0]['key'];
	$res       = PostMetabox::store( get_post( $post_a ), array( $tk => array( '', (string) $cat1['term_id'], (string) $cat2['term_id'] ) ) );
	t3( 'taxonomy save_terms assigns the real terms on posts', array() === $res['errors'] && array( $cat1['term_id'], $cat2['term_id'] ) === array_map( 'intval', wp_get_object_terms( $post_a, 'category', array( 'fields' => 'ids', 'orderby' => 'term_id' ) ) ), json_encode( array( $res, wp_get_object_terms( $post_a, 'category', array( 'fields' => 'ids' ) ) ) ) );
	PostMetabox::store( get_post( $post_a ), array( $tk => array( '', (string) $cat2['term_id'] ) ) );
	t3( 'changing the selection replaces the terms', array( $cat2['term_id'] ) === array_map( 'intval', wp_get_object_terms( $post_a, 'category', array( 'fields' => 'ids' ) ) ) );
	PostMetabox::store( get_post( $post_a ), array( $tk => array( '' ) ) );
	t3( 'clearing the field clears the terms', array() === wp_get_object_terms( $post_a, 'category', array( 'fields' => 'ids' ) ) );
	remove_filter( 'user_has_cap', $cap_filter );
	PostMetabox::store( get_post( $post_a ), array( $tk => array( '', (string) $cat1['term_id'] ) ) );
	t3( 'save_terms is skipped when the user cannot assign terms (the field value is still stored)', array() === wp_get_object_terms( $post_a, 'category', array( 'fields' => 'ids' ) ) && array( $cat1['term_id'] ) === array_map( 'intval', (array) get_post_meta( $post_a, 'nt3_post_cats', true ) ) );
	add_filter( 'user_has_cap', $cap_filter );

	$fresh   = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST3 fresh', 'post_status' => 'draft' ) );
	$posts[] = $fresh;
	t3( 'true/false default-on applies to an untouched post', true === Values::get( 'nt3_flag', $fresh ) );

	/* ============================ validation failures ============================ */
	$before = get_post_meta( $page );
	$bad    = static function ( string $name, $value, string $why ) use ( $page, $k ): void {
		$res = PostMetabox::store( get_post( $page ), array( $k[ $name ] => $value ) );
		t3( "rejects $why", isset( $res['errors'][ $k[ $name ] ] ) && ! in_array( $k[ $name ], $res['saved'], true ), json_encode( $res ) );
	};
	$bad( 'nt3_text', str_repeat( 'x', 21 ), 'text over maxlength' );
	$bad( 'nt3_number', '11', 'number above max' );
	$bad( 'nt3_number', 'abc', 'non numeric number' );
	$bad( 'nt3_range', '99', 'range above max' );
	$bad( 'nt3_email', 'not-an-email', 'an invalid email (reported, not silently erased)' );
	$bad( 'nt3_url', 'javascript:alert(1)', 'a javascript: url' );
	$bad( 'nt3_url', 'javascript://%0Aalert(1)', 'a javascript:// url' );
	$bad( 'nt3_color', 'red', 'a colour name' );
	$bad( 'nt3_link', array( 'url' => 'javascript:alert(1)', 'title' => 'x' ), 'a link with a javascript: url' );
	$bad( 'nt3_select', 'zzz', 'a select value that is not a choice' );
	$bad( 'nt3_multi', array( 'r', 'zzz' ), 'a multi select value that is not a choice' );
	$bad( 'nt3_checks', array( 'zzz' ), 'a checkbox value that is not a choice' );
	$bad( 'nt3_radio', 'zzz', 'a radio value that is not a choice' );
	$bad( 'nt3_date', 'not a date', 'garbage date' );
	$bad( 'nt3_date', '2025-02-30', 'an impossible date' );
	$bad( 'nt3_datetime', '2025-13-01T00:00', 'an impossible datetime' );
	$bad( 'nt3_time', '25:61', 'an impossible time' );
	$bad( 'nt3_map', array( 'address' => 'x', 'lat' => '91', 'lng' => '0' ), 'a latitude out of range' );
	$bad( 'nt3_embed', 'javascript:alert(1)', 'a non-http embed url' );
	$bad( 'nt3_image', (string) $pg_a, 'an image that is a page, not an attachment' );
	$bad( 'nt3_image', '999999999', 'an image id that does not exist' );
	$bad( 'nt3_postobj', (string) $post_a, 'a post of a type the field does not allow' );
	$bad( 'nt3_postobj', (string) $trashed, 'a trashed post' );
	$bad( 'nt3_postobjmulti', array( (string) $pg_a, (string) $post_a ), 'a multi selection containing a disallowed type' );
	$bad( 'nt3_pagelink', '999999999', 'a page that does not exist' );
	$bad( 'nt3_rel', array( (string) $pg_a, (string) $pg_b, (string) $pg_c ), 'a relationship over its maximum' );
	$bad( 'nt3_tax', array( (string) $tag['term_id'] ), 'a term from another taxonomy' );
	$bad( 'nt3_user', (string) $u_edit, 'a user outside the allowed roles' );
	$bad( 'nt3_user', '999999999', 'a user that does not exist' );
	t3( 'nothing changed after all the rejected saves', get_post_meta( $page ) === $before );

	/* ============================ media restrictions ============================ */
	$media = $repo->save(
		array(
			'title'    => 'NSOLTEST3 Media',
			'location' => $loc_page,
			'fields'   => array(
				array( 'label' => 'Nt3 Img Jpg Only', 'type' => 'image', 'mime_types' => 'jpg, jpeg' ),
				array( 'label' => 'Nt3 Img Wide', 'type' => 'image', 'min_width' => 100 ),
				array( 'label' => 'Nt3 Img Exact', 'type' => 'image', 'min_width' => 1, 'max_width' => 1, 'min_height' => 1, 'max_height' => 1, 'mime_types' => 'PNG' ),
				array( 'label' => 'Nt3 File Pdf', 'type' => 'file', 'mime_types' => 'pdf' ),
				array( 'label' => 'Nt3 File Tiny Max', 'type' => 'file', 'max_size' => 0.000001 ),
				array( 'label' => 'Nt3 File Big Min', 'type' => 'file', 'min_size' => 1 ),
				array( 'label' => 'Nt3 Img Required', 'type' => 'image', 'required' => true ),
				array( 'label' => 'Nt3 File Any', 'type' => 'file' ),
			),
		)
	);
	t3( 'media group saved', is_array( $media ), is_wp_error( $media ) ? $media->get_error_message() : '' );
	$groups[] = $media['id'];
	$m   = $ids_of( $media );
	$try = static function ( string $name, $value ) use ( $page, $m ): array {
		return PostMetabox::store( get_post( $page ), array( $m[ $name ] => $value ) );
	};
	t3( 'image extension restriction', isset( $try( 'nt3_img_jpg_only', (string) $att )['errors'][ $m['nt3_img_jpg_only'] ] ) );
	t3( 'image min width restriction', isset( $try( 'nt3_img_wide', (string) $att )['errors'][ $m['nt3_img_wide'] ] ) );
	t3( 'image exact size + extension is case-insensitive and accepted', array() === $try( 'nt3_img_exact', (string) $att )['errors'] );
	t3( 'file extension restriction', isset( $try( 'nt3_file_pdf', (string) $att )['errors'][ $m['nt3_file_pdf'] ] ) );
	t3( 'file max size restriction', isset( $try( 'nt3_file_tiny_max', (string) $att )['errors'][ $m['nt3_file_tiny_max'] ] ) );
	t3( 'file min size restriction', isset( $try( 'nt3_file_big_min', (string) $att )['errors'][ $m['nt3_file_big_min'] ] ) );
	t3( 'required image rejects empty', isset( $try( 'nt3_img_required', '' )['errors'][ $m['nt3_img_required'] ] ) );
	$txt_path = trailingslashit( $upload['path'] ) . 'nsoltest3-' . strtolower( wp_generate_password( 6, false ) ) . '.txt';
	file_put_contents( $txt_path, 'hello' );
	$files[] = $txt_path;
	$txt = wp_insert_attachment( array( 'post_mime_type' => 'text/plain', 'post_title' => 'NSOLTEST3 text', 'post_status' => 'inherit' ), $txt_path );
	$attach[] = $txt;
	t3( 'image field rejects a text file', isset( $try( 'nt3_img_exact', (string) $txt )['errors'][ $m['nt3_img_exact'] ] ) );
	t3( 'an unrestricted file field accepts a text file', array() === $try( 'nt3_file_any', (string) $txt )['errors'] && (int) $txt === (int) get_post_meta( $page, 'nt3_file_any', true ) );

	/* ============================ conditional logic on save ============================ */
	$cond = $repo->save(
		array(
			'title'    => 'NSOLTEST3 Conditions',
			'location' => $loc_page,
			'fields'   => array(
				array( 'label' => 'Nt3c Toggle', 'key' => 'field_nt3c_toggle', 'type' => 'true_false' ),
				array( 'label' => 'Nt3c Dep', 'key' => 'field_nt3c_dep', 'type' => 'text', 'required' => true, 'conditional_logic' => array( array( array( 'field' => 'field_nt3c_toggle', 'operator' => '==', 'value' => '1' ) ) ) ),
				array( 'label' => 'Nt3c Tab', 'key' => 'field_nt3c_tab', 'type' => 'tab', 'conditional_logic' => array( array( array( 'field' => 'field_nt3c_toggle', 'operator' => '==', 'value' => '1' ) ) ) ),
				array( 'label' => 'Nt3c In Tab', 'key' => 'field_nt3c_intab', 'type' => 'text', 'required' => true ),
			),
		)
	);
	t3( 'conditional group saved', is_array( $cond ), is_wp_error( $cond ) ? $cond->get_error_message() : '' );
	$groups[] = $cond['id'];
	t3( 'conditional logic round-trips', 'field_nt3c_toggle' === $cond['fields'][1]['conditional_logic'][0][0]['field'] );

	$bad_logic = $repo->save( array( 'title' => 'NSOLTEST3 Bad logic', 'fields' => array( array( 'label' => 'Z', 'key' => 'field_nt3z_z', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_does_not_exist', 'operator' => '==', 'value' => '1' ) ) ) ) ) ) );
	t3( 'logic pointing at a missing field is rejected', is_wp_error( $bad_logic ) && 'nsol_field_conditional_target' === $bad_logic->get_error_code() );

	update_post_meta( $page, 'nt3c_dep', 'old' );
	update_post_meta( $page, 'nt3c_in_tab', 'oldtab' );
	$res = PostMetabox::store( get_post( $page ), array( 'field_nt3c_toggle' => '0', 'field_nt3c_dep' => '', 'field_nt3c_intab' => '' ) );
	t3( 'hidden required fields are not validated', array() === $res['errors'], json_encode( $res['errors'] ) );
	t3( 'hidden fields are not saved: stored values untouched', 'old' === get_post_meta( $page, 'nt3c_dep', true ) && 'oldtab' === get_post_meta( $page, 'nt3c_in_tab', true ) );
	t3( 'the toggle itself is saved', '0' === (string) get_post_meta( $page, 'nt3c_toggle', true ) );

	$res = PostMetabox::store( get_post( $page ), array( 'field_nt3c_toggle' => '1', 'field_nt3c_dep' => '', 'field_nt3c_intab' => '' ) );
	t3( 'visible required fields are validated (field and tab member)', isset( $res['errors']['field_nt3c_dep'], $res['errors']['field_nt3c_intab'] ), json_encode( $res['errors'] ) );
	$res = PostMetabox::store( get_post( $page ), array( 'field_nt3c_toggle' => '1', 'field_nt3c_dep' => 'new', 'field_nt3c_intab' => 'newtab' ) );
	t3( 'visible fields save', array() === $res['errors'] && 'new' === get_post_meta( $page, 'nt3c_dep', true ) && 'newtab' === get_post_meta( $page, 'nt3c_in_tab', true ) );

	// The toggle is not part of this submission: its stored value (1) decides visibility.
	$res = PostMetabox::store( get_post( $page ), array( 'field_nt3c_dep' => '' ) );
	t3( 'stored values drive visibility when the controlling field is not submitted', isset( $res['errors']['field_nt3c_dep'] ) );
	update_post_meta( $page, 'nt3c_toggle', '0' );
	$res = PostMetabox::store( get_post( $page ), array( 'field_nt3c_dep' => '' ) );
	t3( '...and a stored 0 hides the dependent field', array() === $res['errors'] );

	// Initial edit-screen state.
	$cond_group = Registry::group_by_key( $cond['key'] );
	update_post_meta( $page, 'nt3c_toggle', '0' );
	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => $cond_group ) ) );
	$off = ob_get_clean();
	update_post_meta( $page, 'nt3c_toggle', '1' );
	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => $cond_group ) ) );
	$on = ob_get_clean();
	t3( 'dependent fields start hidden when the toggle is off', 1 === preg_match( '~nsol-cf-hidden[^>]*data-key="field_nt3c_dep"~', $off ) && 1 === preg_match( '~nsol-cf-hidden[^>]*data-key="field_nt3c_intab"~', $off ) );
	t3( 'dependent fields start visible when the toggle is on', 0 === preg_match( '~nsol-cf-hidden[^>]*data-key="field_nt3c_dep"~', $on ) && 0 === preg_match( '~nsol-cf-hidden[^>]*data-key="field_nt3c_intab"~', $on ) );
	t3( 'conditions are exposed to the script as JSON', str_contains( $on, 'data-conditions="' ) && str_contains( $on, '&quot;operator&quot;:&quot;==&quot;' ) );

	/* ============================ REST: relation search, oembed, permissions ============================ */
	$rest = static function ( string $method, string $route, array $params = array() ): WP_REST_Response {
		$r = new WP_REST_Request( $method, '/nsol/v1' . $route );
		foreach ( $params as $key => $val ) {
			$r->set_param( $key, $val );
		}
		return rest_do_request( $r );
	};

	$res  = $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_postobj'], 'q' => 'NSOLTEST3 Alpha' ) );
	$data = $res->get_data();
	t3( 'search applies the field post type filter', 200 === $res->get_status() && array( $pg_a ) === array_column( $data['results'], 'id' ), json_encode( $data ) );
	t3( 'search results carry a label and a type', 'NSOLTEST3 Alpha page' === ( $data['results'][0]['label'] ?? '' ) && 'Page' === ( $data['results'][0]['sub'] ?? '' ) );
	$all_pages = $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_rel'], 'q' => 'NSOLTEST3' ) )->get_data();
	$returned  = array_column( $all_pages['results'], 'id' );
	t3( 'search never returns trashed or other-type posts', ! in_array( $trashed, $returned, true ) && ! in_array( $post_a, $returned, true ) && in_array( $pg_b, $returned, true ) );
	t3( 'search paging reports no more results', false === $all_pages['more'] );
	t3( 'a page past the end is empty', array() === $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_rel'], 'q' => 'NSOLTEST3', 'page' => 5 ) )->get_data()['results'] );
	t3( 'search without a query lists posts', count( $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_postobj'] ) )->get_data()['results'] ) > 0 );

	$ures  = $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_user'], 'q' => 'NSOLTEST3' ) )->get_data();
	t3( 'user search honours the role filter', array( $u_sub ) === array_column( $ures['results'], 'id' ), json_encode( $ures ) );
	t3( 'user results expose only id, label and sub', array( 'id', 'label', 'sub' ) === array_keys( $ures['results'][0] ?? array() ) );
	t3( 'user search cannot probe email addresses', array() === $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_user'], 'q' => $email_token ) )->get_data()['results'] );

	t3( 'unknown field is a 404', 404 === $rest( 'GET', '/relation/search', array( 'field' => 'field_does_not_exist' ) )->get_status() );
	t3( 'a non searchable field type is a 400', 400 === $rest( 'GET', '/relation/search', array( 'field' => $k['nt3_text'] ) )->get_status() );
	t3( 'field parameter is required', 400 === $rest( 'GET', '/relation/search' )->get_status() );

	t3( 'oembed rejects a non-http url', 400 === $rest( 'GET', '/oembed', array( 'url' => 'javascript:alert(1)' ) )->get_status() );
	t3( 'oembed does not fetch internal addresses', 404 === $rest( 'GET', '/oembed', array( 'url' => 'http://127.0.0.1/video' ) )->get_status() );

	remove_filter( 'user_has_cap', $cap_filter );
	wp_set_current_user( 0 );
	foreach ( array(
		array( '/relation/search', array( 'field' => $k['nt3_postobj'] ) ),
		array( '/relation/search', array( 'field' => $k['nt3_user'] ) ),
		array( '/oembed', array( 'url' => 'https://example.com/x' ) ),
	) as list( $route, $params ) ) {
		$status = $rest( 'GET', $route, $params )->get_status();
		t3( "logged-out request to $route is refused", in_array( $status, array( 401, 403 ), true ), (string) $status );
	}
	add_filter( 'user_has_cap', $cap_filter );

	/* ============================ builder REST with every type ============================ */
	$payload = array( 'title' => 'NSOLTEST3 REST all', 'location' => $loc_page, 'fields' => array() );
	foreach ( $cfg['fieldTypes'] as $type ) {
		$payload['fields'][] = array_merge( array( 'label' => 'Rest ' . $type['label'], 'name' => 'nt3_rest_' . $type['type'], 'type' => $type['type'] ), $type['defaults'] );
	}
	$r = new WP_REST_Request( 'POST', '/nsol/v1/field-groups' );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $payload ) );
	$created = rest_do_request( $r );
	t3( 'builder accepts a field of every type with its default settings', 201 === $created->get_status(), wp_json_encode( $created->get_data() ) );
	if ( 201 === $created->get_status() ) {
		$groups[] = (int) $created->get_data()['id'];
		t3( 'every type persisted through REST', count( $cfg['fieldTypes'] ) === count( $created->get_data()['fields'] ) );
	}

	/* ============================ assets ============================ */
	update_option( Settings::OPTION, array_merge( Settings::all(), array( 'google_maps_api_key' => 'TESTKEY123' ) ) );
	FieldAssets::enqueue( array( 'color', 'map', 'picker' ) );
	t3( 'field script enqueued', wp_script_is( 'nsol-cf-fields', 'enqueued' ) );
	$deps   = wp_scripts()->registered['nsol-cf-fields']->deps;
	$before = wp_json_encode( wp_scripts()->get_data( 'nsol-cf-fields', 'before' ) );
	t3( 'field script depends on the colour picker and api-fetch', in_array( 'wp-color-picker', $deps, true ) && in_array( 'wp-api-fetch', $deps, true ) );
	t3( 'maps key is only exposed when a map field is present', str_contains( $before, 'TESTKEY123' ) );

	/* ============================ values API on other objects ============================ */
	Values::update( 'nt3_tax', array( (string) $cat2['term_id'] ), 'user_' . $u_sub );
	t3( 'taxonomy field on a user stores ids without touching post terms', array( $cat2['term_id'] ) === array_map( 'intval', (array) get_user_meta( $u_sub, 'nt3_tax', true ) ) );
	t3( 'values api respects tab/accordion/message', null === Values::get( 'nt3_acc', $page ) );
	t3( 'get_all returns referenced fields only', in_array( 'nt3_text', array_keys( Values::get_all( $page ) ), true ) && ! in_array( 'nt3_msg', array_keys( Values::get_all( $page ) ), true ) );

	t3( 'no PHP warnings anywhere in this run', array() === $php_issues, implode( ' | ', array_unique( $php_issues ) ) );
} catch ( Throwable $e ) {
	t3( 'no exception', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	remove_filter( 'user_has_cap', $cap_filter );
	foreach ( array_unique( $groups ) as $gid ) {
		$repo->delete( (int) $gid );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST3' ) ) as $leftover ) {
		wp_delete_post( $leftover, true );
	}
	foreach ( $attach as $aid ) {
		wp_delete_attachment( (int) $aid, true );
	}
	foreach ( $posts as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $files as $f ) {
		if ( file_exists( $f ) ) {
			unlink( $f );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $uid ) {
		if ( is_int( $uid ) ) {
			wp_delete_user( $uid );
		}
	}
	foreach ( $terms as $pair ) {
		wp_delete_term( $pair[0], $pair[1] );
	}
	if ( false === $old_settings ) {
		delete_option( Settings::OPTION );
	} else {
		update_option( Settings::OPTION, $old_settings );
	}
	Cache::flush();
	Registry::reset();
}

$res = $GLOBALS['t3'];
echo sprintf( "Phase 3 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
