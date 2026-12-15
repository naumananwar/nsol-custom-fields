<?php
/**
 * Phase 6 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase6.php
 *
 * The developer API against a real database: nsol_* functions on posts, users, terms, comments and options pages,
 * output escaping, repeater / flexible / nested loops, return formats, relationship queries, field objects and groups,
 * code-registered groups, and the values REST API with its permission matrix, validation and exposure rules.
 * Creates records prefixed "NSOLTEST6" / "nt6" and removes everything, even on failure.
 */

use Nsol\CustomFields\Api\RowLoop;
use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t6'] = array( 'pass' => 0, 'fail' => array() );

function t6( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t6']['pass'];
		return;
	}
	$GLOBALS['t6']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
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

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$admin  = (int) ( $admins[0] ?? 0 );
if ( 0 === $admin ) {
	echo "No administrator exists on this site; cannot run the smoke test.\n";
	exit( 1 );
}

$groups = new FieldGroupRepository();
$made   = array( 'groups' => array(), 'posts' => array(), 'users' => array(), 'terms' => array(), 'comments' => array(), 'attach' => array(), 'files' => array(), 'defs' => array() );
$repo_opt = new DefinitionRepository( KindRegistry::get( 'options-pages' ) );

/** Call a REST route as the current user. */
$rest = static function ( string $method, string $route, ?array $body = null, array $query = array() ) {
	$request = new WP_REST_Request( $method, '/nsol/v1' . $route );
	foreach ( $query as $k => $v ) {
		$request->set_param( $k, $v );
	}
	if ( null !== $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $request );
};
$status_in = static fn( $res, array $codes ): bool => in_array( $res->get_status(), $codes, true );

try {
	wp_set_current_user( $admin );
	rest_get_server();

	/* ============================ fixtures ============================ */
	$subscriber = wp_insert_user( array( 'user_login' => 'nsoltest6sub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest6sub@example.invalid', 'role' => 'subscriber' ) );
	$editor     = wp_insert_user( array( 'user_login' => 'nsoltest6ed', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest6ed@example.invalid', 'role' => 'editor' ) );
	$made['users'] = array( $subscriber, $editor );

	$page   = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST6 host', 'post_status' => 'publish' ) );
	$other  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST6 other', 'post_status' => 'publish' ) );
	$third  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST6 third', 'post_status' => 'publish' ) );
	$draft  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST6 draft', 'post_status' => 'draft' ) );
	$made['posts'] = array( $page, $other, $third, $draft );

	$upload = wp_upload_dir();
	$png    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$path = trailingslashit( $upload['path'] ) . 'nsoltest6-' . strtolower( wp_generate_password( 5, false ) ) . '.png';
	file_put_contents( $path, $png );
	$made['files'][] = $path;
	$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'NSOLTEST6 img', 'post_status' => 'inherit' ), $path );
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $path ) );
	$made['attach'][] = $att;

	$term = wp_insert_term( 'NSOLTEST6 cat', 'category' );
	$term_id = (int) $term['term_id'];
	$made['terms'][] = $term_id;
	$comment_id = wp_insert_comment( array( 'comment_post_ID' => $page, 'comment_content' => 'NSOLTEST6 comment', 'comment_approved' => 1, 'comment_author' => 'nt6' ) );
	$made['comments'][] = $comment_id;

	$def = $repo_opt->save( array( 'slug' => 'nt6-site', 'page_title' => 'NSOLTEST6 Site', 'capability' => 'manage_options' ) );
	$made['defs'][] = (int) $def['id'];

	$main = $groups->save(
		array(
			'title'    => 'NSOLTEST6 Page fields',
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
			'fields'   => array(
				array( 'label' => 'Nt6 Title', 'type' => 'text' ),
				array( 'label' => 'Nt6 Note', 'type' => 'text' ),
				array( 'label' => 'Nt6 Secret', 'type' => 'password' ),
				array( 'label' => 'Nt6 Body', 'type' => 'wysiwyg' ),
				array( 'label' => 'Nt6 Image', 'type' => 'image', 'return_format' => 'array' ),
				array( 'label' => 'Nt6 Rel', 'type' => 'relationship', 'post_type' => array( 'page' ), 'max' => 3, 'return_format' => 'id' ),
				array( 'label' => 'Nt6 Rel Obj', 'type' => 'relationship', 'post_type' => array( 'page' ), 'return_format' => 'object' ),
				array( 'label' => 'Nt6 Owner', 'type' => 'user', 'return_format' => 'object' ),
				array( 'label' => 'Nt6 Group', 'type' => 'group', 'sub_fields' => array( array( 'label' => 'City', 'type' => 'text' ) ) ),
				array(
					'label' => 'Nt6 Slides', 'type' => 'repeater',
					'sub_fields' => array(
						array( 'label' => 'Slide Title', 'name' => 'title', 'type' => 'text', 'required' => true ),
						array( 'label' => 'Slide Copy', 'name' => 'copy', 'type' => 'wysiwyg' ),
						array( 'label' => 'Buttons', 'type' => 'repeater', 'sub_fields' => array( array( 'label' => 'Btn Label', 'name' => 'label', 'type' => 'text' ) ) ),
					),
				),
				array(
					'label' => 'Nt6 Sections', 'type' => 'flexible_content',
					'layouts' => array(
						array( 'label' => 'Hero', 'name' => 'hero', 'sub_fields' => array( array( 'label' => 'Hero Heading', 'name' => 'heading', 'type' => 'text' ) ) ),
						array( 'label' => 'Text', 'name' => 'text', 'sub_fields' => array( array( 'label' => 'Text Body', 'name' => 'body', 'type' => 'textarea' ) ) ),
					),
				),
				array( 'label' => 'Nt6 Mode', 'type' => 'select', 'key' => 'field_nt6_mode', 'choices' => "a : A\nb : B" ),
				array( 'label' => 'Nt6 Why', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_nt6_mode', 'operator' => '==', 'value' => 'b' ) ) ) ),
			),
		)
	);
	$made['groups'][] = (int) $main['id'];
	$ug = $groups->save( array( 'title' => 'NSOLTEST6 User', 'location' => array( array( array( 'param' => 'user_form', 'operator' => '==', 'value' => 'edit' ) ) ), 'fields' => array( array( 'label' => 'Nt6 Bio', 'type' => 'text' ) ) ) );
	$tg = $groups->save( array( 'title' => 'NSOLTEST6 Term', 'location' => array( array( array( 'param' => 'taxonomy', 'operator' => '==', 'value' => 'category' ) ) ), 'fields' => array( array( 'label' => 'Nt6 Color', 'type' => 'text' ) ) ) );
	$cg = $groups->save( array( 'title' => 'NSOLTEST6 Comment', 'location' => array( array( array( 'param' => 'comment', 'operator' => '==', 'value' => 'comment' ) ) ), 'fields' => array( array( 'label' => 'Nt6 Rating', 'type' => 'number', 'min' => 1, 'max' => 5 ) ) ) );
	$og = $groups->save( array( 'title' => 'NSOLTEST6 Options', 'location' => array( array( array( 'param' => 'options_page', 'operator' => '==', 'value' => 'nt6-site' ) ) ), 'fields' => array( array( 'label' => 'Nt6 Tagline', 'type' => 'text' ) ) ) );
	foreach ( array( $ug, $tg, $cg, $og ) as $g ) {
		t6( 'fixture group saved', ! is_wp_error( $g ), is_wp_error( $g ) ? $g->get_error_message() : '' );
		$made['groups'][] = (int) ( $g['id'] ?? 0 );
	}
	Cache::flush();

	/* ============================ the functions exist ============================ */
	$names = array( 'get_field', 'the_field', 'get_fields', 'update_field', 'delete_field', 'have_rows', 'the_row', 'get_sub_field', 'the_sub_field', 'get_row', 'get_row_index', 'get_row_layout', 'reset_rows', 'get_option', 'the_option', 'update_option', 'get_field_object', 'get_field_objects', 'get_field_groups', 'register_field_group', 'get_related_query', 'get_posts_referencing' );
	$missing = array_filter( $names, static fn( $n ) => ! function_exists( 'nsol_' . $n ) );
	t6( 'every documented function exists', array() === $missing, implode( ',', $missing ) );

	/* ============================ values on every object type ============================ */
	t6( 'explicit post id: update then get', nsol_update_field( 'nt6_note', 'hello', $page ) && 'hello' === nsol_get_field( 'nt6_note', $page ) );
	t6( 'post id as a numeric string', 'hello' === nsol_get_field( 'nt6_note', (string) $page ) );
	t6( 'post object accepted', 'hello' === nsol_get_field( 'nt6_note', get_post( $page ) ) );
	$GLOBALS['post'] = get_post( $page );
	setup_postdata( $GLOBALS['post'] );
	t6( 'current post is the default', 'hello' === nsol_get_field( 'nt6_note' ) );
	t6( 'updating the current post', nsol_update_field( 'nt6_note', 'current' ) && 'current' === nsol_get_field( 'nt6_note', $page ) );
	t6( 'another post is unaffected by the current one', null === nsol_get_field( 'nt6_note', $other ) );
	t6( 'delete removes the value', nsol_delete_field( 'nt6_note' ) && null === nsol_get_field( 'nt6_note', $page ) && '' === (string) get_post_meta( $page, 'nt6_note', true ) && '' === (string) get_post_meta( $page, '_nt6_note', true ) );
	t6( 'invalid names are refused, not stored', false === nsol_update_field( 'bad name!', 'x', $page ) && null === nsol_get_field( 'bad name!', $page ) );
	t6( 'no object, no value', null === nsol_get_field( 'nt6_note', 0 ) );

	t6( 'user: update + get', nsol_update_field( 'nt6_bio', 'Writer', 'user_' . $editor ) && 'Writer' === nsol_get_field( 'nt6_bio', 'user_' . $editor ) && 'Writer' === get_user_meta( $editor, 'nt6_bio', true ) );
	t6( 'user object accepted', 'Writer' === nsol_get_field( 'nt6_bio', get_userdata( $editor ) ) );
	t6( 'term: update + get', nsol_update_field( 'nt6_color', 'teal', 'term_' . $term_id ) && 'teal' === nsol_get_field( 'nt6_color', 'term_' . $term_id ) && 'teal' === get_term_meta( $term_id, 'nt6_color', true ) );
	t6( 'term object accepted', 'teal' === nsol_get_field( 'nt6_color', get_term( $term_id ) ) );
	t6( 'comment: update + get', nsol_update_field( 'nt6_rating', 4, 'comment_' . $comment_id ) && 4 === (int) nsol_get_field( 'nt6_rating', 'comment_' . $comment_id ) && '4' === (string) get_comment_meta( $comment_id, 'nt6_rating', true ) );
	t6( 'option: update + get', nsol_update_option( 'nt6_tagline', 'Site tagline' ) && 'Site tagline' === nsol_get_option( 'nt6_tagline' ) && 'Site tagline' === get_option( 'nsol_opt_nt6_tagline' ) );
	t6( '"options" and "option" are the same object', 'Site tagline' === nsol_get_field( 'nt6_tagline', 'options' ) && 'Site tagline' === nsol_get_field( 'nt6_tagline', 'option' ) );
	ob_start();
	nsol_the_option( 'nt6_tagline' );
	t6( 'nsol_the_option echoes', 'Site tagline' === ob_get_clean() );
	t6( 'objects of different types do not collide on the same id', null === nsol_get_field( 'nt6_bio', $editor ), 'a bare id is a post, never a user' );

	/* ============================ get_fields ============================ */
	nsol_update_field( 'nt6_title', 'T', $page );
	nsol_update_field( 'nt6_image', $att, $page );
	$all = nsol_get_fields( $page );
	t6( 'get_fields returns top level fields by name', isset( $all['nt6_title'], $all['nt6_image'] ) && 'T' === $all['nt6_title'] );
	t6( 'get_fields formats by default', is_array( $all['nt6_image'] ) && $att === $all['nt6_image']['ID'] );
	t6( 'get_fields can return the stored values', (int) nsol_get_fields( $page, false )['nt6_image'] === $att );
	t6( 'get_fields on an object with nothing is empty', array() === nsol_get_fields( $other ) );
	t6( 'image return format: array with url and sizes', str_starts_with( nsol_get_field( 'nt6_image', $page )['url'], 'http' ) && isset( nsol_get_field( 'nt6_image', $page )['sizes']['thumbnail'] ) );
	t6( 'raw image value is the id', $att === (int) nsol_get_field( 'nt6_image', $page, false ) );

	/* ============================ output escaping ============================ */
	nsol_update_field( 'nt6_note', '<script>alert(1)</script> & <b>x</b>', $page );
	ob_start();
	nsol_the_field( 'nt6_note', $page );
	$o = ob_get_clean();
	t6( 'the_field escapes text', false === strpos( $o, '<script' ) && false === strpos( $o, '<b>' ) && false !== strpos( $o, '&lt;script&gt;' ) && false !== strpos( $o, '&amp;' ), $o );
	nsol_update_field( 'nt6_body', '<p onclick="x()">Hello <strong>world</strong></p><script>bad()</script>', $page );
	ob_start();
	nsol_the_field( 'nt6_body', $page );
	$o = ob_get_clean();
	t6( 'the_field keeps safe markup of editor fields and strips scripts and handlers', false !== strpos( $o, '<strong>world</strong>' ) && false === strpos( $o, '<script' ) && false === strpos( $o, 'onclick' ), $o );
	ob_start();
	nsol_the_field( 'nt6_image', $page );
	$o = ob_get_clean();
	t6( 'the_field prints the url of an image', str_starts_with( $o, 'http' ) && false === strpos( $o, 'Array' ), $o );
	ob_start();
	nsol_the_field( 'nt6_does_not_exist', $page );
	t6( 'the_field prints nothing for a missing field', '' === ob_get_clean() );
	update_post_meta( $page, 'nt6_plain', '<i>unmanaged</i>' );
	ob_start();
	nsol_the_field( 'nt6_plain', $page );
	t6( 'the_field escapes values of unregistered meta too', '&lt;i&gt;unmanaged&lt;/i&gt;' === ob_get_clean() );
	delete_post_meta( $page, 'nt6_plain' );

	/* ============================ repeater, nested and flexible loops ============================ */
	nsol_update_field(
		'nt6_slides',
		array(
			array( 'title' => 'One', 'copy' => '<p>Copy <em>1</em></p><script>x()</script>', 'buttons' => array( array( 'label' => 'A' ), array( 'label' => 'B' ) ) ),
			array( 'title' => '<Two>', 'copy' => '', 'buttons' => array() ),
			array( 'title' => 'Three', 'copy' => 'plain', 'buttons' => array( array( 'label' => 'C' ) ) ),
		),
		$page
	);
	$trace = array();
	while ( nsol_have_rows( 'nt6_slides' ) ) {
		nsol_the_row();
		$trace[] = nsol_get_row_index() . ':' . nsol_get_sub_field( 'title' );
		while ( nsol_have_rows( 'buttons' ) ) {
			nsol_the_row();
			$trace[] = '  ' . nsol_get_row_index() . ':' . nsol_get_sub_field( 'label' );
		}
	}
	t6( 'nested loops walk every row in order', array( '1:One', '  1:A', '  2:B', '2:<Two>', '3:Three', '  1:C' ) === $trace, wp_json_encode( $trace ) );
	t6( 'finished loops leave no state', 0 === RowLoop::depth() );
	$count = 0;
	while ( nsol_have_rows( 'nt6_slides', $page ) ) {
		nsol_the_row();
		++$count;
	}
	t6( 'the same field can be looped again', 3 === $count );
	$count = 0;
	while ( nsol_have_rows( 'nt6_slides', $other ) ) {
		++$count;
		break;
	}
	t6( 'a field with no rows does not loop', 0 === $count );
	t6( 'get_field returns the rows too', 3 === count( nsol_get_field( 'nt6_slides', $page ) ) );
	ob_start();
	while ( nsol_have_rows( 'nt6_slides', $page ) ) {
		nsol_the_row();
		echo '[';
		nsol_the_sub_field( 'title' );
		echo '|';
		nsol_the_sub_field( 'copy' );
		echo ']';
	}
	$o = ob_get_clean();
	t6( 'the_sub_field escapes text sub fields', false !== strpos( $o, '[One|' ) && false !== strpos( $o, '&lt;Two&gt;' ) && false === strpos( $o, '<Two>' ), $o );
	t6( 'the_sub_field filters editor sub fields by their real type', false !== strpos( $o, '<em>1</em>' ) && false === strpos( $o, '<script' ), $o );
	t6( 'sub fields outside a loop are null', null === nsol_get_sub_field( 'title' ) && false === nsol_get_row() && 0 === nsol_get_row_index() );

	$stopped = '';
	while ( nsol_have_rows( 'nt6_slides', $page ) ) {
		nsol_the_row();
		$stopped = nsol_get_sub_field( 'title' );
		break;
	}
	nsol_reset_rows();
	$again = '';
	while ( nsol_have_rows( 'nt6_slides', $page ) ) {
		nsol_the_row();
		$again = nsol_get_sub_field( 'title' );
		break;
	}
	nsol_reset_rows();
	t6( 'reset_rows after a break starts the loop over', 'One' === $stopped && 'One' === $again );

	nsol_update_field(
		'nt6_sections',
		array(
			array( 'acf_fc_layout' => 'hero', 'heading' => 'Welcome' ),
			array( 'acf_fc_layout' => 'text', 'body' => 'Body copy' ),
			array( 'acf_fc_layout' => 'hero', 'heading' => 'Again' ),
		),
		$page
	);
	$flex = array();
	while ( nsol_have_rows( 'nt6_sections', $page ) ) {
		nsol_the_row();
		$flex[] = nsol_get_row_layout() . '=' . ( nsol_get_sub_field( 'heading' ) ?? nsol_get_sub_field( 'body' ) );
	}
	t6( 'flexible content loops give each row its layout', array( 'hero=Welcome', 'text=Body copy', 'hero=Again' ) === $flex, wp_json_encode( $flex ) );
	t6( 'the stored layout order and names match the ACF layout', array( 'hero', 'text', 'hero' ) === get_post_meta( $page, 'nt6_sections', true ) );

	nsol_update_field( 'nt6_group', array( 'city' => 'Paris' ), $page );
	t6( 'group value reads back', 'Paris' === nsol_get_field( 'nt6_group', $page )['city'] );

	/* ============================ relationships ============================ */
	nsol_update_field( 'nt6_rel', array( $third, $other ), $page );
	t6( 'relationship keeps the chosen order', array( $third, $other ) === nsol_get_field( 'nt6_rel', $page ) );
	$q = nsol_get_related_query( 'nt6_rel', $page );
	t6( 'related query returns those posts in that order', array( $third, $other ) === wp_list_pluck( $q->posts, 'ID' ) );
	$q = nsol_get_related_query( 'nt6_rel', $page, array( 'posts_per_page' => 1 ) );
	t6( 'related query honours extra arguments', array( $third ) === wp_list_pluck( $q->posts, 'ID' ) );
	$q = nsol_get_related_query( 'nt6_rel', $other );
	t6( 'no related posts means no results, never all posts', 0 === count( $q->posts ) );
	t6( 'reverse lookup finds the posts that point at a post', array( $page ) === nsol_get_posts_referencing( 'nt6_rel', $other ) && array( $page ) === nsol_get_posts_referencing( 'nt6_rel', $third ) );
	t6( 'reverse lookup finds nothing for an unrelated post', array() === nsol_get_posts_referencing( 'nt6_rel', $page ) );
	nsol_update_field( 'nt6_rel', array( $other ), $third );
	t6( 'reverse lookup returns every referencing post', array( $page, $third ) === nsol_get_posts_referencing( 'nt6_rel', $other ), wp_json_encode( nsol_get_posts_referencing( 'nt6_rel', $other ) ) );
	t6( 'reverse lookup respects the result limit', 1 === count( nsol_get_posts_referencing( 'nt6_rel', $other, array( 'posts_per_page' => 1 ) ) ) );
	t6( 'reverse lookup refuses bad field names and ids', array() === nsol_get_posts_referencing( 'x; DROP', $other ) && array() === nsol_get_posts_referencing( 'nt6_rel', 0 ) );
	nsol_update_field( 'nt6_rel_obj', array( $other ), $page );
	t6( 'object return format gives post objects', ( nsol_get_field( 'nt6_rel_obj', $page )[0] ?? null ) instanceof WP_Post );

	/* ============================ field objects and groups ============================ */
	$fo = nsol_get_field_object( 'nt6_title', $page );
	t6( 'field object has definition and value', is_array( $fo ) && 'nt6_title' === $fo['name'] && 'text' === $fo['type'] && 'T' === $fo['value'] && str_starts_with( $fo['key'], 'field_' ) );
	$by_key = nsol_get_field_object( $fo['key'], $page );
	t6( 'field object found by key', is_array( $by_key ) && 'nt6_title' === $by_key['name'] );
	t6( 'unknown field object is false', false === nsol_get_field_object( 'nt6_nothing_here', $page ) );
	$slides = nsol_get_field_object( 'nt6_slides', $page );
	t6( 'container field object includes sub fields and rows', 3 === count( $slides['value'] ) && 'title' === $slides['sub_fields'][0]['name'] );
	$objs = nsol_get_field_objects( $page );
	t6( 'field objects keyed by name', isset( $objs['nt6_title'] ) && 'T' === $objs['nt6_title']['value'] );

	$ids_for = static fn( array $g ): array => array_column( $g, 'id' );
	t6( 'get_field_groups lists every active group', in_array( (int) $main['id'], $ids_for( nsol_get_field_groups() ), true ) );
	t6( 'filter by post type', in_array( (int) $main['id'], $ids_for( nsol_get_field_groups( array( 'post_type' => 'page' ) ) ), true ) && ! in_array( (int) $main['id'], $ids_for( nsol_get_field_groups( array( 'post_type' => 'post' ) ) ), true ) );
	t6( 'filter by post id', in_array( (int) $main['id'], $ids_for( nsol_get_field_groups( array( 'post_id' => $page ) ) ), true ) );
	t6( 'filter by taxonomy', in_array( (int) $tg['id'], $ids_for( nsol_get_field_groups( array( 'taxonomy' => 'category' ) ) ), true ) && ! in_array( (int) $tg['id'], $ids_for( nsol_get_field_groups( array( 'taxonomy' => 'post_tag' ) ) ), true ) );
	t6( 'filter by user form', in_array( (int) $ug['id'], $ids_for( nsol_get_field_groups( array( 'user_form' => 'edit' ) ) ), true ) );
	t6( 'filter by options page', in_array( (int) $og['id'], $ids_for( nsol_get_field_groups( array( 'options_page' => 'nt6-site' ) ) ), true ) && ! in_array( (int) $og['id'], $ids_for( nsol_get_field_groups( array( 'options_page' => 'other' ) ) ), true ) );
	t6( 'filter by comment type', in_array( (int) $cg['id'], $ids_for( nsol_get_field_groups( array( 'comment_type' => 'comment' ) ) ), true ) );
	t6( 'a post filter does not return term groups', ! in_array( (int) $tg['id'], $ids_for( nsol_get_field_groups( array( 'post_type' => 'page' ) ) ), true ) );

	$local = nsol_register_field_group(
		array(
			'key'      => 'group_nt6_local',
			'title'    => 'NSOLTEST6 Local',
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'nt6_local_type' ) ) ),
			'fields'   => array( array( 'key' => 'field_nt6_local_isbn', 'label' => 'Isbn', 'name' => 'nt6_isbn', 'type' => 'text' ) ),
		)
	);
	t6( 'a group registers from code', is_array( $local ) && 'local' === $local['source'] && 'group_nt6_local' === $local['key'], is_wp_error( $local ) ? $local->get_error_message() : '' );
	t6( 'a code group is listed and applies', in_array( 'group_nt6_local', array_column( nsol_get_field_groups(), 'key' ), true ) && 1 === count( nsol_get_field_groups( array( 'post_type' => 'nt6_local_type' ) ) ) );
	t6( 'a code group is not written to the database', null === ( new FieldGroupRepository() )->find_by_key( 'group_nt6_local' ) );
	t6( 'a code group defines a usable field', false !== nsol_get_field_object( 'nt6_isbn' ) );
	t6( 'an invalid group is rejected with an error', is_wp_error( nsol_register_field_group( array( 'title' => '' ) ) ) || is_wp_error( nsol_register_field_group( array( 'key' => 'bad key', 'title' => 'x', 'fields' => array() ) ) ) );
	Registry::reset();

	/* ============================ REST: reading ============================ */
	nsol_update_field( 'nt6_secret', 'hunter2', $page );
	nsol_update_field( 'nt6_owner', array( $editor ), $page );
	nsol_update_field( 'nt6_note', 'visible', $page );
	nsol_update_field( 'nt6_title', 'T', $page );
	$res = $rest( 'GET', "/values/post/$page" );
	$f   = (array) ( $res->get_data()['fields'] ?? array() );
	t6( 'REST read returns the fields of the groups that apply', 200 === $res->get_status() && 'visible' === ( $f['nt6_note'] ?? null ) && isset( $f['nt6_slides'] ) && 3 === count( $f['nt6_slides'] ), (string) $res->get_status() );
	t6( 'REST read never returns password fields', ! array_key_exists( 'nt6_secret', $f ) && false === strpos( wp_json_encode( $res->get_data() ), 'hunter2' ) );
	t6( 'REST read does not return fields of groups that do not apply', ! array_key_exists( 'nt6_bio', $f ) && ! array_key_exists( 'nt6_color', $f ) && ! array_key_exists( 'nt6_tagline', $f ) );
	$json = wp_json_encode( $res->get_data() );
	t6( 'REST read reduces WordPress objects to public properties', false === strpos( $json, 'user_email' ) && false === strpos( $json, 'user_pass' ) && false === strpos( $json, 'post_password' ) && false === strpos( $json, 'nsoltest6ed@example.invalid' ) );
	t6( 'REST read formats an image like the PHP API', $att === (int) ( $f['nt6_image']['ID'] ?? 0 ) );
	t6( 'a post object is returned as id, title and link', isset( $f['nt6_rel_obj'][0]['id'], $f['nt6_rel_obj'][0]['title'] ) && $other === $f['nt6_rel_obj'][0]['id'] );
	t6( 'a user object is returned as id and display name', isset( $f['nt6_owner']['id'], $f['nt6_owner']['display_name'] ) && $editor === $f['nt6_owner']['id'] );
	$res = $rest( 'GET', "/values/post/$page", null, array( 'format' => false ) );
	t6( 'format=false returns the stored values', $att === (int) ( ( (array) $res->get_data()['fields'] )['nt6_image'] ?? 0 ) );
	$res = $rest( 'GET', "/values/post/$page", null, array( 'fields' => 'nt6_note, nt6_title' ) );
	$keys = array_keys( (array) $res->get_data()['fields'] );
	sort( $keys );
	t6( 'fields= limits the response', array( 'nt6_note', 'nt6_title' ) === $keys, wp_json_encode( $keys ) );
	t6( 'a missing object is 404', 404 === $rest( 'GET', '/values/post/99999999' )->get_status() && 404 === $rest( 'GET', '/values/term/99999999' )->get_status() && 404 === $rest( 'GET', '/values/user/99999999' )->get_status() && 404 === $rest( 'GET', '/values/comment/99999999' )->get_status() );
	t6( 'a missing options page is 404', 404 === $rest( 'GET', '/values/option', null, array( 'page' => 'nt6-nope' ) )->get_status() );
	t6( 'ids must be positive integers', in_array( $rest( 'GET', '/values/post/0' )->get_status(), array( 404 ), true ) && in_array( $rest( 'GET', '/values/post/abc' )->get_status(), array( 404 ), true ) );

	/* ============================ REST: permission matrix ============================ */
	wp_set_current_user( 0 );
	t6( 'anonymous may read a published page', 200 === $rest( 'GET', "/values/post/$page" )->get_status() );
	t6( 'anonymous may not read a draft', $status_in( $rest( 'GET', "/values/post/$draft" ), array( 401, 403 ) ) );
	t6( 'anonymous may read a public term and an approved comment', 200 === $rest( 'GET', "/values/term/$term_id" )->get_status() && 200 === $rest( 'GET', "/values/comment/$comment_id" )->get_status() );
	t6( 'anonymous may not read a user', $status_in( $rest( 'GET', "/values/user/$editor" ), array( 401, 403 ) ) );
	t6( 'anonymous may not read options', 401 === $rest( 'GET', '/values/option', null, array( 'page' => 'nt6-site' ) )->get_status() );
	foreach ( array( "/values/post/$page" => array(), "/values/term/$term_id" => array(), "/values/comment/$comment_id" => array(), "/values/user/$editor" => array() ) as $route => $q ) {
		t6( "anonymous may not write $route", 401 === $rest( 'POST', $route, array( 'fields' => array( 'nt6_note' => 'hack' ) ) )->get_status() );
	}
	t6( 'anonymous may not write options', 401 === $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_tagline' => 'hack' ) ), array( 'page' => 'nt6-site' ) )->get_status() );
	t6( 'nothing was written by the anonymous attempts', 'visible' === nsol_get_field( 'nt6_note', $page ) && 'Site tagline' === nsol_get_option( 'nt6_tagline' ) && 'teal' === nsol_get_field( 'nt6_color', 'term_' . $term_id ) );

	wp_set_current_user( (int) $subscriber );
	t6( 'a subscriber may read a published page but not write it', 200 === $rest( 'GET', "/values/post/$page" )->get_status() && 403 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'hack' ) ) )->get_status() );
	t6( 'a subscriber may not touch another user', 403 === $rest( 'GET', "/values/user/$editor" )->get_status() && 403 === $rest( 'POST', "/values/user/$editor", array( 'fields' => array( 'nt6_bio' => 'hack' ) ) )->get_status() );
	t6( 'a subscriber may read and write their own user values', 200 === $rest( 'GET', "/values/user/$subscriber" )->get_status() && 200 === $rest( 'POST', "/values/user/$subscriber", array( 'fields' => array( 'nt6_bio' => 'mine' ) ) )->get_status() && 'mine' === get_user_meta( $subscriber, 'nt6_bio', true ) );
	t6( 'a subscriber may not write terms, comments or options', 403 === $rest( 'POST', "/values/term/$term_id", array( 'fields' => array( 'nt6_color' => 'x' ) ) )->get_status() && 403 === $rest( 'POST', "/values/comment/$comment_id", array( 'fields' => array( 'nt6_rating' => 1 ) ) )->get_status() && 403 === $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_tagline' => 'x' ) ), array( 'page' => 'nt6-site' ) )->get_status() );
	t6( 'a subscriber may not read options', 403 === $rest( 'GET', '/values/option', null, array( 'page' => 'nt6-site' ) )->get_status() );

	wp_set_current_user( (int) $editor );
	t6( 'an editor may write posts, terms and comments', 200 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'by editor' ) ) )->get_status() && 'by editor' === nsol_get_field( 'nt6_note', $page ) );
	t6( 'an editor may not manage options', 403 === $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_tagline' => 'x' ) ), array( 'page' => 'nt6-site' ) )->get_status() );
	t6( 'an editor may not edit another user', 403 === $rest( 'POST', "/values/user/$subscriber", array( 'fields' => array( 'nt6_bio' => 'x' ) ) )->get_status() );

	wp_set_current_user( $admin );
	t6( 'an admin may read and write everything', 200 === $rest( 'GET', "/values/user/$editor" )->get_status() && 200 === $rest( 'POST', "/values/user/$editor", array( 'fields' => array( 'nt6_bio' => 'by admin' ) ) )->get_status() && 'by admin' === get_user_meta( $editor, 'nt6_bio', true ) );
	t6( 'an admin may write terms and comments', 200 === $rest( 'POST', "/values/term/$term_id", array( 'fields' => array( 'nt6_color' => 'red' ) ) )->get_status() && 'red' === get_term_meta( $term_id, 'nt6_color', true ) && 200 === $rest( 'POST', "/values/comment/$comment_id", array( 'fields' => array( 'nt6_rating' => 5 ) ) )->get_status() && '5' === (string) get_comment_meta( $comment_id, 'nt6_rating', true ) );
	$res = $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_tagline' => 'Via REST' ) ), array( 'page' => 'nt6-site' ) );
	t6( 'an admin may write options', 200 === $res->get_status() && 'Via REST' === get_option( 'nsol_opt_nt6_tagline' ) && 'nt6-site' === ( $res->get_data()['object']['page'] ?? '' ), (string) $res->get_status() );
	t6( 'options read returns only that page\'s fields', array( 'nt6_tagline' ) === array_keys( (array) $rest( 'GET', '/values/option', null, array( 'page' => 'nt6-site' ) )->get_data()['fields'] ) );
	t6( 'an options write cannot set fields of other groups', 400 === $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_note' => 'x' ) ), array( 'page' => 'nt6-site' ) )->get_status() );

	$public = static fn( $v, $slug ) => 'nt6-site' === $slug ? true : $v;
	add_filter( 'nsol/rest_option_public', $public, 10, 2 );
	wp_set_current_user( 0 );
	t6( 'the public-options filter opens reading, never writing', 200 === $rest( 'GET', '/values/option', null, array( 'page' => 'nt6-site' ) )->get_status() && 401 === $rest( 'POST', '/values/option', array( 'fields' => array( 'nt6_tagline' => 'x' ) ), array( 'page' => 'nt6-site' ) )->get_status() );
	remove_filter( 'nsol/rest_option_public', $public, 10 );
	wp_set_current_user( $admin );

	$deny = static fn( $ok, $op, $subject ) => ( 'write' === $op && 'post' === $subject['type'] ) ? false : $ok;
	add_filter( 'nsol/rest_can', $deny, 10, 3 );
	t6( 'the nsol/rest_can filter can deny', 403 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'x' ) ) )->get_status() );
	remove_filter( 'nsol/rest_can', $deny, 10 );
	$hide = static fn( $v, $field ) => 'nt6_note' === $field['name'] ? false : $v;
	add_filter( 'nsol/rest_field_visible', $hide, 10, 2 );
	t6( 'the nsol/rest_field_visible filter hides a field from reads and writes', ! array_key_exists( 'nt6_note', (array) $rest( 'GET', "/values/post/$page" )->get_data()['fields'] ) && 400 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'x' ) ) )->get_status() );
	remove_filter( 'nsol/rest_field_visible', $hide, 10 );

	/* ============================ REST: writing ============================ */
	nsol_update_field( 'nt6_note', 'before', $page );
	$res = $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => '  after <b>x</b> ', 'nt6_title' => 'New title' ) ) );
	t6( 'REST write saves, sanitised, and returns the new values', 200 === $res->get_status() && 2 === count( $res->get_data()['saved'] ) && in_array( 'nt6_note', $res->get_data()['saved'], true ) && in_array( 'nt6_title', $res->get_data()['saved'], true ) && 'New title' === ( (array) $res->get_data()['fields'] )['nt6_title'], (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	t6( 'REST write sanitises like the edit screen', false === strpos( (string) get_post_meta( $page, 'nt6_note', true ), '<b>' ) );
	t6( 'REST write keeps the ACF reference meta', str_starts_with( (string) get_post_meta( $page, '_nt6_title', true ), 'field_' ) );
	t6( 'PUT and PATCH work like POST', 200 === $rest( 'PUT', "/values/post/$page", array( 'fields' => array( 'nt6_title' => 'put' ) ) )->get_status() && 200 === $rest( 'PATCH', "/values/post/$page", array( 'fields' => array( 'nt6_title' => 'patch' ) ) )->get_status() && 'patch' === nsol_get_field( 'nt6_title', $page ) );

	$res = $rest(
		'POST',
		"/values/post/$page",
		array(
			'fields' => array(
				'nt6_slides' => array(
					array( 'title' => 'S1', 'copy' => '<p>x</p><script>y</script>', 'buttons' => array( array( 'label' => 'B1' ) ) ),
					array( 'title' => 'S2', 'buttons' => array( array( 'label' => 'B2' ), array( 'label' => 'B3' ) ) ),
				),
				'nt6_sections' => array(
					array( 'acf_fc_layout' => 'text', 'body' => 'Hello' ),
					array( 'acf_fc_layout' => 'evil', 'body' => 'dropped' ),
					array( 'acf_fc_layout' => 'hero', 'heading' => 'Hero' ),
				),
				'nt6_group'   => array( 'city' => 'Rome' ),
				'nt6_rel'     => array( $other ),
				'nt6_image'   => $att,
			),
		)
	);
	t6( 'REST write accepts repeater, flexible, group, relationship and image values', 200 === $res->get_status(), (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	$rows = nsol_get_field( 'nt6_slides', $page );
	t6( 'repeater rows were stored with nested rows', 2 === count( $rows ) && 'S1' === $rows[0]['title'] && 'B3' === $rows[1]['buttons'][1]['label'] );
	t6( 'the stored layout is ACF compatible (names list and row keys)', array( 'text', 'hero' ) === get_post_meta( $page, 'nt6_sections', true ) && 'Hello' === get_post_meta( $page, 'nt6_sections_0_body', true ) && 'Hero' === get_post_meta( $page, 'nt6_sections_1_heading', true ) );
	t6( 'unknown layouts are dropped', 2 === count( nsol_get_field( 'nt6_sections', $page ) ) );
	t6( 'scripts in editor sub fields are not kept by the output', false === strpos( \Nsol\CustomFields\Api\Output::to_html( $rows[0]['copy'], 'wysiwyg' ), '<script' ) );
	t6( 'group, relationship and image were stored', 'Rome' === nsol_get_field( 'nt6_group', $page )['city'] && array( $other ) === nsol_get_field( 'nt6_rel', $page ) && $att === (int) nsol_get_field( 'nt6_image', $page, false ) );

	// All or nothing.
	nsol_update_field( 'nt6_note', 'keep me', $page );
	$res = $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'must not be saved', 'nt6_slides' => array( array( 'copy' => 'row without the required title' ) ) ) ) );
	$d   = $res->get_data();
	t6( 'one invalid value rejects the whole request with 422', 422 === $res->get_status() && 'nsol_invalid_values' === ( $d['code'] ?? '' ) && isset( $d['data']['errors']['nt6_slides'] ), (string) $res->get_status() . wp_json_encode( $d ) );
	t6( 'nothing was saved by a rejected request', 'keep me' === nsol_get_field( 'nt6_note', $page ) && 2 === count( nsol_get_field( 'nt6_slides', $page ) ) );
	t6( 'the error names the row', false !== strpos( (string) ( $d['data']['errors']['nt6_slides'] ?? '' ), 'row 1' ) );
	t6( 'a relationship over its maximum is rejected', 422 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_rel' => array( $other, $third, $page, $draft ) ) ) )->get_status() );

	$res = $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => 'x', 'nt6_bio' => 'wrong object type', 'nt6_nope' => 1 ) ) );
	t6( 'unknown fields are rejected by name, nothing saved', 400 === $res->get_status() && array( 'nt6_bio', 'nt6_nope' ) === ( $res->get_data()['data']['fields'] ?? null ) && 'keep me' === nsol_get_field( 'nt6_note', $page ) );
	t6( 'a password field cannot be written over REST', 400 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_secret' => 'new' ) ) )->get_status() && 'hunter2' === nsol_get_field( 'nt6_secret', $page ) );
	t6( 'an empty or missing fields object is a 400', in_array( $rest( 'POST', "/values/post/$page", array( 'fields' => array() ) )->get_status(), array( 400 ), true ) && in_array( $rest( 'POST', "/values/post/$page", array() )->get_status(), array( 400 ), true ) );
	t6( 'an oversized body is refused', 413 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_note' => str_repeat( 'x', 1048577 ) ) ) )->get_status() );

	$res = $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_mode' => 'a', 'nt6_why' => 'only when b' ) ) );
	t6( 'a field hidden by conditional logic is skipped and reported', 200 === $res->get_status() && array( 'nt6_why' ) === ( $res->get_data()['skipped'] ?? null ) && 'a' === nsol_get_field( 'nt6_mode', $page ) && null === nsol_get_field( 'nt6_why', $page ), wp_json_encode( $res->get_data() ) );
	$res = $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_mode' => 'b', 'nt6_why' => 'because' ) ) );
	t6( 'the same field is saved when its condition holds', 200 === $res->get_status() && 'because' === nsol_get_field( 'nt6_why', $page ) && empty( $res->get_data()['skipped'] ) );
	t6( 'an invalid select choice is rejected', 422 === $rest( 'POST', "/values/post/$page", array( 'fields' => array( 'nt6_mode' => 'zzz' ) ) )->get_status() );
	t6( 'comment number rules apply over REST', 422 === $rest( 'POST', "/values/comment/$comment_id", array( 'fields' => array( 'nt6_rating' => 99 ) ) )->get_status() && '5' === (string) get_comment_meta( $comment_id, 'nt6_rating', true ) );

	t6( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t6( 'smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	RowLoop::reset();
	wp_set_current_user( $admin );
	unset( $GLOBALS['post'] );

	foreach ( $made['comments'] as $cid ) {
		wp_delete_comment( (int) $cid, true );
	}
	foreach ( $made['terms'] as $tid ) {
		wp_delete_term( (int) $tid, 'category' );
	}
	foreach ( $made['attach'] as $aid ) {
		wp_delete_attachment( (int) $aid, true );
	}
	foreach ( $made['posts'] as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $made['groups'] as $gid ) {
		if ( $gid ) {
			$groups->delete( (int) $gid );
		}
	}
	foreach ( $made['defs'] as $did ) {
		$repo_opt->delete( (int) $did );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD, PostTypes::OPTIONS_PAGE ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST6' ) ) as $leftover ) {
		wp_delete_post( $leftover, true );
	}
	foreach ( $made['files'] as $f ) {
		if ( file_exists( $f ) ) {
			unlink( $f );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $made['users'] as $uid ) {
		if ( is_int( $uid ) ) {
			wp_delete_user( $uid );
		}
	}
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%nt6\\_%'" ); // phpcs:ignore WordPress.DB
	Cache::flush();
	Registry::reset();
}

global $wpdb;
$left = array(
	'posts'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST6%'" ), // phpcs:ignore WordPress.DB
	'options' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%nt6%'" ), // phpcs:ignore WordPress.DB
	'users'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest6%'" ), // phpcs:ignore WordPress.DB
	'meta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt6\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE 'nt6\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} WHERE meta_key LIKE 'nt6\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '%nt6\\_%'" ), // phpcs:ignore WordPress.DB
);
foreach ( $left as $what => $n ) {
	t6( "cleanup left no $what", 0 === $n, (string) $n );
}

$res = $GLOBALS['t6'];
echo sprintf( "Phase 6 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
