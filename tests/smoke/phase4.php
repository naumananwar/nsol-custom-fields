<?php
/**
 * Phase 4 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase4.php
 *
 * Containers against a real database: group, repeater (nested), flexible content, gallery, clone.
 * Verifies the exact meta layout (identical to ACF), reading data written by hand in that layout, row cleanup,
 * the browser-style submit pipeline, clone modes and cycle protection, other object types, limits and cleanup.
 * Creates records prefixed "NSOLTEST4" and removes everything, even on failure.
 */

use Nsol\CustomFields\Admin\PostMetabox;
use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\FieldValueIO;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t4'] = array( 'pass' => 0, 'fail' => array() );

function t4( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t4']['pass'];
		return;
	}
	$GLOBALS['t4']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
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

$cap_filter = static fn( $caps ) => $caps + array(
	'manage_options' => true, 'edit_posts' => true, 'edit_post' => true, 'edit_others_posts' => true, 'edit_pages' => true,
	'edit_others_pages' => true, 'edit_published_pages' => true, 'edit_private_pages' => true, 'publish_posts' => true,
	'read_post' => true, 'read' => true, 'upload_files' => true,
);
add_filter( 'user_has_cap', $cap_filter );

$repo   = new FieldGroupRepository();
$groups = $posts = $users = $terms = $attach = $files = array();
$loc_page = array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) );

/** Names of stored meta for a post that start with a prefix (values and references), sorted. */
$meta_names = static function ( int $post_id, string $prefix ): array {
	$out = array();
	foreach ( array_keys( get_post_meta( $post_id ) ) as $key ) {
		if ( 0 === strpos( $key, $prefix ) || 0 === strpos( $key, '_' . $prefix ) ) {
			$out[] = $key;
		}
	}
	sort( $out );
	return $out;
};
$field_named = static fn( array $fields, string $name ) => array_values( array_filter( $fields, static fn( $f ) => $f['name'] === $name ) )[0] ?? null;

try {
	/* ============================ fixtures ============================ */
	$page  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST4 host', 'post_status' => 'draft' ) );
	$posts = array( $page );

	$upload = wp_upload_dir();
	$png    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( range( 1, 4 ) as $i ) {
		$path = trailingslashit( $upload['path'] ) . 'nsoltest4-' . $i . '-' . strtolower( wp_generate_password( 5, false ) ) . '.png';
		file_put_contents( $path, $png );
		$files[] = $path;
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'NSOLTEST4 img ' . $i, 'post_status' => 'inherit' ), $path );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
		$attach[] = $id;
	}
	list( $img1, $img2, $img3, $img4 ) = $attach;

	/* ============================ the main group ============================ */
	$g = $repo->save(
		array(
			'title'    => 'NSOLTEST4 Containers',
			'location' => $loc_page,
			'fields'   => array(
				array(
					'label' => 'Nt4 Address', 'type' => 'group',
					'sub_fields' => array(
						array( 'label' => 'City', 'type' => 'text', 'required' => true ),
						array( 'label' => 'Zip', 'type' => 'number' ),
					),
				),
				array(
					'label' => 'Nt4 Slides', 'type' => 'repeater', 'max' => 5, 'layout' => 'table',
					'sub_fields' => array(
						array( 'label' => 'Title', 'type' => 'text', 'required' => true ),
						array( 'label' => 'Qty', 'type' => 'number', 'min' => 1 ),
						array( 'label' => 'Flag', 'type' => 'true_false', 'key' => 'field_nt4_flag' ),
						array( 'label' => 'Why', 'type' => 'text', 'required' => true, 'conditional_logic' => array( array( array( 'field' => 'field_nt4_flag', 'operator' => '==', 'value' => '1' ) ) ) ),
						array(
							'label' => 'Buttons', 'type' => 'repeater',
							'sub_fields' => array(
								array( 'label' => 'Label', 'type' => 'text', 'required' => true ),
								array( 'label' => 'Url', 'type' => 'url' ),
							),
						),
					),
				),
				array(
					'label' => 'Nt4 Sections', 'type' => 'flexible_content', 'max' => 4,
					'layouts' => array(
						array( 'label' => 'Hero', 'name' => 'hero', 'max' => 1, 'sub_fields' => array( array( 'label' => 'Heading', 'type' => 'text', 'required' => true ) ) ),
						array( 'label' => 'Text', 'name' => 'text', 'sub_fields' => array( array( 'label' => 'Body', 'type' => 'textarea' ) ) ),
						array(
							'label' => 'Cards', 'name' => 'cards',
							'sub_fields' => array(
								array( 'label' => 'Items', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Text', 'type' => 'text' ) ) ),
							),
						),
					),
				),
				array( 'label' => 'Nt4 Gallery', 'type' => 'gallery', 'max' => 3, 'mime_types' => 'png, jpg' ),
				array( 'label' => 'Nt4 Plain', 'type' => 'text' ),
			),
		)
	);
	t4( 'container group saved', is_array( $g ), is_wp_error( $g ) ? $g->get_error_message() : '' );
	$groups[] = $g['id'];
	$F = $g['fields'];
	$addr  = $field_named( $F, 'nt4_address' );
	$rep   = $field_named( $F, 'nt4_slides' );
	$flex  = $field_named( $F, 'nt4_sections' );
	$gal   = $field_named( $F, 'nt4_gallery' );
	$plain = $field_named( $F, 'nt4_plain' );
	$k = static fn( array $parent, string $name ) => $field_named( $parent['sub_fields'], $name )['key'];
	$buttons = $field_named( $rep['sub_fields'], 'buttons' );
	$cards   = $field_named( $flex['layouts'][2]['sub_fields'], 'items' );

	/* ---- repository round trip ---- */
	t4( 'tree persisted: group, repeater, nested repeater', 2 === count( $addr['sub_fields'] ) && 5 === count( $rep['sub_fields'] ) && 2 === count( $buttons['sub_fields'] ) );
	t4( 'flexible layouts persisted with their own fields', 3 === count( $flex['layouts'] ) && 'hero' === $flex['layouts'][0]['name'] && 1 === count( $flex['layouts'][0]['sub_fields'] ) );
	t4( 'a repeater inside a layout persisted', 'items' === $cards['name'] && 1 === count( $cards['sub_fields'] ) );
	t4( 'layout keys and settings persisted', str_starts_with( $flex['layouts'][0]['key'], 'layout_' ) && 1 === $flex['layouts'][0]['max'] );
	t4( 'sub fields are stored as child posts of their container', (int) get_post( $rep['sub_fields'][0]['id'] )->post_parent === $rep['id'] );
	t4( 'layout sub fields are children of the flexible field, tagged with the layout', (int) get_post( $flex['layouts'][0]['sub_fields'][0]['id'] )->post_parent === $flex['id'] && str_contains( get_post( $flex['layouts'][0]['sub_fields'][0]['id'] )->post_content, $flex['layouts'][0]['key'] ) );
	t4( 'conditional logic inside a repeater persisted', 'field_nt4_flag' === $rep['sub_fields'][3]['conditional_logic'][0][0]['field'] );
	$list = rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/field-groups' ) )->get_data();
	$row  = array_values( array_filter( $list, static fn( $r ) => $r['id'] === $g['id'] ) )[0];
	t4( 'REST field count includes nested fields', count( FieldTree::flatten( $F ) ) === $row['fieldCount'] && $row['fieldCount'] > 15, (string) $row['fieldCount'] );

	/* ============================ exact storage layout (ACF compatible) ============================ */
	$ref = new ObjectRef( ObjectRef::POST, $page );
	Values::update( 'nt4_address', array( 'city' => 'Berlin', 'zip' => 10115 ), $page );
	t4( 'group: parent stored as empty string with its reference', '' === get_post_meta( $page, 'nt4_address', true ) && metadata_exists( 'post', $page, 'nt4_address' ) && $addr['key'] === get_post_meta( $page, '_nt4_address', true ) );
	t4( 'group: sub fields stored as {group}_{sub}', 'Berlin' === get_post_meta( $page, 'nt4_address_city', true ) && 10115 === (int) get_post_meta( $page, 'nt4_address_zip', true ) );
	t4( 'group: sub field references stored', $k( $addr, 'city' ) === get_post_meta( $page, '_nt4_address_city', true ) );
	t4( 'group reads back', array( 'city' => 'Berlin', 'zip' => 10115 ) === Values::get( 'nt4_address', $page ) );

	$rows = array(
		array( 'title' => 'First', 'qty' => 2, 'flag' => 0, 'buttons' => array( array( 'label' => 'Go', 'url' => 'https://a.test' ), array( 'label' => 'More', 'url' => 'https://b.test' ) ) ),
		array( 'title' => 'Second', 'qty' => 5, 'flag' => 1, 'why' => 'because', 'buttons' => array() ),
	);
	Values::update( 'nt4_slides', $rows, $page );
	t4( 'repeater: parent holds the row count and its reference', 2 === (int) get_post_meta( $page, 'nt4_slides', true ) && $rep['key'] === get_post_meta( $page, '_nt4_slides', true ) );
	t4( 'repeater: values stored as {name}_{i}_{sub}', 'First' === get_post_meta( $page, 'nt4_slides_0_title', true ) && 'Second' === get_post_meta( $page, 'nt4_slides_1_title', true ) && 5 === (int) get_post_meta( $page, 'nt4_slides_1_qty', true ) );
	t4( 'repeater: references stored per row', $k( $rep, 'title' ) === get_post_meta( $page, '_nt4_slides_1_title', true ) );
	t4( 'nested repeater: {name}_{i}_{inner} count and {name}_{i}_{inner}_{j}_{sub} values', 2 === (int) get_post_meta( $page, 'nt4_slides_0_buttons', true ) && 'More' === get_post_meta( $page, 'nt4_slides_0_buttons_1_label', true ) && 0 === (int) get_post_meta( $page, 'nt4_slides_1_buttons', true ) );
	t4( 'nested references stored', $k( $buttons, 'label' ) === get_post_meta( $page, '_nt4_slides_0_buttons_1_label', true ) );
	$read = Values::get( 'nt4_slides', $page );
	t4( 'repeater reads back as rows with formatted values', 2 === count( $read ) && 'First' === $read[0]['title'] && 2 === $read[0]['qty'] && true === $read[1]['flag'] && 'More' === $read[0]['buttons'][1]['label'] && array() === $read[1]['buttons'], json_encode( $read ) );
	t4( 'raw read keeps stored shapes', 2 === count( Values::get( 'nt4_slides', $page, false ) ) );

	$sections = array(
		array( 'acf_fc_layout' => 'hero', 'heading' => 'Welcome' ),
		array( 'acf_fc_layout' => 'text', 'body' => "Some\ntext" ),
		array( 'acf_fc_layout' => 'cards', 'items' => array( array( 'text' => 'one' ), array( 'text' => 'two' ) ) ),
	);
	Values::update( 'nt4_sections', $sections, $page );
	t4( 'flexible: parent holds the ordered layout names (serialised list)', array( 'hero', 'text', 'cards' ) === get_post_meta( $page, 'nt4_sections', true ) && $flex['key'] === get_post_meta( $page, '_nt4_sections', true ) );
	t4( 'flexible: values stored as {name}_{i}_{sub} using the row position', 'Welcome' === get_post_meta( $page, 'nt4_sections_0_heading', true ) && "Some\ntext" === get_post_meta( $page, 'nt4_sections_1_body', true ) && 'two' === get_post_meta( $page, 'nt4_sections_2_items_1_text', true ) );
	$flex_read = Values::get( 'nt4_sections', $page );
	t4( 'flexible reads back with the layout marker', 3 === count( $flex_read ) && 'cards' === $flex_read[2]['acf_fc_layout'] && 'one' === $flex_read[2]['items'][0]['text'] && 'Welcome' === $flex_read[0]['heading'], json_encode( $flex_read ) );
	t4( 'a flexible row only has the fields of its layout', ! array_key_exists( 'body', $flex_read[0] ) && ! array_key_exists( 'heading', $flex_read[1] ) );

	Values::update( 'nt4_gallery', array( $img1, $img2, $img3 ), $page );
	t4( 'gallery: serialised list of attachment ids', array( $img1, $img2, $img3 ) === array_map( 'intval', (array) get_post_meta( $page, 'nt4_gallery', true ) ) && $gal['key'] === get_post_meta( $page, '_nt4_gallery', true ) );

	/* ============================ reading data written by hand in the ACF layout ============================ */
	$manual = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST4 manual', 'post_status' => 'draft' ) );
	$posts[] = $manual;
	$put = static function ( int $id, string $name, $value, string $key ) {
		update_post_meta( $id, $name, $value );
		update_post_meta( $id, '_' . $name, $key );
	};
	$put( $manual, 'nt4_slides', '2', $rep['key'] );
	$put( $manual, 'nt4_slides_0_title', 'Migrated A', $k( $rep, 'title' ) );
	$put( $manual, 'nt4_slides_0_qty', '3', $k( $rep, 'qty' ) );
	$put( $manual, 'nt4_slides_0_buttons', '1', $buttons['key'] );
	$put( $manual, 'nt4_slides_0_buttons_0_label', 'Old button', $k( $buttons, 'label' ) );
	$put( $manual, 'nt4_slides_1_title', 'Migrated B', $k( $rep, 'title' ) );
	$put( $manual, 'nt4_slides_1_qty', '4', $k( $rep, 'qty' ) );
	$put( $manual, 'nt4_slides_1_buttons', '0', $buttons['key'] );
	$put( $manual, 'nt4_sections', array( 'text', 'hero' ), $flex['key'] );
	$put( $manual, 'nt4_sections_0_body', 'Imported body', $flex['layouts'][1]['sub_fields'][0]['key'] );
	$put( $manual, 'nt4_sections_1_heading', 'Imported hero', $flex['layouts'][0]['sub_fields'][0]['key'] );
	$put( $manual, 'nt4_address', '', $addr['key'] );
	$put( $manual, 'nt4_address_city', 'Hamburg', $k( $addr, 'city' ) );
	$m_slides = Values::get( 'nt4_slides', $manual );
	t4( 'ACF-shaped repeater data written by hand is read correctly', 2 === count( $m_slides ) && 'Migrated A' === $m_slides[0]['title'] && 3 === $m_slides[0]['qty'] && 'Old button' === $m_slides[0]['buttons'][0]['label'] && 'Migrated B' === $m_slides[1]['title'] && array() === $m_slides[1]['buttons'], json_encode( $m_slides ) );
	$m_flex = Values::get( 'nt4_sections', $manual );
	t4( 'ACF-shaped flexible data is read in layout order', 'text' === $m_flex[0]['acf_fc_layout'] && 'Imported body' === $m_flex[0]['body'] && 'hero' === $m_flex[1]['acf_fc_layout'] && 'Imported hero' === $m_flex[1]['heading'] );
	t4( 'ACF-shaped group data is read', 'Hamburg' === Values::get( 'nt4_address', $manual )['city'] );
	$put( $manual, 'nt4_sections', array( 'hero', 'ghost', 'text' ), $flex['key'] );
	$put( $manual, 'nt4_sections_2_body', 'after ghost', $flex['layouts'][1]['sub_fields'][0]['key'] );
	t4( 'rows of removed layouts are skipped', array( 'hero', 'text' ) === array_column( Values::get( 'nt4_sections', $manual ), 'acf_fc_layout' ) );
	// An ACF site stores the count as a string; absent counts mean "no value".
	t4( 'missing container reads as null', null === Values::get( 'nt4_slides', $page + 99999 ) );

	/* ============================ updates: shrinking, reordering, cleanup ============================ */
	Values::update( 'nt4_slides', array(
		array( 'title' => 'A', 'qty' => 1, 'flag' => 0, 'buttons' => array( array( 'label' => 'x', 'url' => '' ), array( 'label' => 'y', 'url' => '' ), array( 'label' => 'z', 'url' => '' ) ) ),
		array( 'title' => 'B', 'qty' => 2, 'flag' => 0, 'buttons' => array( array( 'label' => 'only', 'url' => '' ) ) ),
		array( 'title' => 'C', 'qty' => 3, 'flag' => 0, 'buttons' => array() ),
	), $page );
	t4( 'three rows stored', 3 === (int) get_post_meta( $page, 'nt4_slides', true ) && 'C' === get_post_meta( $page, 'nt4_slides_2_title', true ) );
	t4( 'the hidden "why" of the old second row did not leak into the new data', ! metadata_exists( 'post', $page, 'nt4_slides_1_why' ) );

	Values::update( 'nt4_slides', array( array( 'title' => 'Only', 'qty' => 9, 'flag' => 0, 'buttons' => array( array( 'label' => 'solo', 'url' => '' ) ) ) ), $page );
	$left = $meta_names( $page, 'nt4_slides' );
	t4( 'shrinking removes the values and references of removed rows', ! in_array( 'nt4_slides_1_title', $left, true ) && ! in_array( '_nt4_slides_1_title', $left, true ) && ! in_array( 'nt4_slides_2_title', $left, true ) && ! in_array( 'nt4_slides_2_qty', $left, true ), implode( ',', $left ) );
	t4( 'shrinking also removes nested rows that no longer exist', ! in_array( 'nt4_slides_0_buttons_1_label', $left, true ) && ! in_array( 'nt4_slides_0_buttons_2_label', $left, true ) && in_array( 'nt4_slides_0_buttons_0_label', $left, true ) && 'solo' === get_post_meta( $page, 'nt4_slides_0_buttons_0_label', true ) );
	t4( 'nothing but the surviving row remains', array( '_nt4_slides', '_nt4_slides_0_buttons', '_nt4_slides_0_buttons_0_label', '_nt4_slides_0_buttons_0_url', '_nt4_slides_0_flag', '_nt4_slides_0_qty', '_nt4_slides_0_title', 'nt4_slides', 'nt4_slides_0_buttons', 'nt4_slides_0_buttons_0_label', 'nt4_slides_0_buttons_0_url', 'nt4_slides_0_flag', 'nt4_slides_0_qty', 'nt4_slides_0_title' ) === $left, implode( ',', $left ) );

	// A similarly named, unrelated meta key must survive every cleanup.
	update_post_meta( $page, 'nt4_slides_extra', 'keep me' );
	update_post_meta( $page, 'nt4_slidesfoo_0_x', 'keep me too' );
	Values::update( 'nt4_slides', array(), $page );
	t4( 'an empty list is stored as zero rows and clears all rows', '0' === (string) get_post_meta( $page, 'nt4_slides', true ) && array( '_nt4_slides', 'nt4_slides', 'nt4_slides_extra', 'nt4_slidesfoo_0_x' ) === $meta_names( $page, 'nt4_slides' ), implode( ',', $meta_names( $page, 'nt4_slides' ) ) );
	t4( 'unrelated keys with a similar prefix were not touched', 'keep me' === get_post_meta( $page, 'nt4_slides_extra', true ) && 'keep me too' === get_post_meta( $page, 'nt4_slidesfoo_0_x', true ) );

	// Reordering: values follow the rows, no stale values from the previous order.
	Values::update( 'nt4_slides', array(
		array( 'title' => 'One', 'qty' => 1, 'flag' => 0, 'buttons' => array( array( 'label' => 'b1', 'url' => '' ) ) ),
		array( 'title' => 'Two', 'qty' => 2, 'flag' => 0, 'buttons' => array() ),
	), $page );
	Values::update( 'nt4_slides', array(
		array( 'title' => 'Two', 'qty' => 2, 'flag' => 0, 'buttons' => array() ),
		array( 'title' => 'One', 'qty' => 1, 'flag' => 0, 'buttons' => array( array( 'label' => 'b1', 'url' => '' ) ) ),
	), $page );
	$re = Values::get( 'nt4_slides', $page );
	t4( 'reordering rewrites the rows consistently', 'Two' === $re[0]['title'] && array() === $re[0]['buttons'] && 'One' === $re[1]['title'] && 'b1' === $re[1]['buttons'][0]['label'] && ! metadata_exists( 'post', $page, 'nt4_slides_0_buttons_0_label' ) );

	// Group merge semantics and deletion.
	Values::update( 'nt4_address', array( 'zip' => 20095 ), $page );
	t4( 'updating part of a group leaves the other members', 'Berlin' === Values::get( 'nt4_address', $page )['city'] && 20095 === Values::get( 'nt4_address', $page )['zip'] );
	Values::delete( 'nt4_sections', $page );
	t4( 'delete removes a flexible field with every row and reference', array() === $meta_names( $page, 'nt4_sections' ) );
	Values::delete( 'nt4_address', $page );
	t4( 'delete removes a group with its members', array() === $meta_names( $page, 'nt4_address' ) && null === Values::get( 'nt4_address', $page ) );
	Values::delete( 'nt4_slides', $page );
	t4( 'delete removes a repeater with every row', array( 'nt4_slides_extra', 'nt4_slidesfoo_0_x' ) === $meta_names( $page, 'nt4_slides' ) );
	t4( 'no PHP warnings in value IO', array() === $php_issues, implode( ' | ', $php_issues ) );

	/* ============================ get_all is top level only ============================ */
	Values::update( 'nt4_slides', array( array( 'title' => 'T', 'qty' => 1, 'flag' => 0, 'buttons' => array() ) ), $page );
	Values::update( 'nt4_address', array( 'city' => 'Rome', 'zip' => 1 ), $page );
	Values::update( 'nt4_plain', 'hello', $page );
	$all = Values::get_all( $page );
	t4( 'get_all lists containers once, not their nested meta', array_key_exists( 'nt4_slides', $all ) && array_key_exists( 'nt4_address', $all ) && ! array_key_exists( 'nt4_slides_0_title', $all ) && ! array_key_exists( 'nt4_address_city', $all ) && 'hello' === $all['nt4_plain'], implode( ',', array_keys( $all ) ) );
	Values::delete( 'nt4_slides', $page );
	Values::delete( 'nt4_address', $page );
	Values::delete( 'nt4_plain', $page );

	/* ============================ the submit pipeline, shaped like a browser post ============================ */
	$title_k = $k( $rep, 'title' );
	$qty_k   = $k( $rep, 'qty' );
	$why_k   = $k( $rep, 'why' );
	$btn_k   = $buttons['key'];
	$blabel  = $k( $buttons, 'label' );
	$burl    = $k( $buttons, 'url' );
	$input   = array(
		$addr['key'] => array( $k( $addr, 'city' ) => 'Paris', $k( $addr, 'zip' ) => '75001' ),
		$rep['key']  => array(
			'__marker__' => '1',
			'row-0'      => array( $title_k => 'Slide <b>one</b>', $qty_k => '2', 'field_nt4_flag' => '0', $btn_k => array( '__marker__' => '1', 'row-a' => array( $blabel => 'Go', $burl => 'https://a.test' ), 'row-b' => array( $blabel => 'More', $burl => '' ) ) ),
			'row-7'      => array( $title_k => 'Slide two', $qty_k => '5', 'field_nt4_flag' => '1', $why_k => 'because', $btn_k => array( '__marker__' => '1' ) ),
		),
		$flex['key'] => array(
			'__marker__' => '1',
			'r1' => array( '_layout' => 'hero', $flex['layouts'][0]['sub_fields'][0]['key'] => 'Welcome' ),
			'r2' => array( '_layout' => 'cards', $cards['key'] => array( '__marker__' => '1', 'i' => array( $cards['sub_fields'][0]['key'] => 'one' ), 'j' => array( $cards['sub_fields'][0]['key'] => 'two' ) ) ),
			'r3' => array( '_layout' => 'text', $flex['layouts'][1]['sub_fields'][0]['key'] => 'Body' ),
		),
		$gal['key']  => array( '', (string) $img2, (string) $img1 ),
	);
	$res = PostMetabox::store( get_post( $page ), $input );
	t4( 'browser-style input is accepted', array() === $res['errors'], json_encode( $res['errors'] ) );
	t4( 'group saved from the form', 'Paris' === get_post_meta( $page, 'nt4_address_city', true ) && 75001 === (int) get_post_meta( $page, 'nt4_address_zip', true ) );
	t4( 'rows are numbered by their order in the form, not by their ids', 'Slide one' === get_post_meta( $page, 'nt4_slides_0_title', true ) && 'Slide two' === get_post_meta( $page, 'nt4_slides_1_title', true ) && 2 === (int) get_post_meta( $page, 'nt4_slides', true ) );
	t4( 'nested rows from the form', 2 === (int) get_post_meta( $page, 'nt4_slides_0_buttons', true ) && 'More' === get_post_meta( $page, 'nt4_slides_0_buttons_1_label', true ) && 0 === (int) get_post_meta( $page, 'nt4_slides_1_buttons', true ) );
	t4( 'a field hidden by logic in row 1 (not submitted) is not stored; the visible one in row 2 is', ! metadata_exists( 'post', $page, 'nt4_slides_0_why' ) && 'because' === get_post_meta( $page, 'nt4_slides_1_why', true ) );
	t4( 'flexible from the form: layouts in form order, repeater inside a layout', array( 'hero', 'cards', 'text' ) === get_post_meta( $page, 'nt4_sections', true ) && 'two' === get_post_meta( $page, 'nt4_sections_1_items_1_text', true ) && 'Body' === get_post_meta( $page, 'nt4_sections_2_body', true ) );
	t4( 'gallery from the form keeps order and drops the empty marker', array( $img2, $img1 ) === array_map( 'intval', (array) get_post_meta( $page, 'nt4_gallery', true ) ) );
	t4( 'the value api returns what the form saved', 'Slide one' === Values::get( 'nt4_slides', $page )[0]['title'] && 'Paris' === Values::get( 'nt4_address', $page )['city'] );
	$gimgs = Values::get( 'nt4_gallery', $page );
	t4( 'gallery returns attachment arrays in order', is_array( $gimgs ) && $img2 === $gimgs[0]['ID'] && $img1 === $gimgs[1]['ID'] && 'image' === $gimgs[0]['type'] );

	// Validation: a nested required field, with row numbers, saves nothing for that container.
	$before_rows = get_post_meta( $page, 'nt4_slides_0_title', true );
	$bad = $input;
	$bad[ $rep['key'] ]['row-0'][ $title_k ] = '';
	$bad[ $rep['key'] ]['row-7'][ $why_k ]   = '';
	$res = PostMetabox::store( get_post( $page ), array( $rep['key'] => $bad[ $rep['key'] ] ) );
	t4( 'nested validation fails for the container', isset( $res['errors'][ $rep['key'] ] ) && ! in_array( $rep['key'], $res['saved'], true ) );
	$lines = explode( "\n", (string) ( $res['errors'][ $rep['key'] ] ?? '' ) );
	t4( 'every nested problem is reported with its row', 2 === count( $lines ) && str_contains( $lines[0], 'row 1' ) && str_contains( $lines[1], 'row 2' ), json_encode( $lines ) );
	t4( 'rejected container leaves stored rows untouched', $before_rows === get_post_meta( $page, 'nt4_slides_0_title', true ) );

	$res = PostMetabox::store( get_post( $page ), array( $rep['key'] => array_merge( $input[ $rep['key'] ], array( 'row-0' => array_merge( $input[ $rep['key'] ]['row-0'], array( $btn_k => array( '__marker__' => '1', 'q' => array( $blabel => '' ) ) ) ) ) ) ) );
	t4( 'a required field inside a nested repeater is reported', isset( $res['errors'][ $rep['key'] ] ) && str_contains( $res['errors'][ $rep['key'] ], 'Buttons' ), json_encode( $res['errors'] ) );

	$res = PostMetabox::store( get_post( $page ), array( $flex['key'] => array( '__marker__' => '1', 'a' => array( '_layout' => 'hero', $flex['layouts'][0]['sub_fields'][0]['key'] => 'One' ), 'b' => array( '_layout' => 'hero', $flex['layouts'][0]['sub_fields'][0]['key'] => 'Two' ) ) ) );
	t4( 'a layout used more often than allowed is rejected', isset( $res['errors'][ $flex['key'] ] ) && str_contains( $res['errors'][ $flex['key'] ], 'Hero' ) );
	$res = PostMetabox::store( get_post( $page ), array( $flex['key'] => array( '__marker__' => '1', 'a' => array( '_layout' => 'evil', 'x' => 'y' ), 'b' => array( 'no_layout' => 'x' ) ) ) );
	t4( 'rows with unknown or missing layouts are dropped, never stored', array() === $res['errors'] && array() === get_post_meta( $page, 'nt4_sections', true ), json_encode( get_post_meta( $page, 'nt4_sections', true ) ) );
	$res = PostMetabox::store( get_post( $page ), array( $rep['key'] => array_fill_keys( array( 'r1', 'r2', 'r3', 'r4', 'r5', 'r6' ), array( $title_k => 'x', $qty_k => '1', 'field_nt4_flag' => '0' ) ) + array( '__marker__' => '1' ) ) );
	t4( 'a repeater over its maximum is rejected', isset( $res['errors'][ $rep['key'] ] ) );
	$res = PostMetabox::store( get_post( $page ), array( $gal['key'] => array( '', (string) $img1, (string) $img2, (string) $img3, (string) $img4 ) ) );
	t4( 'a gallery over its maximum is rejected', isset( $res['errors'][ $gal['key'] ] ) );
	$res = PostMetabox::store( get_post( $page ), array( $gal['key'] => array( '', (string) $page ) ) );
	t4( 'a gallery rejects an id that is not an attachment', isset( $res['errors'][ $gal['key'] ] ) );

	$res = PostMetabox::store( get_post( $page ), array( $rep['key'] => array( '__marker__' => '1' ) ) );
	t4( 'removing every row in the form saves zero rows and clears the old ones', array() === $res['errors'] && '0' === (string) get_post_meta( $page, 'nt4_slides', true ) && ! metadata_exists( 'post', $page, 'nt4_slides_0_title' ) && ! metadata_exists( 'post', $page, 'nt4_slides_0_buttons_1_label' ) );
	$res = PostMetabox::store( get_post( $page ), array( $gal['key'] => array( '' ) ) );
	t4( 'clearing a gallery stores an empty list', array() === array_filter( (array) get_post_meta( $page, 'nt4_gallery', true ) ) );

	/* ============================ rendering ============================ */
	Values::update( 'nt4_slides', array( array( 'title' => 'Rendered', 'qty' => 1, 'flag' => 0, 'buttons' => array( array( 'label' => 'btn', 'url' => '' ) ) ) ), $page );
	Values::update( 'nt4_sections', array( array( 'acf_fc_layout' => 'hero', 'heading' => 'HeroHeading' ) ), $page );
	Values::update( 'nt4_gallery', array( $img1 ), $page );
	$mb = new PostMetabox();
	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => Registry::group_by_key( $g['key'] ) ) ) );
	$html = ob_get_clean();
	t4( 'rendering all containers raises no PHP warnings', array() === $php_issues, implode( ' | ', array_unique( $php_issues ) ) );
	t4( 'repeater markup: marker, token, template, existing row', str_contains( $html, 'name="nsol_cf[' . $rep['key'] . '][__marker__]"' ) && str_contains( $html, 'data-token="__NSOLROW_' . $rep['key'] . '__"' ) && str_contains( $html, '<template class="nsol-rows__template"' ) && str_contains( $html, 'name="nsol_cf[' . $rep['key'] . '][row-0][' . $title_k . ']"' ) );
	t4( 'the existing row shows its stored value', str_contains( $html, 'value="Rendered"' ) );
	t4( 'nested repeater renders inside the row with its own token and name path', str_contains( $html, 'nsol_cf[' . $rep['key'] . '][row-0][' . $btn_k . '][row-0][' . $blabel . ']' ) && str_contains( $html, '__NSOLROW_' . $btn_k . '__' ) );
	t4( 'flexible: three layout templates and the menu', 3 === preg_match_all( '~<template class="nsol-rows__template" data-layout="(hero|text|cards)"~', $html ) && str_contains( $html, 'class="nsol-flexible__layouts"' ) && str_contains( $html, 'name="nsol_cf[' . $flex['key'] . '][row-0][_layout]" value="hero"' ) );
	t4( 'layout display is applied to rows and templates', str_contains( $html, 'nsol-rows__row nsol-layout--block' ) && 3 === substr_count( $html, '<div class="nsol-rows__row nsol-layout--block" data-row-id="__NSOLROW_' . $flex['key'] . '__"' ) );
	t4( 'gallery markup lists the stored image with a hidden input', str_contains( $html, 'class="nsol-gallery"' ) && str_contains( $html, 'name="nsol_cf[' . $gal['key'] . '][]" value="' . $img1 . '"' ) );
	t4( 'group markup contains its sub fields under its own name', str_contains( $html, 'name="nsol_cf[' . $addr['key'] . '][' . $k( $addr, 'city' ) . ']"' ) );
	t4( 'rendered ids stay unique across rows and levels', preg_match_all( '~ id="([^"]+)"~', $html, $m ) && count( $m[1] ) === count( array_unique( $m[1] ) ), 'duplicates: ' . implode( ',', array_unique( array_diff_assoc( $m[1], array_unique( $m[1] ) ) ) ) );
	t4( 'conditional data is attached to nested fields', str_contains( $html, 'data-key="field_nt4_flag"' ) && str_contains( $html, 'data-conditions="' ) );
	Values::delete( 'nt4_slides', $page );
	Values::delete( 'nt4_sections', $page );
	Values::delete( 'nt4_gallery', $page );

	/* ============================ gallery validation and formats ============================ */
	t4( 'gallery accepts images within its settings', array() === PostMetabox::store( get_post( $page ), array( $gal['key'] => array( '', (string) $img3, (string) $img1 ) ) )['errors'] );
	$strict = $repo->save( array( 'title' => 'NSOLTEST4 Gallery rules', 'fields' => array(
		array( 'label' => 'Nt4 Jpg Only', 'type' => 'gallery', 'mime_types' => 'jpg' ),
		array( 'label' => 'Nt4 Wide', 'type' => 'gallery', 'min_width' => 100 ),
		array( 'label' => 'Nt4 Ids', 'type' => 'gallery', 'return_format' => 'id' ),
		array( 'label' => 'Nt4 Urls', 'type' => 'gallery', 'return_format' => 'url' ),
	) ) );
	$groups[] = $strict['id'];
	$strict_fields = array_column( $strict['fields'], null, 'name' );
	t4( 'gallery extension restriction', is_string( ( new Nsol\CustomFields\Fields\Types\GalleryField() )->validate( array( $img1 ), $strict_fields['nt4_jpg_only'] ) ) );
	t4( 'gallery dimension restriction', is_string( ( new Nsol\CustomFields\Fields\Types\GalleryField() )->validate( array( $img1 ), $strict_fields['nt4_wide'] ) ) );
	Values::update( 'nt4_ids', array( $img3, $img1 ), $manual );
	Values::update( 'nt4_urls', array( $img3, $img1 ), $manual );
	t4( 'gallery return formats: ids and urls, in order', array( $img3, $img1 ) === Values::get( 'nt4_ids', $manual ) && 2 === count( Values::get( 'nt4_urls', $manual ) ) && str_starts_with( Values::get( 'nt4_urls', $manual )[0], 'http' ) );
	wp_delete_attachment( $img3, true );
	$attach = array_values( array_diff( $attach, array( $img3 ) ) );
	t4( 'a deleted attachment is skipped when reading, the rest stay in order', array( $img1 ) === Values::get( 'nt4_ids', $manual ) );
	t4( 'deleting an attachment does not change the stored list (only reading skips it)', array( $img3, $img1 ) === array_map( 'intval', (array) get_post_meta( $manual, 'nt4_ids', true ) ) );

	/* ============================ clone ============================ */
	$src = $repo->save( array( 'title' => 'NSOLTEST4 Clone source', 'location' => array(), 'fields' => array(
		array( 'label' => 'Street', 'name' => 'nt4_street', 'type' => 'text' ),
		array( 'label' => 'City', 'name' => 'nt4_city', 'type' => 'text', 'required' => true ),
	) ) );
	$groups[] = $src['id'];
	$src2 = $repo->save( array( 'title' => 'NSOLTEST4 Clone source 2', 'location' => array(), 'fields' => array(
		array( 'label' => 'Note', 'name' => 'nt4_note', 'type' => 'text' ),
		array( 'label' => 'Skip me', 'name' => 'nt4_skipme', 'type' => 'text' ),
	) ) );
	$groups[] = $src2['id'];

	$consumer = $repo->save( array( 'title' => 'NSOLTEST4 Clone consumer', 'location' => $loc_page, 'fields' => array(
		array( 'label' => 'Own', 'name' => 'nt4_own', 'type' => 'text' ),
		array( 'label' => 'Shipping', 'name' => 'nt4_shipping', 'type' => 'clone', 'clone' => array( $src['key'] ), 'display' => 'seamless' ),
		array( 'label' => 'Billing', 'name' => 'nt4_billing', 'type' => 'clone', 'clone' => array( $src['key'] ), 'display' => 'group', 'layout' => 'table' ),
		array( 'label' => 'Home', 'name' => 'nt4_home', 'type' => 'clone', 'clone' => array( $src['key'] ), 'display' => 'seamless', 'prefix_name' => true, 'prefix_label' => true ),
		array( 'label' => 'Just a note', 'name' => 'nt4_justnote', 'type' => 'clone', 'clone' => array( $src2['fields'][0]['key'] ), 'display' => 'seamless' ),
		array( 'label' => 'After', 'name' => 'nt4_after', 'type' => 'text' ),
	) ) );
	t4( 'clone group saved', is_array( $consumer ), is_wp_error( $consumer ) ? $consumer->get_error_message() : '' );
	$groups[] = $consumer['id'];
	t4( 'the stored definition keeps the clone fields (not their copies)', array( 'nt4_own', 'nt4_shipping', 'nt4_billing', 'nt4_home', 'nt4_justnote', 'nt4_after' ) === array_column( $repo->find( $consumer['id'] )['fields'], 'name' ) );

	$runtime = Registry::group_by_key( $consumer['key'] );
	$names   = array_column( $runtime['fields'], 'name' );
	t4( 'at runtime the clones are replaced in place by the fields they reuse', array( 'nt4_own', 'nt4_street', 'nt4_city', 'nt4_billing', 'nt4_home_nt4_street', 'nt4_home_nt4_city', 'nt4_note', 'nt4_after' ) === $names, implode( ',', $names ) );
	$billing = $field_named( $runtime['fields'], 'nt4_billing' );
	t4( 'group display becomes a group field named after the clone', 'group' === $billing['type'] && 'table' === $billing['layout'] && array( 'nt4_street', 'nt4_city' ) === array_column( $billing['sub_fields'], 'name' ) );
	$shipping_city = $field_named( $runtime['fields'], 'nt4_city' );
	t4( 'copies have composite keys, the source is untouched', str_starts_with( $shipping_city['key'], $consumer['fields'][1]['key'] . '_' ) && $src['fields'][1]['key'] !== $shipping_city['key'] && 'City' === $shipping_city['label'] );
	t4( 'prefix_label prefixes the label', 'Home City' === $field_named( $runtime['fields'], 'nt4_home_nt4_city' )['label'] );
	t4( 'a single cloned field carries over its settings', true === $field_named( $runtime['fields'], 'nt4_city' )['required'] );
	t4( 'the cloned copy is found by its composite key', null !== Registry::field_by_key( $shipping_city['key'] ) && Registry::is_top_level_key( $shipping_city['key'] ) && ! Registry::is_top_level_key( $billing['sub_fields'][0]['key'] ) );

	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => $runtime ) ) );
	$chtml = ob_get_clean();
	t4( 'cloned fields render as ordinary fields under their composite keys', str_contains( $chtml, 'name="nsol_cf[' . $shipping_city['key'] . ']"' ) && str_contains( $chtml, 'name="nsol_cf[' . $billing['key'] . '][' . $billing['sub_fields'][0]['key'] . ']"' ) );

	$res = PostMetabox::store( get_post( $page ), array(
		$field_named( $runtime['fields'], 'nt4_street' )['key']  => '1 Main St',
		$shipping_city['key']                                    => 'Oslo',
		$billing['key']                                          => array( $billing['sub_fields'][0]['key'] => 'Bill St', $billing['sub_fields'][1]['key'] => 'Bergen' ),
		$field_named( $runtime['fields'], 'nt4_home_nt4_city' )['key'] => 'Trondheim',
		$field_named( $runtime['fields'], 'nt4_note' )['key']    => 'a note',
	) );
	t4( 'cloned fields save', array() === $res['errors'], json_encode( $res['errors'] ) );
	t4( 'seamless clone stores at the top level under the original names', '1 Main St' === get_post_meta( $page, 'nt4_street', true ) && 'Oslo' === get_post_meta( $page, 'nt4_city', true ) );
	t4( 'the reference points at the copy that wrote the value', $shipping_city['key'] === get_post_meta( $page, '_nt4_city', true ) );
	t4( 'group display stores as {clone}_{sub}', 'Bergen' === get_post_meta( $page, 'nt4_billing_nt4_city', true ) && '' === get_post_meta( $page, 'nt4_billing', true ) );
	t4( 'prefix_name stores under the prefixed name', 'Trondheim' === get_post_meta( $page, 'nt4_home_nt4_city', true ) );
	t4( 'single field clone', 'a note' === get_post_meta( $page, 'nt4_note', true ) );
	t4( 'values read back through the copies', 'Oslo' === Values::get( 'nt4_city', $page ) && 'Bergen' === Values::get( 'nt4_billing', $page )['nt4_city'] && 'Trondheim' === Values::get( 'nt4_home_nt4_city', $page ) );
	$res = PostMetabox::store( get_post( $page ), array( $shipping_city['key'] => '' ) );
	t4( 'validation of a cloned field follows the source (required)', isset( $res['errors'][ $shipping_city['key'] ] ) );

	// Editing the source group updates every clone.
	$edit = $src;
	$edit['fields'][] = array( 'label' => 'Country', 'name' => 'nt4_country', 'type' => 'text' );
	$saved_src = $repo->save( $edit, $src['id'] );
	t4( 'source group updated', is_array( $saved_src ), is_wp_error( $saved_src ) ? $saved_src->get_error_message() : '' );
	t4( 'a field added to the source appears in every clone', in_array( 'nt4_country', array_column( Registry::group_by_key( $consumer['key'] )['fields'], 'name' ), true ) && in_array( 'nt4_home_nt4_country', array_column( Registry::group_by_key( $consumer['key'] )['fields'], 'name' ), true ) && 3 === count( $field_named( Registry::group_by_key( $consumer['key'] )['fields'], 'nt4_billing' )['sub_fields'] ) );

	// Cycles.
	$self = $repo->save( array( 'title' => 'NSOLTEST4 Self clone', 'fields' => array( array( 'label' => 'Me', 'type' => 'clone', 'clone' => array( 'group_nsoltest4_self' ) ) ), 'key' => 'group_nsoltest4_self' ) );
	t4( 'a group cannot clone itself', is_wp_error( $self ) && 'nsol_clone_cycle' === $self->get_error_code(), is_wp_error( $self ) ? $self->get_error_code() : 'saved' );
	if ( is_array( $self ) ) {
		$groups[] = $self['id'];
	}
	$a = $repo->save( array( 'title' => 'NSOLTEST4 Cycle A', 'key' => 'group_nsoltest4_a', 'fields' => array( array( 'label' => 'A1', 'name' => 'nt4_a1', 'type' => 'text' ) ) ) );
	$groups[] = $a['id'];
	$b = $repo->save( array( 'title' => 'NSOLTEST4 Cycle B', 'key' => 'group_nsoltest4_b', 'fields' => array( array( 'label' => 'B1', 'name' => 'nt4_b1', 'type' => 'text' ), array( 'label' => 'CA', 'type' => 'clone', 'clone' => array( 'group_nsoltest4_a' ) ) ) ) );
	t4( 'B may clone A', is_array( $b ), is_wp_error( $b ) ? $b->get_error_message() : '' );
	$groups[] = $b['id'];
	$a2 = $a;
	$a2['fields'][] = array( 'label' => 'CB', 'type' => 'clone', 'clone' => array( 'group_nsoltest4_b' ) );
	$cycle = $repo->save( $a2, $a['id'] );
	t4( 'A cloning B (which clones A) is rejected with the chain in the message', is_wp_error( $cycle ) && 'nsol_clone_cycle' === $cycle->get_error_code() && str_contains( $cycle->get_error_message(), 'Cycle A' ) && str_contains( $cycle->get_error_message(), 'Cycle B' ), is_wp_error( $cycle ) ? $cycle->get_error_message() : 'saved' );
	t4( 'the rejected change was not stored', 1 === count( $repo->find( $a['id'] )['fields'] ) );

	// Deleting a clone source must not break the groups that cloned it.
	$repo->delete( $src2['id'] );
	$groups = array_values( array_diff( $groups, array( $src2['id'] ) ) );
	$after = array_column( Registry::group_by_key( $consumer['key'] )['fields'], 'name' );
	t4( 'deleting a clone source drops only that clone from the screen', ! in_array( 'nt4_note', $after, true ) && in_array( 'nt4_own', $after, true ) && in_array( 'nt4_after', $after, true ) );
	ob_start();
	$mb->render_group( get_post( $page ), array( 'args' => array( 'group' => Registry::group_by_key( $consumer['key'] ) ) ) );
	ob_end_clean();
	t4( 'rendering still works afterwards', array() === $php_issues, implode( ' | ', array_unique( $php_issues ) ) );

	// A clone inside a repeater writes nested values under composite keys.
	$nested_clone = $repo->save( array( 'title' => 'NSOLTEST4 Clone in repeater', 'location' => $loc_page, 'fields' => array(
		array( 'label' => 'Nt4 Rows', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Nt4 Addr', 'type' => 'clone', 'clone' => array( $src['key'] ), 'display' => 'group' ) ) ),
	) ) );
	$groups[] = $nested_clone['id'];
	$nc_rt   = Registry::group_by_key( $nested_clone['key'] )['fields'][0];
	$nc_grp  = $nc_rt['sub_fields'][0];
	Values::update( 'nt4_rows', array( array( 'nt4_addr' => array( 'nt4_street' => 'S', 'nt4_city' => 'C' ) ) ), $page );
	t4( 'clone (group display) inside a repeater row', 'group' === $nc_grp['type'] && 'C' === get_post_meta( $page, 'nt4_rows_0_nt4_addr_nt4_city', true ) && 'C' === Values::get( 'nt4_rows', $page )[0]['nt4_addr']['nt4_city'] );
	Values::delete( 'nt4_rows', $page );

	/* ============================ duplicate with nested + conditional logic + layouts (regression) ============================ */
	$dup = $repo->duplicate( $g['id'] );
	t4( 'a group with nesting, layouts and conditional logic can be duplicated', is_array( $dup ), is_wp_error( $dup ) ? $dup->get_error_message() : '' );
	if ( is_array( $dup ) ) {
		$groups[] = $dup['id'];
		$drep = $field_named( $dup['fields'], 'nt4_slides' );
		$dflex = $field_named( $dup['fields'], 'nt4_sections' );
		t4( 'duplicate has all-new keys, including layouts and nested fields', 0 === count( array_intersect( array_column( FieldTree::flatten( $F ), 'key' ), array_column( FieldTree::flatten( $dup['fields'] ), 'key' ) ) ) && $dflex['layouts'][0]['key'] !== $flex['layouts'][0]['key'] );
		$dflag = $field_named( $drep['sub_fields'], 'flag' );
		$dwhy  = $field_named( $drep['sub_fields'], 'why' );
		t4( 'duplicate conditional logic points at the duplicate\'s own sibling', $dflag['key'] === $dwhy['conditional_logic'][0][0]['field'] && 'field_nt4_flag' !== $dflag['key'] );
		t4( 'duplicate keeps the structure', 3 === count( $dflex['layouts'] ) && 1 === count( $dflex['layouts'][0]['sub_fields'] ) && 2 === count( $field_named( $drep['sub_fields'], 'buttons' )['sub_fields'] ) );
		t4( 'the duplicate is inactive so it does not shadow the original', false === $dup['active'] );
	}

	/* ============================ updating a group's structure ============================ */
	$cur = $repo->find( $g['id'] );
	$mod = $cur;
	array_pop( $mod['fields'][2]['layouts'] );          // drop the "cards" layout.
	array_shift( $mod['fields'][1]['sub_fields'] );     // drop the repeater's "title" sub field.
	$updated = $repo->save( $mod, $g['id'] );
	t4( 'removing a layout and a sub field saves', is_array( $updated ), is_wp_error( $updated ) ? $updated->get_error_message() : '' );
	t4( 'the removed layout is gone, the others keep their ids', 2 === count( $field_named( $updated['fields'], 'nt4_sections' )['layouts'] ) && $field_named( $updated['fields'], 'nt4_sections' )['layouts'][0]['sub_fields'][0]['id'] === $flex['layouts'][0]['sub_fields'][0]['id'] );
	t4( 'the removed layout\'s field posts were deleted', null === get_post( $cards['id'] ) && null === get_post( $cards['sub_fields'][0]['id'] ) );
	t4( 'the removed sub field post was deleted', null === get_post( $rep['sub_fields'][0]['id'] ) );

	/* ============================ other object types ============================ */
	Values::update( 'nt4_slides', array( array( 'qty' => 3, 'flag' => 0, 'buttons' => array( array( 'label' => 'opt', 'url' => '' ) ) ) ), 'option' );
	t4( 'options: repeater stored under the options prefix', 1 === (int) get_option( 'nsol_opt_nt4_slides' ) && '3' === (string) get_option( 'nsol_opt_nt4_slides_0_qty' ) && 'opt' === get_option( 'nsol_opt_nt4_slides_0_buttons_0_label' ) && $rep['key'] === get_option( 'nsol_opt__nt4_slides' ) );
	t4( 'options: reads back', 'opt' === Values::get( 'nt4_slides', 'option' )[0]['buttons'][0]['label'] );
	Values::update( 'nt4_slides', array(), 'option' );
	t4( 'options: shrinking removes stale option rows', false === get_option( 'nsol_opt_nt4_slides_0_qty' ) && false === get_option( 'nsol_opt_nt4_slides_0_buttons_0_label' ) && false === get_option( 'nsol_opt__nt4_slides_0_qty' ) && 0 === (int) get_option( 'nsol_opt_nt4_slides' ) );
	Values::delete( 'nt4_slides', 'option' );
	t4( 'options: delete removes the container', false === get_option( 'nsol_opt_nt4_slides' ) );

	$uid = wp_insert_user( array( 'user_login' => 'nsoltest4_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	$users[] = $uid;
	Values::update( 'nt4_slides', array( array( 'qty' => 8, 'flag' => 0, 'buttons' => array() ), array( 'qty' => 9, 'flag' => 0, 'buttons' => array() ) ), 'user_' . $uid );
	t4( 'user meta: repeater rows', 2 === (int) get_user_meta( $uid, 'nt4_slides', true ) && '9' === (string) get_user_meta( $uid, 'nt4_slides_1_qty', true ) && 9 === Values::get( 'nt4_slides', 'user_' . $uid )[1]['qty'] );
	Values::update( 'nt4_slides', array( array( 'qty' => 1, 'flag' => 0, 'buttons' => array() ) ), 'user_' . $uid );
	t4( 'user meta: shrinking cleans up', ! metadata_exists( 'user', $uid, 'nt4_slides_1_qty' ) && ! metadata_exists( 'user', $uid, '_nt4_slides_1_qty' ) );
	$term = wp_insert_term( 'NSOLTEST4 term ' . wp_generate_password( 4, false ), 'category' );
	$terms[] = $term['term_id'];
	Values::update( 'nt4_address', array( 'city' => 'TermCity' ), 'term_' . $term['term_id'] );
	t4( 'term meta: group', 'TermCity' === get_term_meta( $term['term_id'], 'nt4_address_city', true ) && 'TermCity' === Values::get( 'nt4_address', 'term_' . $term['term_id'] )['city'] );

	/* ============================ limits and size ============================ */
	$big_rows = array();
	for ( $i = 0; $i < 300; $i++ ) {
		$big_rows[] = array( 'qty' => $i + 1, 'flag' => 0, 'buttons' => array( array( 'label' => "b$i", 'url' => '' ) ) );
	}
	$t0 = microtime( true );
	Values::update( 'nt4_slides', $big_rows, $page );
	$write_s = microtime( true ) - $t0;
	$t0 = microtime( true );
	$big_read = Values::get( 'nt4_slides', $page );
	$read_s = microtime( true ) - $t0;
	t4( 'a 300 row repeater with nested rows round-trips', 300 === count( $big_read ) && 300 === $big_read[299]['qty'] && 'b299' === $big_read[299]['buttons'][0]['label'] );
	t4( 'a large repeater is written and read in reasonable time', $write_s < 20 && $read_s < 5, sprintf( 'write %.2fs, read %.2fs', $write_s, $read_s ) );
	global $wpdb;
	$q0 = $wpdb->num_queries;
	Values::update( 'nt4_slides', $big_rows, $page );
	$requeries = $wpdb->num_queries - $q0;
	t4( 'rewriting identical data does not rewrite every row (few database writes)', $requeries < 4000, (string) $requeries );
	array_pop( $big_rows );
	Values::update( 'nt4_slides', $big_rows, $page );
	t4( 'shrinking a large repeater removes only the last row', 299 === (int) get_post_meta( $page, 'nt4_slides', true ) && ! metadata_exists( 'post', $page, 'nt4_slides_299_qty' ) && 'b298' === get_post_meta( $page, 'nt4_slides_298_buttons_0_label', true ) );
	$limit = static fn() => 5;
	add_filter( 'nsol/max_rows', $limit );
	Values::update( 'nt4_slides', $big_rows, $page );
	t4( 'the nsol/max_rows filter caps rows written', 5 === (int) get_post_meta( $page, 'nt4_slides', true ) && ! metadata_exists( 'post', $page, 'nt4_slides_5_qty' ) );
	t4( 'and rows read', 5 === count( Values::get( 'nt4_slides', $page ) ) );
	remove_filter( 'nsol/max_rows', $limit );
	Values::delete( 'nt4_slides', $page );
	t4( 'deleting the large repeater leaves no rows behind', array( 'nt4_slides_extra', 'nt4_slidesfoo_0_x' ) === $meta_names( $page, 'nt4_slides' ) );

	/* ============================ REST: builder with a nested payload ============================ */
	$payload = array(
		'title'    => 'NSOLTEST4 REST nested',
		'location' => $loc_page,
		'fields'   => array(
			array( 'label' => 'R Slides', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'R Title', 'type' => 'text' ), array( 'label' => 'R Grp', 'type' => 'group', 'sub_fields' => array( array( 'label' => 'R Deep', 'type' => 'text' ) ) ) ) ),
			array( 'label' => 'R Flex', 'type' => 'flexible_content', 'layouts' => array( array( 'label' => 'One', 'sub_fields' => array( array( 'label' => 'R One Text', 'type' => 'text' ) ) ) ) ),
		),
	);
	$r = new WP_REST_Request( 'POST', '/nsol/v1/field-groups' );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $payload ) );
	$created = rest_do_request( $r );
	t4( 'REST accepts a nested payload', 201 === $created->get_status(), wp_json_encode( $created->get_data() ) );
	if ( 201 === $created->get_status() ) {
		$cid = (int) $created->get_data()['id'];
		$groups[] = $cid;
		$shown = rest_do_request( new WP_REST_Request( 'GET', "/nsol/v1/field-groups/$cid" ) )->get_data();
		t4( 'REST returns the same tree', 'r_deep' === $shown['fields'][0]['sub_fields'][1]['sub_fields'][0]['name'] && 'one' === $shown['fields'][1]['layouts'][0]['name'] && 'r_one_text' === $shown['fields'][1]['layouts'][0]['sub_fields'][0]['name'] );
		$cfg = rest_do_request( new WP_REST_Request( 'GET', '/nsol/v1/builder/config' ) )->get_data();
		$by  = array_column( $cfg['fieldTypes'], null, 'type' );
		t4( 'config tells the builder which types hold fields or layouts', 'fields' === $by['repeater']['supports']['sub_fields'] && 'fields' === $by['group']['supports']['sub_fields'] && 'layouts' === $by['flexible_content']['supports']['sub_fields'] && null === $by['text']['supports']['sub_fields'] );
		t4( 'config marks containers as unusable in conditions', false === $by['repeater']['supports']['logic_source'] && true === $by['text']['supports']['logic_source'] && false === $by['message']['supports']['logic_source'] );
		$nested_ids = array_column( FieldTree::flatten( $shown['fields'] ), 'id' );
		$repo->delete( $cid );
		$groups = array_values( array_diff( $groups, array( $cid ) ) );
		t4( 'deleting the group deletes every nested field post', array() === array_filter( array_map( 'get_post', $nested_ids ) ) );
	}
	$bad_nest = new WP_REST_Request( 'POST', '/nsol/v1/field-groups' );
	$bad_nest->set_header( 'content-type', 'application/json' );
	$bad_nest->set_body( wp_json_encode( array( 'title' => 'x', 'fields' => array( array( 'label' => 'Rep', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'A', 'name' => 'dup', 'type' => 'text' ), array( 'label' => 'B', 'name' => 'dup', 'type' => 'text' ) ) ) ) ) ) );
	t4( 'REST rejects duplicate sub field names with a 400', 400 === rest_do_request( $bad_nest )->get_status() );

	/* ============================ assets of nested fields ============================ */
	$assets = $repo->save( array( 'title' => 'NSOLTEST4 Nested assets', 'location' => $loc_page, 'fields' => array(
		array( 'label' => 'Nt4 Deep Rows', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Nt4 Deep Color', 'type' => 'color_picker' ) ) ),
	) ) );
	$groups[] = $assets['id'];
	global $wp_meta_boxes;
	$wp_meta_boxes = array();
	$mb->add_meta_boxes( 'page', get_post( $page ) );
	t4( 'assets needed only by nested fields are enqueued', wp_script_is( 'nsol-cf-fields', 'enqueued' ) && in_array( 'wp-color-picker', wp_scripts()->registered['nsol-cf-fields']->deps, true ) );

	t4( 'no PHP warnings anywhere in this run', array() === $php_issues, implode( ' | ', array_unique( $php_issues ) ) );
} catch ( Throwable $e ) {
	t4( 'no exception', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	remove_filter( 'user_has_cap', $cap_filter );
	foreach ( array_unique( $groups ) as $gid ) {
		$repo->delete( (int) $gid );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST4' ) ) as $leftover ) {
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
	foreach ( $terms as $tid ) {
		wp_delete_term( $tid, 'category' );
	}
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%nt4\\_%' OR option_name LIKE 'nsol\\_opt\\_nt4\\_%' OR option_name LIKE 'nsol\\_opt\\_\\_nt4\\_%'" ); // phpcs:ignore WordPress.DB
	Cache::flush();
	Registry::reset();
}

$res = $GLOBALS['t4'];
echo sprintf( "Phase 4 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
