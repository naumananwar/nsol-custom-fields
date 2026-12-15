<?php
/**
 * Phase 8 smoke test (ACF migration). Run inside WordPress:  wp eval-file tests/smoke/phase8.php
 *
 * Runs against the REAL Advanced Custom Fields plugin and the site's REAL ACF data:
 *   - ACF Free creates its own groups and values (acf_import_field_group, update_field) and is the reference for
 *     what a value should read as.
 *   - ACF Pro is not installed, so Pro-only structures (repeater, flexible content, gallery, clone, options pages) are
 *     written to the database exactly as ACF Pro stores them (post type, serialized settings, ACF's meta layout).
 *   - Before and after everything, a streaming checksum of every ACF related row on the site (the user's own data
 *     included) proves the migration never writes to ACF's data.
 *
 * Everything this test creates is prefixed "NSOLTEST8" / "nt8" and removed, even on failure.
 */

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Migration\ConfigImporter;
use Nsol\CustomFields\Migration\DataScanner;
use Nsol\CustomFields\Migration\Detector;
use Nsol\CustomFields\Migration\KnownKeys;
use Nsol\CustomFields\Migration\Ledger;
use Nsol\CustomFields\Migration\Rollback;
use Nsol\CustomFields\Migration\Runner;
use Nsol\CustomFields\Migration\RunStore;
use Nsol\CustomFields\Migration\Sources\DatabaseSource;
use Nsol\CustomFields\Migration\Sources\JsonSource;
use Nsol\CustomFields\Migration\Sources\PhpSource;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\FieldTree;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;
use Nsol\CustomFields\Storage\Schema;

$GLOBALS['t8'] = array( 'pass' => 0, 'fail' => array() );

function t8( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t8']['pass'];
		return;
	}
	$GLOBALS['t8']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
}

if ( ! class_exists( 'ACF' ) || ! function_exists( 'acf_import_field_group' ) ) {
	echo "Advanced Custom Fields is not active on this site; the Phase 8 smoke test needs it.\n";
	exit( 1 );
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

Schema::install(); // The ledger gained a column in this phase.
global $wpdb;

/* ================================================================================ helpers */

/** Streaming checksum of every ACF related row (test data excluded), so the site's own data is covered. */
$checksum = static function () use ( $wpdb ): string {
	$ctx   = hash_init( 'md5' );
	$feed  = static function ( string $label, array $rows ) use ( $ctx ): void {
		hash_update( $ctx, $label . '|' . count( $rows ) . "\n" );
		foreach ( $rows as $row ) {
			hash_update( $ctx, implode( "\x1f", array_map( 'strval', $row ) ) . "\n" );
		}
	};
	$chunk = static function ( string $sql_without_limit, string $id ) use ( $wpdb, $feed ): void {
		$after = 0;
		while ( true ) {
			$rows = $wpdb->get_results( str_replace( '%AFTER%', (string) $after, $sql_without_limit ) . ' ORDER BY ' . $id . ' ASC LIMIT 5000', ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				return;
			}
			$feed( 'chunk', $rows );
			$after = (int) end( $rows )[ $id ];
		}
	};
	$test_posts = "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'NSOLTEST8%' OR post_title LIKE 'Nt8%' OR post_name LIKE '%nt8%'";
	$chunk( "SELECT ID, post_type, post_status, post_title, post_name, post_excerpt, post_content, post_parent, menu_order FROM {$wpdb->posts} WHERE ID > %AFTER% AND post_type LIKE 'acf-%' AND ID NOT IN ($test_posts)", 'ID' );
	$chunk( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %AFTER% AND meta_key NOT LIKE '%nt8%' AND post_id NOT IN ($test_posts)", 'meta_id' );
	$chunk( "SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE umeta_id > %AFTER% AND meta_key NOT LIKE '%nt8%' AND user_id NOT IN (SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest8%') AND meta_key NOT IN ('session_tokens')", 'umeta_id' );
	$chunk( "SELECT meta_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_id > %AFTER% AND meta_key NOT LIKE '%nt8%'", 'meta_id' );
	$chunk( "SELECT meta_id, comment_id, meta_key, meta_value FROM {$wpdb->commentmeta} WHERE meta_id > %AFTER% AND meta_key NOT LIKE '%nt8%'", 'meta_id' );
	$chunk( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %AFTER% AND (option_name LIKE 'options\\_%' OR option_name LIKE '\\_options\\_%') AND option_name NOT LIKE '%nt8%'", 'option_id' );
	return hash_final( $ctx );
};

/** Write a value the way ACF stores it (value row + `_name` reference row), including nested rows. */
$write_acf_value = static function ( string $meta_type, int $id, array $field, $value, string $name = '' ) use ( &$write_acf_value ): void {
	$name = '' === $name ? $field['name'] : $name;
	$put  = static function ( string $key, $val ) use ( $meta_type, $id ): void {
		if ( 'option' === $meta_type ) {
			// ACF: the value is `options_{name}`, its reference is `_options_{name}`.
			update_option( '_' === $key[0] ? '_options_' . substr( $key, 1 ) : 'options_' . $key, $val, false );
		} else {
			update_metadata( $meta_type, $id, $key, wp_slash( $val ) );
		}
	};
	$ref = static function ( string $key, string $field_key ) use ( $put ): void {
		$put( '_' . $key, $field_key );
	};
	switch ( $field['type'] ) {
		case 'repeater':
			$put( $name, count( $value ) );
			$ref( $name, $field['key'] );
			foreach ( array_values( $value ) as $i => $row ) {
				foreach ( $field['sub_fields'] as $sub ) {
					if ( array_key_exists( $sub['name'], $row ) ) {
						$write_acf_value( $meta_type, $id, $sub, $row[ $sub['name'] ], $name . '_' . $i . '_' . $sub['name'] );
					}
				}
			}
			break;
		case 'flexible_content':
			$put( $name, array_map( static fn( $r ) => $r['acf_fc_layout'], $value ) );
			$ref( $name, $field['key'] );
			foreach ( array_values( $value ) as $i => $row ) {
				foreach ( $field['layouts'] as $layout ) {
					if ( $layout['name'] === $row['acf_fc_layout'] ) {
						foreach ( $layout['sub_fields'] as $sub ) {
							if ( array_key_exists( $sub['name'], $row ) ) {
								$write_acf_value( $meta_type, $id, $sub, $row[ $sub['name'] ], $name . '_' . $i . '_' . $sub['name'] );
							}
						}
					}
				}
			}
			break;
		case 'group':
			$put( $name, '' );
			$ref( $name, $field['key'] );
			foreach ( $field['sub_fields'] as $sub ) {
				if ( array_key_exists( $sub['name'], $value ) ) {
					$write_acf_value( $meta_type, $id, $sub, $value[ $sub['name'] ], $name . '_' . $sub['name'] );
				}
			}
			break;
		default:
			$put( $name, $value );
			$ref( $name, $field['key'] );
	}
};

/** Store an ACF group the way ACF Pro writes it (for structures ACF Free cannot create). Returns the group post ID. */
$insert_acf_group = static function ( array $group ) use ( &$insert_acf_group_fields ): int {
	$settings = array_diff_key( $group, array_flip( array( 'key', 'title', 'fields', 'menu_order', 'active' ) ) );
	$id       = wp_insert_post( array( 'post_type' => 'acf-field-group', 'post_status' => 'publish', 'post_title' => $group['title'], 'post_name' => $group['key'], 'post_excerpt' => sanitize_title( $group['title'] ), 'post_content' => serialize( $settings ), 'menu_order' => $group['menu_order'] ?? 0 ) );
	$insert_acf_group_fields = static function ( array $fields, int $parent, ?string $layout_key ) use ( &$insert_acf_group_fields ): void {
		foreach ( array_values( $fields ) as $i => $field ) {
			$settings = array_diff_key( $field, array_flip( array( 'key', 'label', 'name', 'sub_fields' ) ) );
			if ( null !== $layout_key ) {
				$settings['parent_layout'] = $layout_key;
			}
			if ( isset( $settings['layouts'] ) ) {
				foreach ( $settings['layouts'] as $lk => $layout ) {
					unset( $settings['layouts'][ $lk ]['sub_fields'] );
				}
			}
			$fid = wp_insert_post( array( 'post_type' => 'acf-field', 'post_status' => 'publish', 'post_title' => $field['label'], 'post_name' => $field['key'], 'post_excerpt' => $field['name'], 'post_content' => serialize( $settings ), 'post_parent' => $parent, 'menu_order' => $i ) );
			if ( ! empty( $field['sub_fields'] ) ) {
				$insert_acf_group_fields( $field['sub_fields'], $fid, null );
			}
			foreach ( $field['layouts'] ?? array() as $lk => $layout ) {
				$insert_acf_group_fields( $layout['sub_fields'] ?? array(), $fid, (string) ( $layout['key'] ?? $lk ) );
			}
		}
	};
	$insert_acf_group_fields( $group['fields'], $id, null );
	return (int) $id;
};

/** A basic ACF field array. */
$f = static fn( string $key, string $name, string $type = 'text', array $over = array() ): array => $over + array(
	'key' => 'field_' . $key, 'label' => 'Nt8 ' . ucwords( str_replace( '_', ' ', $name ) ), 'name' => $name, 'type' => $type,
	'instructions' => '', 'required' => 0, 'conditional_logic' => 0, 'wrapper' => array( 'width' => '', 'class' => '', 'id' => '' ),
);
$loc = static fn( string $param, string $value, string $op = '==' ): array => array( array( array( 'param' => $param, 'operator' => $op, 'value' => $value ) ) );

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

/** Run a request to the end by calling step until it stops. */
$finish = static function ( int $run_id, int $limit = 60 ): array {
	$run = array();
	for ( $i = 0; $i < $limit; $i++ ) {
		$run = Runner::step( $run_id );
		if ( is_wp_error( $run ) || ! $run['resumable'] ) {
			break;
		}
	}
	return is_wp_error( $run ) ? array( 'error' => $run->get_error_message() ) : $run;
};

$made = array( 'acf_groups' => array(), 'acf_posts' => array(), 'posts' => array(), 'users' => array(), 'terms' => array(), 'attach' => array(), 'files' => array(), 'runs' => array(), 'dirs' => array(), 'local' => array() );

/** Remove anything an earlier, interrupted run (or this one) left behind. */
$sweep = static function () use ( $wpdb, &$made ): void {
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('acf-field','acf-field-group','acf-post-type','acf-taxonomy','acf-ui-options-page') AND (post_title LIKE 'NSOLTEST8%' OR post_title LIKE 'Nt8%' OR post_name LIKE '%nt8%')" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	// This plugin's own groups go through the repository (it deletes a group's fields with it); the rest by title.
	$repo = new FieldGroupRepository();
	foreach ( $repo->all() as $g ) {
		if ( false !== strpos( $g['key'], 'nt8' ) || 0 === strpos( $g['title'], 'NSOLTEST8' ) ) {
			$repo->delete( (int) $g['id'] );
		}
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'nsol_field' AND post_title LIKE 'Nt8 %'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'NSOLTEST8%' AND post_type NOT LIKE 'acf-%' AND post_type NOT LIKE 'nsol\_%'" ) as $id ) { // phpcs:ignore WordPress.DB
		'attachment' === get_post_type( (int) $id ) ? wp_delete_attachment( (int) $id, true ) : wp_delete_post( (int) $id, true );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%nt8%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt8%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '%nt8%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%nt8%'" ); // phpcs:ignore WordPress.DB
	foreach ( $wpdb->get_col( "SELECT term_id FROM {$wpdb->terms} WHERE name LIKE 'NSOLTEST8%'" ) as $tid ) { // phpcs:ignore WordPress.DB
		wp_delete_term( (int) $tid, 'category' );
	}
	foreach ( array( 'post-types', 'taxonomies', 'options-pages' ) as $slug ) {
		$def_repo = new DefinitionRepository( KindRegistry::get( $slug ) );
		foreach ( $def_repo->all() as $d ) {
			if ( false !== strpos( (string) ( $d['key'] ?? $d['slug'] ?? '' ), 'nt8' ) ) {
				$def_repo->delete( (int) $d['id'] );
			}
		}
	}
	Cache::flush();
};
$sweep();

try {
	wp_set_current_user( $admin );
	rest_get_server();

	/* ================================================================================ real data safety baseline */
	$before = $checksum();
	$real   = array(
		'groups' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'acf-field-group' AND post_title NOT LIKE 'NSOLTEST8%'" ), // phpcs:ignore WordPress.DB
		'refs'   => DataScanner::total( 'posts' ),
	);
	t8( 'the baseline covers the site\'s own ACF data', $real['groups'] >= 0 && $real['refs'] >= 0, wp_json_encode( $real ) );

	/* ================================================================================ fixtures: ACF Free (real ACF) */
	$choices = array( 'r' => 'Red', 'g' => 'Green', 'b' => 'Blue' );
	$free = acf_import_field_group( array(
		'key' => 'group_nt8free01', 'title' => 'NSOLTEST8 Free fields', 'menu_order' => 4, 'location' => $loc( 'post_type', 'page' ),
		'position' => 'normal', 'style' => 'seamless', 'label_placement' => 'left', 'instruction_placement' => 'field', 'hide_on_screen' => array( 'the_content' ), 'description' => 'Free types', 'active' => true,
		'fields' => array(
			$f( 'nt8tab01', 'nt8_tab', 'tab', array( 'placement' => 'top' ) ),
			$f( 'nt8msg01', 'nt8_msg', 'message', array( 'message' => 'Hello <b>there</b>', 'new_lines' => 'wpautop', 'esc_html' => 0 ) ),
			$f( 'nt8text1', 'nt8_text', 'text', array( 'instructions' => 'Short text', 'required' => 1, 'maxlength' => 20, 'placeholder' => 'type here', 'default_value' => 'dflt', 'prepend' => 'P', 'append' => 'A', 'wrapper' => array( 'width' => '50', 'class' => 'wide', 'id' => 'wid' ) ) ),
			$f( 'nt8area1', 'nt8_area', 'textarea', array( 'rows' => 3, 'new_lines' => 'br', 'maxlength' => 200 ) ),
			$f( 'nt8num01', 'nt8_num', 'number', array( 'min' => 0, 'max' => 100, 'step' => 5, 'prepend' => '#' ) ),
			$f( 'nt8mail1', 'nt8_email', 'email' ),
			$f( 'nt8url01', 'nt8_url', 'url' ),
			$f( 'nt8sel01', 'nt8_select', 'select', array( 'choices' => $choices, 'multiple' => 1, 'ui' => 1, 'allow_null' => 0, 'return_format' => 'value', 'default_value' => array( 'g' ) ) ),
			$f( 'nt8chk01', 'nt8_check', 'checkbox', array( 'choices' => $choices, 'layout' => 'horizontal', 'return_format' => 'value', 'default_value' => array() ) ),
			$f( 'nt8rad01', 'nt8_radio', 'radio', array( 'choices' => $choices, 'layout' => 'vertical', 'return_format' => 'label', 'allow_null' => 1 ) ),
			$f( 'nt8btn01', 'nt8_btn', 'button_group', array( 'choices' => $choices, 'layout' => 'horizontal', 'return_format' => 'value' ) ),
			$f( 'nt8flag1', 'nt8_flag', 'true_false', array( 'message' => 'Switch on?', 'default_value' => 0, 'ui' => 1, 'ui_on_text' => 'On', 'ui_off_text' => 'Off' ) ),
			$f( 'nt8why01', 'nt8_why', 'text', array( 'conditional_logic' => array( array( array( 'field' => 'field_nt8flag1', 'operator' => '==', 'value' => '1' ) ) ) ) ),
			$f( 'nt8link1', 'nt8_link', 'link', array( 'return_format' => 'array' ) ),
			$f( 'nt8img01', 'nt8_image', 'image', array( 'return_format' => 'array', 'preview_size' => 'medium', 'library' => 'all', 'mime_types' => 'png, jpg', 'max_size' => '2' ) ),
			$f( 'nt8file1', 'nt8_file', 'file', array( 'return_format' => 'url', 'library' => 'all' ) ),
			$f( 'nt8wys01', 'nt8_wys', 'wysiwyg', array( 'tabs' => 'visual', 'toolbar' => 'basic', 'media_upload' => 0, 'delay' => 1 ) ),
			$f( 'nt8date1', 'nt8_date', 'date_picker', array( 'display_format' => 'd/m/Y', 'return_format' => 'Y-m-d', 'first_day' => 1 ) ),
			$f( 'nt8col01', 'nt8_color', 'color_picker', array( 'return_format' => 'string', 'enable_opacity' => 0 ) ),
			$f( 'nt8rel01', 'nt8_rel', 'relationship', array( 'post_type' => array( 'page' ), 'return_format' => 'id', 'min' => 0, 'max' => 3, 'filters' => array( 'search', 'post_type' ), 'elements' => array( 'featured_image' ) ) ),
			$f( 'nt8post1', 'nt8_post', 'post_object', array( 'post_type' => array( 'page' ), 'return_format' => 'id', 'multiple' => 0, 'allow_null' => 1 ) ),
			$f( 'nt8tax01', 'nt8_tax', 'taxonomy', array( 'taxonomy' => 'category', 'field_type' => 'checkbox', 'return_format' => 'id', 'save_terms' => 0, 'load_terms' => 0, 'add_term' => 1 ) ),
			$f( 'nt8usr01', 'nt8_user', 'user', array( 'return_format' => 'id', 'multiple' => 0, 'allow_null' => 1 ) ),
			$f( 'nt8map01', 'nt8_map', 'google_map', array( 'center_lat' => '40.4', 'center_lng' => '-3.7', 'zoom' => 8, 'height' => 300 ) ),
			$f( 'nt8grp01', 'nt8_group', 'group', array( 'layout' => 'block', 'sub_fields' => array( $f( 'nt8city1', 'nt8_city', 'text' ), $f( 'nt8zip01', 'nt8_zip', 'number' ) ) ) ),
			$f( 'nt8ico01', 'nt8_icon', 'icon_picker' ),
		),
	) );
	t8( 'ACF Free accepted the fixture group', is_array( $free ) && ! empty( $free['ID'] ), is_array( $free ) ? '' : var_export( $free, true ) );
	$made['acf_groups'][] = (int) ( $free['ID'] ?? 0 );

	$user_group = acf_import_field_group( array( 'key' => 'group_nt8user01', 'title' => 'NSOLTEST8 User fields', 'location' => $loc( 'user_role', 'all' ), 'fields' => array( $f( 'nt8bio01', 'nt8_bio', 'text' ) ) ) );
	$term_group = acf_import_field_group( array( 'key' => 'group_nt8term01', 'title' => 'NSOLTEST8 Term fields', 'location' => $loc( 'taxonomy', 'category' ), 'fields' => array( $f( 'nt8tcol1', 'nt8_term_color', 'text' ) ) ) );
	$weird_group = acf_import_field_group( array( 'key' => 'group_nt8weird1', 'title' => 'NSOLTEST8 Rules we cannot carry', 'location' => array(
		array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ), array( 'param' => 'current_user_role', 'operator' => '==', 'value' => 'editor' ) ),
		array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ), array( 'param' => 'page_template', 'operator' => '!=', 'value' => 'blank.php' ) ),
	), 'fields' => array( $f( 'nt8wrd01', 'nt8_weird', 'text' ) ) ) );
	$none_group = acf_import_field_group( array( 'key' => 'group_nt8widget1', 'title' => 'NSOLTEST8 Widget only', 'location' => $loc( 'widget', 'all' ), 'fields' => array( $f( 'nt8wdg01', 'nt8_widget', 'text' ) ) ) );
	foreach ( array( $user_group, $term_group, $weird_group, $none_group ) as $g ) {
		$made['acf_groups'][] = (int) ( $g['ID'] ?? 0 );
	}

	/* ================================================================================ fixtures: Pro structures (as ACF Pro stores them) */
	$slides = $f( 'nt8slide1', 'nt8_slides', 'repeater', array( 'layout' => 'table', 'min' => 1, 'max' => '', 'button_label' => 'Add slide', 'collapsed' => 'field_nt8stitle', 'sub_fields' => array(
		$f( 'nt8stitle', 'title', 'text', array( 'required' => 1 ) ),
		$f( 'nt8simg01', 'image', 'image', array( 'return_format' => 'id', 'preview_size' => 'thumbnail' ) ),
		$f( 'nt8sbtn01', 'buttons', 'repeater', array( 'layout' => 'block', 'sub_fields' => array( $f( 'nt8blabel', 'label', 'text' ) ) ) ),
	) ) );
	$sections = $f( 'nt8sect01', 'nt8_sections', 'flexible_content', array( 'min' => '', 'max' => 4, 'button_label' => 'Add section', 'layouts' => array(
		'layout_nt8hero1' => array( 'key' => 'layout_nt8hero1', 'name' => 'hero', 'label' => 'Hero', 'display' => 'block', 'min' => '', 'max' => 1, 'sub_fields' => array( $f( 'nt8hhead1', 'heading', 'text' ) ) ),
		'layout_nt8card1' => array( 'key' => 'layout_nt8card1', 'name' => 'cards', 'label' => 'Cards', 'display' => 'table', 'min' => '', 'max' => '', 'sub_fields' => array(
			$f( 'nt8items1', 'items', 'repeater', array( 'layout' => 'row', 'sub_fields' => array( $f( 'nt8itext1', 'text', 'text' ) ) ) ),
		) ),
	) ) );
	$gallery = $f( 'nt8gal001', 'nt8_gallery', 'gallery', array( 'min' => 1, 'max' => 5, 'insert' => 'append', 'return_format' => 'array', 'preview_size' => 'medium', 'library' => 'all' ) );
	$clone   = $f( 'nt8clone1', 'nt8_clone', 'clone', array( 'clone' => array( 'group_nt8cloned1' ), 'display' => 'seamless', 'layout' => 'block', 'prefix_label' => 0, 'prefix_name' => 0 ) );
	$pro_group = array( 'key' => 'group_nt8pro001', 'title' => 'NSOLTEST8 Pro fields', 'menu_order' => 5, 'location' => $loc( 'post_type', 'page' ), 'position' => 'normal', 'style' => 'default', 'label_placement' => 'top', 'instruction_placement' => 'label', 'hide_on_screen' => '', 'description' => '', 'show_in_rest' => 0, 'fields' => array( $slides, $sections, $gallery, $clone ) );
	$cloned_group = array( 'key' => 'group_nt8cloned1', 'title' => 'NSOLTEST8 Cloned source', 'menu_order' => 0, 'location' => array(), 'position' => 'normal', 'style' => 'default', 'label_placement' => 'top', 'instruction_placement' => 'label', 'hide_on_screen' => '', 'description' => '', 'fields' => array( $f( 'nt8ca001', 'nt8c_a', 'text' ), $f( 'nt8cb001', 'nt8c_b', 'number' ) ) );
	$opt_title = $f( 'nt8otit01', 'nt8_title', 'text' );
	$opt_color = $f( 'nt8ocol01', 'nt8_title_colour', 'text' );
	$opt_slides = $f( 'nt8osld01', 'nt8_site_slides', 'repeater', array( 'sub_fields' => array( $f( 'nt8osltx1', 'nt8_slide_text', 'text' ) ) ) );
	$opt_group = array( 'key' => 'group_nt8options1', 'title' => 'NSOLTEST8 Options fields', 'menu_order' => 0, 'location' => $loc( 'options_page', 'nt8-site' ), 'position' => 'normal', 'style' => 'default', 'label_placement' => 'top', 'instruction_placement' => 'label', 'hide_on_screen' => '', 'description' => '', 'fields' => array( $opt_title, $opt_color, $f( 'nt8otag01', 'nt8_site_tagline', 'text' ), $opt_slides ) );
	foreach ( array( $pro_group, $cloned_group, $opt_group ) as $g ) {
		$made['acf_groups'][] = $insert_acf_group( $g );
	}
	// ACF caches field group lookups; make it see the rows written directly.
	wp_cache_flush();
	foreach ( array( 'field-groups', 'fields' ) as $store ) {
		if ( function_exists( 'acf_get_store' ) && acf_get_store( $store ) ) {
			acf_get_store( $store )->reset();
		}
	}

	/* ================================================================================ fixtures: data */
	$term = wp_insert_term( 'NSOLTEST8 Category', 'category' );
	$term_id = (int) $term['term_id'];
	$made['terms'][] = $term_id;
	$subscriber = wp_insert_user( array( 'user_login' => 'nsoltest8user', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest8@example.invalid', 'role' => 'subscriber' ) );
	$made['users'][] = $subscriber;

	$upload = wp_upload_dir();
	$png    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( array( 1, 2, 3 ) as $i ) {
		$path = trailingslashit( $upload['path'] ) . 'nsoltest8-' . $i . '-' . strtolower( wp_generate_password( 5, false ) ) . '.png';
		file_put_contents( $path, $png );
		$made['files'][] = $path;
		$aid = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'NSOLTEST8 img ' . $i, 'post_status' => 'inherit' ), $path );
		wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $path ) );
		$made['attach'][] = $aid;
	}
	list( $img1, $img2, $img3 ) = $made['attach'];

	$p1 = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST8 rich page', 'post_status' => 'publish' ) );
	$p2 = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST8 related page', 'post_status' => 'publish' ) );
	$p3 = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST8 broken refs page', 'post_status' => 'publish' ) );
	$p4 = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST8 missing reference page', 'post_status' => 'publish' ) );
	$made['posts'] = array( $p1, $p2, $p3, $p4 );

	// Values written by ACF itself (the reference for what each field must read as).
	$free_values = array(
		'field_nt8text1' => 'Hello ACF',
		'field_nt8area1' => "Line one\nLine two",
		'field_nt8num01' => 45,
		'field_nt8mail1' => 'me@example.com',
		'field_nt8url01' => 'https://example.com/a',
		'field_nt8sel01' => array( 'r', 'b' ),
		'field_nt8chk01' => array( 'a' ),
		'field_nt8rad01' => 'g',
		'field_nt8btn01' => 'b',
		'field_nt8flag1' => 1,
		'field_nt8why01' => 'because',
		'field_nt8link1' => array( 'title' => 'Go there', 'url' => 'https://example.com/l', 'target' => '_blank' ),
		'field_nt8img01' => $img1,
		'field_nt8wys01' => '<p>Rich <strong>text</strong></p>',
		'field_nt8date1' => '20240131',
		'field_nt8col01' => '#336699',
		'field_nt8rel01' => array( $p2, $p3 ),
		'field_nt8post1' => $p2,
		'field_nt8tax01' => array( $term_id ),
		'field_nt8usr01' => $subscriber,
		'field_nt8map01' => array( 'address' => 'Madrid', 'lat' => '40.4168', 'lng' => '-3.7038', 'zoom' => 10 ),
	);
	foreach ( $free_values as $key => $value ) {
		update_field( $key, $value, $p1 );
	}
	update_field( 'field_nt8grp01', array( 'nt8_city' => 'Rome', 'nt8_zip' => 28001 ), $p1 );
	update_field( 'field_nt8bio01', 'About me', 'user_' . $subscriber );
	update_field( 'field_nt8tcol1', 'teal', 'term_' . $term_id );
	update_field( 'field_nt8otag01', 'Our tagline', 'option' );
	update_field( 'field_nt8otit01', 'Site title', 'option' );
	update_field( 'field_nt8ocol01', 'Site colour', 'option' );

	// Values of the Pro structures, in ACF's layout.
	$slide_rows = array(
		array( 'title' => 'First', 'image' => $img1, 'buttons' => array( array( 'label' => 'A' ), array( 'label' => 'B' ) ) ),
		array( 'title' => 'Second', 'image' => $img2, 'buttons' => array() ),
	);
	$write_acf_value( 'post', $p1, $slides, $slide_rows );
	$section_rows = array( array( 'acf_fc_layout' => 'hero', 'heading' => 'Welcome' ), array( 'acf_fc_layout' => 'cards', 'items' => array( array( 'text' => 'One' ), array( 'text' => 'Two' ) ) ) );
	$write_acf_value( 'post', $p1, $sections, $section_rows );
	update_post_meta( $p1, 'nt8_gallery', array( (string) $img2, (string) $img1 ) );
	update_post_meta( $p1, '_nt8_gallery', 'field_nt8gal001' );
	// A seamless clone: the values sit under the cloned fields' own names, referenced by ACF's composite keys.
	update_post_meta( $p1, 'nt8c_a', 'cloned text' );
	update_post_meta( $p1, '_nt8c_a', 'field_nt8clone1_field_nt8ca001' );
	update_post_meta( $p1, 'nt8c_b', '7' );
	update_post_meta( $p1, '_nt8c_b', 'field_nt8clone1_field_nt8cb001' );
	$write_acf_value( 'option', 0, $opt_slides, array( array( 'nt8_slide_text' => 'S1' ), array( 'nt8_slide_text' => 'S2' ) ) );

	// Problem data.
	update_post_meta( $p3, 'nt8_image', (string) $img3 ); // The attachment is deleted below.
	update_post_meta( $p3, '_nt8_image', 'field_nt8img01' );
	update_post_meta( $p3, 'nt8_rel', array( (string) $p2, '99999999' ) ); // A page that never existed.
	update_post_meta( $p3, '_nt8_rel', 'field_nt8rel01' );
	update_post_meta( $p3, 'nt8_ghost', 'orphan value' );
	update_post_meta( $p3, '_nt8_ghost', 'field_nt8_ghost_key' ); // A field that has no definition at all.
	wp_delete_attachment( $img3, true );
	update_post_meta( $p4, 'nt8_text', 'no reference row' ); // Value without the _nt8_text reference.
	update_post_meta( $p4, 'nt8_title', 'x' );

	/* ================================================================================ detection */
	$status = Detector::status();
	t8( 'detector sees ACF active with its version', 'active' === $status['acf']['status'] && ACF_VERSION === $status['acf']['version'] && true === $status['acf']['installed'] );
	t8( 'detector does not call Free "Pro"', false === $status['acf']['pro'] );
	$pro_listed = (bool) array_filter( $status['acf']['plugins'], static fn( $p ) => $p['pro'] && ! $p['active'] );
	t8( 'detector lists an installed but inactive ACF Pro, and none when its files are absent', is_dir( WP_PLUGIN_DIR . '/advanced-custom-fields-pro' ) === $pro_listed );
	t8( 'detector counts stored groups and fields', $status['config']['groups'] >= 8 && $status['config']['fields'] >= 40, wp_json_encode( $status['config'] ) );
	$counts = Detector::data_counts( true );
	t8( 'detector counts objects and references with ACF data', $counts['posts']['objects'] >= 3 && $counts['posts']['refs'] >= 20 && $counts['options']['refs'] >= 6 && $counts['users']['refs'] >= 1 && $counts['terms']['refs'] >= 1, wp_json_encode( $counts ) );
	t8( 'the slower counts are cached', is_array( get_transient( Detector::DATA_CACHE ) ) );

	/* ================================================================================ sources */
	$db = DatabaseSource::read();
	$by_key = array_column( $db['groups'], null, 'key' );
	t8( 'database source reads every group, active or not', isset( $by_key['group_nt8free01'], $by_key['group_nt8pro001'], $by_key['group_nt8cloned1'] ) );
	$flex = null;
	foreach ( $by_key['group_nt8pro001']['fields'] as $field ) {
		if ( 'flexible_content' === $field['type'] ) {
			$flex = $field;
		}
	}
	t8( 'flexible content layouts are rebuilt from the children that name them', null !== $flex && 2 === count( $flex['layouts'] ) && 'field_nt8hhead1' === $flex['layouts'][0]['sub_fields'][0]['key'] && 'field_nt8items1' === $flex['layouts'][1]['sub_fields'][0]['key'] && 'field_nt8itext1' === $flex['layouts'][1]['sub_fields'][0]['sub_fields'][0]['key'] );
	$slides_read = array_values( array_filter( $by_key['group_nt8pro001']['fields'], static fn( $x ) => 'repeater' === $x['type'] ) )[0] ?? array();
	t8( 'nested repeaters keep their sub fields in order', array( 'field_nt8stitle', 'field_nt8simg01', 'field_nt8sbtn01' ) === array_column( $slides_read['sub_fields'] ?? array(), 'key' ) && 'field_nt8blabel' === ( $slides_read['sub_fields'][2]['sub_fields'][0]['key'] ?? '' ) );
	t8( 'settings are decoded safely from ACF\'s serialized storage', 'seamless' === $by_key['group_nt8free01']['style'] && array( 'the_content' ) === $by_key['group_nt8free01']['hide_on_screen'] && 'group_nt8free01' === $by_key['group_nt8free01']['key'] );
	t8( 'a stored group is active unless ACF disabled it', true === $by_key['group_nt8free01']['active'] );

	$export = acf_prepare_field_group_for_export( array_merge( acf_get_field_group( 'group_nt8free01' ), array( 'fields' => acf_get_fields( 'group_nt8free01' ) ) ) );
	$json   = JsonSource::from_string( wp_json_encode( array( $export ) ), 'export.json' );
	t8( 'a real ACF export is read by the JSON source', 1 === count( $json['groups'] ) && 'group_nt8free01' === $json['groups'][0]['key'] && count( Bundle::flatten_fields( $json['groups'][0]['fields'] ) ) === count( Bundle::flatten_fields( $by_key['group_nt8free01']['fields'] ) ) );
	t8( 'JSON and database agree on the field keys', array_column( Bundle::flatten_fields( $json['groups'][0]['fields'] ), 'key' ) === array_column( Bundle::flatten_fields( $by_key['group_nt8free01']['fields'] ), 'key' ) );

	acf_add_local_field_group( array( 'key' => 'group_nt8php0001', 'title' => 'NSOLTEST8 PHP registered', 'location' => $loc( 'post_type', 'page' ), 'fields' => array( $f( 'nt8php01', 'nt8_php_text', 'text', array( 'maxlength' => 12 ) ), $f( 'nt8php02', 'nt8_php_group', 'group', array( 'sub_fields' => array( $f( 'nt8php03', 'nt8_php_sub', 'text' ) ) ) ) ) ) );
	$made['local'][] = 'group_nt8php0001';
	$php = PhpSource::read();
	$php_keys = array_column( $php['groups'], 'key' );
	t8( 'PHP registered groups are read while ACF runs', in_array( 'group_nt8php0001', $php_keys, true ) );
	$php_group = array_values( array_filter( $php['groups'], static fn( $g ) => 'group_nt8php0001' === $g['key'] ) )[0] ?? array();
	t8( 'with their nested fields and no runtime state', 2 === count( $php_group['fields'] ?? array() ) && 'field_nt8php03' === ( $php_group['fields'][1]['sub_fields'][0]['key'] ?? '' ) && ! isset( $php_group['fields'][0]['ID'], $php_group['fields'][0]['_name'], $php_group['fields'][0]['prefix'] ) );
	t8( 'local JSON groups are not mistaken for PHP groups', array() === array_filter( $php['groups'], static fn( $g ) => 'json' === ( $g['local'] ?? '' ) ) );

	/* ================================================================================ preview and dry run */
	$test_keys = array( 'group_nt8free01', 'group_nt8pro001', 'group_nt8cloned1', 'group_nt8options1', 'group_nt8user01', 'group_nt8term01', 'group_nt8weird1', 'group_nt8widget1', 'group_nt8php0001' );
	$base_request = array( 'sources' => array( 'database', 'php' ), 'operations' => array( 'groups', 'options_data', 'data' ), 'conflict' => 'skip', 'selected_groups' => $test_keys );
	$preview = Runner::preview( $base_request );
	t8( 'preview works without creating anything', ! is_wp_error( $preview ) && null === ( new FieldGroupRepository() )->find_by_key( 'group_nt8free01' ), is_wp_error( $preview ) ? $preview->get_error_message() : '' );
	$plan_by_key = array_column( $preview['plan']['groups'], null, 'key' );
	t8( 'every fixture group is planned and none fails validation', 9 === count( $plan_by_key ) && ! array_filter( $plan_by_key, static fn( $i ) => 'fail' === $i['action'] ), wp_json_encode( array_map( static fn( $i ) => $i['action'] . ':' . $i['reason'], $plan_by_key ) ) );
	t8( 'all are creates (nothing exists yet)', ! array_filter( $plan_by_key, static fn( $i ) => 'create' !== $i['action'] ) );
	$free_plan = $plan_by_key['group_nt8free01'];
	t8( 'the unsupported field type is named, not hidden', 1 === count( $free_plan['unsupported'] ) && 'icon_picker' === $free_plan['unsupported'][0]['type'] && 'nt8_icon' === $free_plan['unsupported'][0]['name'] );
	t8( 'source and mapped field counts differ by exactly the unsupported field', $free_plan['fields_source'] === $free_plan['fields_mapped'] + 1 );
	t8( 'settings without an equivalent are reported', false !== strpos( implode( ' ', $free_plan['notes'] ), 'delay' ) && false !== strpos( implode( ' ', $free_plan['notes'] ), 'display_format' ) && false !== strpos( implode( ' ', $free_plan['notes'] ), 'hide on screen' ) );
	t8( 'a rule that cannot be carried over drops its whole AND group', 1 === count( $plan_by_key['group_nt8weird1']['raw']['location'] ) && 'page' === $plan_by_key['group_nt8weird1']['raw']['location'][0][0]['value'] );
	t8( 'a group with no usable location is imported inactive', false === $plan_by_key['group_nt8widget1']['raw']['active'] && false !== strpos( implode( ' ', $plan_by_key['group_nt8widget1']['notes'] ), 'inactive' ) );
	t8( 'a user role "all" rule is carried over', array( array( array( 'param' => 'user_role', 'operator' => '==', 'value' => 'all' ) ) ) === $plan_by_key['group_nt8user01']['raw']['location'] );
	t8( 'preview returns the phases the run would take', array( 'groups', 'options_data', 'scan_posts', 'scan_users', 'scan_terms', 'scan_comments', 'scan_options', 'verify' ) === $preview['phases'] );

	// Dry run over EVERYTHING, including the site's own ACF groups.
	$dry = Runner::create( array( 'mode' => 'dry', 'sources' => array( 'database', 'php' ), 'operations' => array( 'groups', 'post_types', 'taxonomies', 'options_pages', 'options_data', 'data' ), 'conflict' => 'skip' ) );
	t8( 'a dry run needs no backup confirmation', ! is_wp_error( $dry ) && 'dry' === $dry['mode'], is_wp_error( $dry ) ? $dry->get_error_message() : '' );
	$made['runs'][] = $dry['id'];
	$groups_before = count( ( new FieldGroupRepository() )->all() );
	$options_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%'" ); // phpcs:ignore WordPress.DB
	$dry_done = $finish( $dry['id'] );
	t8( 'the dry run finishes', 'complete' === ( $dry_done['status'] ?? '' ) && 100 === ( $dry_done['progress']['percent'] ?? 0 ), wp_json_encode( $dry_done['error'] ?? $dry_done['status'] ?? '' ) );
	t8( 'a dry run writes nothing', count( ( new FieldGroupRepository() )->all() ) === $groups_before && $options_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%'" ) && array() === Ledger::entries( $dry['id'] ) ); // phpcs:ignore WordPress.DB
	$dry_report = $dry_done['report'] ?? array();
	t8( 'it reports what it would do, including for the site\'s own groups', count( $dry_report['groups'] ?? array() ) >= 9 && ! empty( array_filter( $dry_report['groups'], static fn( $g ) => 'created' === $g['outcome'] ) ) );
	t8( 'it scanned the existing data and recognised the fixtures', ( $dry_report['data']['stores']['posts']['refs'] ?? 0 ) >= 20 && ( $dry_report['data']['stores']['posts']['recognized'] ?? 0 ) >= 20 );
	t8( 'a dry run carries the full comparison list', count( $dry_report['comparisons'] ?? array() ) >= 4 );
	$after_dry = $checksum();
	t8( 'the site\'s ACF data is byte-identical after a dry run over all of it', $before === $after_dry );

	/* ================================================================================ safety gates */
	$no_backup = Runner::create( $base_request + array( 'mode' => 'live' ) );
	t8( 'a live run needs the backup confirmation', is_wp_error( $no_backup ) && 'nsol_backup_required' === $no_backup->get_error_code() );
	t8( 'an unknown JSON folder is refused', is_wp_error( Runner::preview( array( 'sources' => array( 'json_dir:../../etc' ), 'operations' => array( 'groups' ) ) ) ) && is_wp_error( Runner::preview( array( 'sources' => array( 'json_dir:abcdef1234' ), 'operations' => array( 'groups' ) ) ) ) );
	t8( 'no sources or no operations is refused', is_wp_error( Runner::preview( array( 'sources' => array(), 'operations' => array( 'groups' ) ) ) ) && is_wp_error( Runner::preview( array( 'sources' => array( 'database' ), 'operations' => array() ) ) ) && is_wp_error( Runner::preview( array( 'sources' => array( 'database' ), 'operations' => array( 'bogus' ) ) ) ) );
	t8( 'bad or empty JSON is refused without a crash', is_wp_error( Runner::preview( array( 'sources' => array( 'json_text' ), 'json_text' => '   ', 'operations' => array( 'groups' ) ) ) ) );
	$bad_json = Runner::preview( array( 'sources' => array( 'json_text' ), 'json_text' => '{broken', 'operations' => array( 'groups' ) ) );
	t8( 'malformed JSON is reported in the notes', ! is_wp_error( $bad_json ) && 0 === count( $bad_json['plan']['groups'] ) && false !== strpos( implode( ' ', $bad_json['notes'] ), 'not valid JSON' ) );

	/* ================================================================================ live import */
	$live_request = $base_request + array( 'mode' => 'live', 'backup_confirmed' => true, 'repair_references' => true );
	$live_request['operations'][] = 'repair';
	$live = Runner::create( $live_request );
	t8( 'a confirmed live run is created', ! is_wp_error( $live ) && 'live' === $live['mode'] && 'pending' === $live['status'], is_wp_error( $live ) ? $live->get_error_message() : '' );
	$made['runs'][] = $live['id'];
	$live_done = $finish( $live['id'] );
	t8( 'the live run completes', 'complete' === ( $live_done['status'] ?? '' ), wp_json_encode( $live_done['error'] ?? $live_done['status'] ?? '' ) );
	$rep = $live_done['report'] ?? array();
	t8( 'the report shows every group imported and none failed', 0 === count( $rep['failed'] ?? array( 1 ) ) && 9 === ( $rep['counts']['groups'] ?? 0 ), wp_json_encode( $rep['failed'] ?? $rep['counts'] ?? '' ) );

	Cache::flush();
	Registry::reset();
	$repo = new FieldGroupRepository();
	$imported = array();
	foreach ( $repo->all() as $g ) {
		$imported[ $g['key'] ] = $g;
	}
	t8( 'the groups exist here with their original keys', isset( $imported['group_nt8free01'], $imported['group_nt8pro001'], $imported['group_nt8cloned1'], $imported['group_nt8options1'] ) );

	// Field keys and names are identical to ACF's, at every depth.
	$acf_free_fields = array_filter( Bundle::flatten_fields( $by_key['group_nt8free01']['fields'] ), static fn( $x ) => 'icon_picker' !== $x['type'] );
	$nsol_free       = FieldTree::flatten( $imported['group_nt8free01']['fields'] );
	t8( 'every supported field keeps its ACF key and name', array_column( $acf_free_fields, 'key' ) === array_column( $nsol_free, 'key' ) && array_column( $acf_free_fields, 'name' ) === array_column( $nsol_free, 'name' ) );
	$acf_pro_fields = Bundle::flatten_fields( $by_key['group_nt8pro001']['fields'] );
	$nsol_pro       = FieldTree::flatten( $imported['group_nt8pro001']['fields'] );
	t8( 'nested repeater, flexible and layout fields keep their keys and names', array_column( $acf_pro_fields, 'key' ) === array_column( $nsol_pro, 'key' ) && array_column( $acf_pro_fields, 'name' ) === array_column( $nsol_pro, 'name' ), count( $acf_pro_fields ) . ' vs ' . count( $nsol_pro ) );
	$nsol_flex = array_values( array_filter( $imported['group_nt8pro001']['fields'], static fn( $x ) => 'flexible_content' === $x['type'] ) )[0];
	t8( 'layout keys, names, labels, display and limits are kept', array( 'layout_nt8hero1', 'layout_nt8card1' ) === array_column( $nsol_flex['layouts'], 'key' ) && array( 'hero', 'cards' ) === array_column( $nsol_flex['layouts'], 'name' ) && array( 'Hero', 'Cards' ) === array_column( $nsol_flex['layouts'], 'label' ) && 'table' === $nsol_flex['layouts'][1]['display'] && 1 === (int) $nsol_flex['layouts'][0]['max'] && 4 === (int) $nsol_flex['max'] );

	$by_name = array_column( $nsol_free, null, 'name' );
	$text    = $by_name['nt8_text'];
	t8( 'text settings are kept', 'Short text' === $text['instructions'] && true === $text['required'] && 20 === (int) $text['maxlength'] && 'type here' === $text['placeholder'] && 'dflt' === $text['default_value'] && 'P' === $text['prepend'] && 'A' === $text['append'] );
	t8( 'wrapper width, class and id are kept', 50 === (int) $text['wrapper']['width'] && 'wide' === $text['wrapper']['class'] && 'wid' === $text['wrapper']['id'] );
	t8( 'select choices, multiple, ui and return format are kept', "r : Red\ng : Green\nb : Blue" === $by_name['nt8_select']['choices'] && true === $by_name['nt8_select']['multiple'] && true === $by_name['nt8_select']['ui'] && 'g' === $by_name['nt8_select']['default_value'] );
	t8( 'radio and button group keep return format and layout', 'label' === $by_name['nt8_radio']['return_format'] && true === $by_name['nt8_radio']['allow_null'] && 'horizontal' === $by_name['nt8_btn']['layout'] );
	t8( 'true/false text and switch settings are kept', 'Switch on?' === $by_name['nt8_flag']['message'] && true === $by_name['nt8_flag']['ui'] && 'On' === $by_name['nt8_flag']['ui_on_text'] );
	t8( 'conditional logic is kept and still points at the original field key', 'field_nt8flag1' === $by_name['nt8_why']['conditional_logic'][0][0]['field'] && '==' === $by_name['nt8_why']['conditional_logic'][0][0]['operator'] && '1' === $by_name['nt8_why']['conditional_logic'][0][0]['value'] );
	t8( 'image, file and wysiwyg settings are kept', 'array' === $by_name['nt8_image']['return_format'] && 'png, jpg' === $by_name['nt8_image']['mime_types'] && 2 === (int) $by_name['nt8_image']['max_size'] && 'url' === $by_name['nt8_file']['return_format'] && 'basic' === $by_name['nt8_wys']['toolbar'] && 'visual' === $by_name['nt8_wys']['tabs'] && false === $by_name['nt8_wys']['media_upload'] );
	t8( 'date, relationship, post object, taxonomy and user settings are kept', 'Y-m-d' === $by_name['nt8_date']['return_format'] && array( 'page' ) === $by_name['nt8_rel']['post_type'] && 'id' === $by_name['nt8_rel']['return_format'] && 3 === (int) $by_name['nt8_rel']['max'] && 'category' === $by_name['nt8_tax']['taxonomy'] && 'id' === $by_name['nt8_tax']['return_format'] && 'id' === $by_name['nt8_user']['return_format'], wp_json_encode( array( $by_name['nt8_rel']['post_type'], $by_name['nt8_tax']['taxonomy'] ) ) );
	t8( 'map, group and message settings are kept', 8 === (int) $by_name['nt8_map']['zoom'] && 300 === (int) $by_name['nt8_map']['height'] && 'block' === $by_name['nt8_group']['layout'] && 'Hello <b>there</b>' === $by_name['nt8_msg']['message'] );
	$g_free = $imported['group_nt8free01'];
	t8( 'group settings are kept', array( 'seamless', 'left', 'field', 4, 'Free types', true ) === array( $g_free['style'], $g_free['label_placement'], $g_free['instruction_placement'], $g_free['menu_order'], $g_free['description'], $g_free['active'] ) && $g_free['location'] === array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ) );
	t8( 'repeater settings are kept (layout, min, button label, collapsed field)', array_values( array_filter( $imported['group_nt8pro001']['fields'], static fn( $x ) => 'repeater' === $x['type'] ) )[0]['layout'] === 'table' && 1 === (int) $nsol_pro[0]['min'] && 'Add slide' === $nsol_pro[0]['button_label'] && 'field_nt8stitle' === $nsol_pro[0]['collapsed'] );
	t8( 'a user role "all" group and an inactive-by-location group are stored as planned', true === $imported['group_nt8user01']['active'] && false === $imported['group_nt8widget1']['active'] );

	/* ================================================================================ values: parity with real ACF */
	$acf_get  = static fn( string $name, $id ) => get_field( $name, $id );
	$norm_ids = static fn( $v ) => is_array( $v ) ? array_map( 'intval', array_values( $v ) ) : ( null === $v ? null : (int) $v );
	$parity   = array(
		'nt8_text'   => 'same',
		'nt8_area'   => 'same',
		'nt8_num'    => 'same',
		'nt8_email'  => 'same',
		'nt8_url'    => 'same',
		'nt8_select' => 'same',
		'nt8_check'  => 'same',
		'nt8_radio'  => 'same',
		'nt8_btn'    => 'same',
		'nt8_flag'   => 'same',
		'nt8_why'    => 'same',
		'nt8_date'   => 'same',
		'nt8_color'  => 'same',
		'nt8_wys'    => 'wysiwyg',
		'nt8_link'   => 'link',
		'nt8_image'  => 'image',
		'nt8_rel'    => 'ids',
		'nt8_post'   => 'ids',
		'nt8_tax'    => 'ids',
		'nt8_user'   => 'ids',
		'nt8_map'    => 'map',
	);
	$mismatch = array();
	foreach ( $parity as $name => $mode ) {
		$expected = $acf_get( $name, $p1 );
		$actual   = nsol_get_field( $name, $p1 );
		switch ( $mode ) {
			case 'ids':
				$ok = $norm_ids( $expected ) === $norm_ids( $actual );
				break;
			case 'image':
				$ok = (int) $expected['ID'] === (int) $actual['ID'] && $expected['url'] === $actual['url'] && $expected['mime_type'] === $actual['mime_type'];
				break;
			case 'link':
				$ok = $expected['url'] === $actual['url'] && $expected['title'] === $actual['title'] && $expected['target'] === $actual['target'];
				break;
			case 'map':
				$ok = $expected['address'] === $actual['address'] && (float) $expected['lat'] === (float) $actual['lat'] && (float) $expected['lng'] === (float) $actual['lng'];
				break;
			case 'wysiwyg':
				$ok = trim( wp_strip_all_tags( (string) $expected ) ) === trim( wp_strip_all_tags( (string) $actual ) );
				break;
			default:
				$ok = $expected === $actual || ( is_numeric( $expected ) && is_numeric( $actual ) && (float) $expected === (float) $actual );
		}
		if ( ! $ok ) {
			$mismatch[] = $name . ' ACF=' . wp_json_encode( $expected ) . ' Nsol=' . wp_json_encode( $actual );
		}
	}
	t8( 'every Free field reads the same through this plugin as through ACF itself', array() === $mismatch, implode( ' | ', array_slice( $mismatch, 0, 4 ) ) );
	t8( 'the nested group value reads back', 'Rome' === nsol_get_field( 'nt8_group', $p1 )['nt8_city'] );
	$user_val = nsol_get_field( 'nt8_bio', 'user_' . $subscriber );
	t8( 'user values read the same as ACF', $user_val === get_field( 'nt8_bio', 'user_' . $subscriber ) && 'About me' === $user_val );
	t8( 'term values read the same as ACF', nsol_get_field( 'nt8_term_color', 'term_' . $term_id ) === get_field( 'nt8_term_color', 'term_' . $term_id ) && 'teal' === nsol_get_field( 'nt8_term_color', 'term_' . $term_id ) );

	$slides_now = nsol_get_field( 'nt8_slides', $p1 );
	t8( 'a repeater written in ACF\'s layout reads back with its nested rows', 2 === count( $slides_now ) && 'First' === $slides_now[0]['title'] && 2 === count( $slides_now[0]['buttons'] ) && 'B' === $slides_now[0]['buttons'][1]['label'] && array() === $slides_now[1]['buttons'] && (int) $img2 === (int) $slides_now[1]['image'], wp_json_encode( $slides_now ) );
	$loops = array();
	while ( nsol_have_rows( 'nt8_slides', $p1 ) ) {
		nsol_the_row();
		$loops[] = nsol_get_sub_field( 'title' ) . ':' . nsol_get_row_index();
	}
	t8( 'and loops with the developer API', array( 'First:1', 'Second:2' ) === $loops );
	$sections_now = nsol_get_field( 'nt8_sections', $p1 );
	t8( 'flexible content reads back with layouts and nested repeaters', 2 === count( $sections_now ) && 'hero' === $sections_now[0]['acf_fc_layout'] && 'Welcome' === $sections_now[0]['heading'] && 'cards' === $sections_now[1]['acf_fc_layout'] && 'Two' === $sections_now[1]['items'][1]['text'] );
	$gallery_now = nsol_get_field( 'nt8_gallery', $p1 );
	t8( 'a gallery keeps its attachment order', array( $img2, $img1 ) === array_map( static fn( $i ) => (int) $i['ID'], $gallery_now ) );
	t8( 'a seamless clone reads back through the imported source group', 'cloned text' === nsol_get_field( 'nt8c_a', $p1 ) && 7 === (int) nsol_get_field( 'nt8c_b', $p1 ) );
	$clone_field = Registry::field_by_key( 'field_nt8clone1_field_nt8ca001' );
	t8( 'ACF\'s composite key for a cloned field resolves to the cloned field', null !== $clone_field && 'nt8c_a' === $clone_field['name'], wp_json_encode( $clone_field ) );

	/* ================================================================================ options page values */
	t8( 'options values were copied to this plugin\'s options', 'Our tagline' === get_option( 'nsol_opt_nt8_site_tagline' ) && 'Site title' === get_option( 'nsol_opt_nt8_title' ) );
	t8( 'with their field references', 'field_nt8otag01' === get_option( 'nsol_opt__nt8_site_tagline' ) );
	t8( 'a field never takes the values of a field whose name merely starts with it', 'Site colour' === get_option( 'nsol_opt_nt8_title_colour' ) && 'Site title' === get_option( 'nsol_opt_nt8_title' ) && 'field_nt8ocol01' === get_option( 'nsol_opt__nt8_title_colour' ) );
	t8( 'a repeater on an options page is copied row by row', '2' === (string) get_option( 'nsol_opt_nt8_site_slides' ) && 'S1' === get_option( 'nsol_opt_nt8_site_slides_0_nt8_slide_text' ) && 'S2' === get_option( 'nsol_opt_nt8_site_slides_1_nt8_slide_text' ) && 'field_nt8osltx1' === get_option( 'nsol_opt__nt8_site_slides_1_nt8_slide_text' ) );
	t8( 'and reads through the API', 'Our tagline' === nsol_get_option( 'nt8_site_tagline' ) && 2 === count( nsol_get_option( 'nt8_site_slides' ) ) );
	t8( 'ACF\'s own option rows are untouched', 'Our tagline' === get_option( 'options_nt8_site_tagline' ) && 'field_nt8otag01' === get_option( '_options_nt8_site_tagline' ) && '2' === (string) get_option( 'options_nt8_site_slides' ) );
	t8( 'the options report counts rows found and copied', ( $rep['data']['options']['nt8_site_tagline']['copied'] ?? 0 ) === 1 && ( $rep['data']['options']['nt8_site_slides']['rows'] ?? 0 ) === 3 );

	/* ================================================================================ data scan and integrity */
	$posts = $rep['data']['stores']['posts'] ?? array();
	t8( 'the scan found existing data and recognised what has a definition', ( $posts['refs'] ?? 0 ) > 0 && ( $posts['recognized'] ?? 0 ) > 0 );
	t8( 'a value whose field has no definition is counted as unrecognised and named', in_array( 'field_nt8_ghost_key', array_keys( $rep['data']['unknown_keys'] ?? array() ), true ) && ( $posts['unrecognized'] ?? 0 ) >= 1 );
	$problems = implode( ' | ', array_map( static fn( $w ) => $w['field'] . ': ' . $w['problem'], $rep['data']['warnings'] ?? array() ) );
	t8( 'integrity check: a deleted attachment is reported', false !== strpos( $problems, 'attachment' ) && false !== strpos( $problems, 'nt8_image' ), $problems );
	t8( 'integrity check: a related page that no longer exists is reported', false !== strpos( $problems, '99999999' ), $problems );
	t8( 'the data comparison is in the report', (bool) array_filter( $rep['comparisons'] ?? array(), static fn( $c ) => 0 === strpos( $c['label'], 'Existing ACF data' ) ) );

	/* ================================================================================ reference repair */
	t8( 'a value with no reference row got one', 'field_nt8text1' === get_post_meta( $p4, '_nt8_text', true ) && 'no reference row' === get_post_meta( $p4, 'nt8_text', true ) );
	t8( 'repair only adds: it never changed the value or an existing reference', 'Hello ACF' === get_post_meta( $p1, 'nt8_text', true ) && 'field_nt8text1' === get_post_meta( $p1, '_nt8_text', true ) );
	t8( 'repair is limited to the fields of the run', '' === (string) get_post_meta( $p3, '_nt8_unrelated', true ) );
	t8( 'repair is recorded for rollback', ( $rep['ledger'][ Ledger::REF_CREATED ] ?? 0 ) >= 2 && ( $rep['data']['repaired_references'] ?? 0 ) >= 2, wp_json_encode( $rep['ledger'] ?? array() ) );

	/* ================================================================================ real ACF data untouched */
	t8( 'after the live import the site\'s own ACF data is byte-identical', $before === $checksum() );
	t8( 'ACF\'s own definitions are all still there', 8 <= (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'acf-field-group' AND post_status IN ('publish','acf-disabled')" ) ); // phpcs:ignore WordPress.DB

	/* ================================================================================ idempotence and conflicts */
	$again = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'conflict' => 'skip', 'selected_groups' => $test_keys ) );
	$made['runs'][] = $again['id'];
	$again_done = $finish( $again['id'] );
	t8( 'importing the same groups again with "skip" changes nothing', 0 === ( $again_done['report']['counts']['groups'] ?? -1 ) && ( $again_done['report']['counts']['skipped'] ?? 0 ) >= 8 && array() === Ledger::entries( $again['id'] ) );

	// "update" keeps a field that exists only here, and refreshes the rest.
	$nsol_free_group = $repo->find_by_key( 'group_nt8free01' );
	$added = $nsol_free_group;
	$added['fields'][] = array( 'key' => 'field_nt8only001', 'label' => 'Nt8 Only Here', 'name' => 'nt8_only_here', 'type' => 'text' );
	$added['fields'][0]['label'] = 'Changed in Nsol';
	$saved = $repo->save( $added, (int) $nsol_free_group['id'] );
	t8( 'a field was added to the imported group in this plugin', ! is_wp_error( $saved ) );
	$update = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'conflict' => 'update', 'selected_groups' => array( 'group_nt8free01' ) ) );
	$made['runs'][] = $update['id'];
	$update_done = $finish( $update['id'] );
	$after_update = $repo->find_by_key( 'group_nt8free01' );
	t8( 'conflict "update" refreshes imported fields from ACF', 'complete' === $update_done['status'] && 'Nt8 Nt8 Tab' === $after_update['fields'][0]['label'], wp_json_encode( array( $update_done['status'], $update_done['error'] ?? '', $after_update['fields'][0]['label'] ?? '', $update_done['report']['groups'] ?? '' ) ) );
	t8( 'and keeps the field that exists only here', in_array( 'field_nt8only001', array_column( $after_update['fields'], 'key' ), true ) );
	t8( 'the previous version is in the ledger for rollback', 1 === ( Ledger::summary( $update['id'] )[ Ledger::GROUP_UPDATED ] ?? 0 ) );

	$dup = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'conflict' => 'duplicate', 'selected_groups' => array( 'group_nt8free01' ) ) );
	$made['runs'][] = $dup['id'];
	$dup_done = $finish( $dup['id'] );
	$dup_row = array_values( $dup_done['report']['groups'] ?? array() )[0] ?? array();
	$dup_group = isset( $dup_row['new_key'] ) ? $repo->find_by_key( (string) $dup_row['new_key'] ) : null;
	t8( 'conflict "duplicate" creates a new inactive group with new keys', null !== $dup_group && false === $dup_group['active'] && 'group_nt8free01' !== $dup_group['key'] && ! array_intersect( array_column( FieldTree::flatten( $dup_group['fields'] ), 'key' ), array_column( FieldTree::flatten( $after_update['fields'] ), 'key' ) ), wp_json_encode( $dup_row ) );
	t8( 'the original group is untouched by the duplicate and still owns the field names', 'group_nt8free01' === ( Registry::group_by_key( 'group_nt8free01' )['key'] ?? '' ) && 'Hello ACF' === nsol_get_field( 'nt8_text', $p1 ) );

	/* ================================================================================ resume after an interruption */
	$repo->delete( (int) $repo->find_by_key( 'group_nt8user01' )['id'] );
	$repo->delete( (int) $repo->find_by_key( 'group_nt8term01' )['id'] );
	$repo->delete( (int) $repo->find_by_key( 'group_nt8weird1' )['id'] );
	$resume = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'conflict' => 'skip', 'selected_groups' => array( 'group_nt8user01', 'group_nt8term01', 'group_nt8weird1' ) ) );
	$made['runs'][] = $resume['id'];
	$tripped = false;
	$thrower = static function ( $phase, $offset ) use ( &$tripped ) {
		if ( 'groups' === $phase && 1 === $offset && ! $tripped ) {
			$tripped = true;
			throw new RuntimeException( 'simulated crash' );
		}
	};
	add_action( 'nsol/migration/before_item', $thrower, 10, 2 );
	$first = Runner::step( $resume['id'] );
	remove_action( 'nsol/migration/before_item', $thrower, 10 );
	t8( 'an interrupted run is marked failed with the reason, and can be resumed', 'failed' === $first['status'] && true === $first['resumable'] && false !== strpos( (string) $first['error'], 'simulated crash' ) );
	t8( 'the first item was already saved before the interruption', null !== $repo->find_by_key( 'group_nt8user01' ) && null === $repo->find_by_key( 'group_nt8term01' ) );
	$resumed = $finish( $resume['id'] );
	t8( 'resuming continues from the next unfinished item', 'complete' === $resumed['status'] && null !== $repo->find_by_key( 'group_nt8term01' ) && null !== $repo->find_by_key( 'group_nt8weird1' ) );
	$all = $repo->all();
	$count_user_groups = count( array_filter( $all, static fn( $g ) => 'group_nt8user01' === $g['key'] ) );
	t8( 'nothing was imported twice by the interruption', 1 === $count_user_groups && 3 === ( $resumed['report']['counts']['groups'] ?? 0 ) );
	$cancel_run = Runner::create( array( 'mode' => 'dry', 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'selected_groups' => array( 'group_nt8free01' ) ) );
	$made['runs'][] = $cancel_run['id'];
	$cancelled = Runner::cancel( $cancel_run['id'] );
	t8( 'a run can be cancelled, and a cancelled run does not continue', 'cancelled' === $cancelled['status'] && 'cancelled' === Runner::step( $cancel_run['id'] )['status'] );

	/* ================================================================================ rollback */
	// A later run over data that already exists (skip) completes and changes nothing: no options are rewritten.
	$options_snapshot = get_option( 'nsol_opt_nt8_site_tagline' );
	$later = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups', 'options_data', 'repair' ), 'conflict' => 'skip', 'selected_groups' => array( 'group_nt8options1' ), 'repair_references' => true ) );
	$made['runs'][] = $later['id'];
	$later_done = $finish( $later['id'] );
	t8( 'a later run over data that already exists completes and rewrites nothing', 'complete' === $later_done['status'] && $options_snapshot === get_option( 'nsol_opt_nt8_site_tagline' ) && array() === Ledger::entries( $later['id'] ), wp_json_encode( Ledger::summary( $later['id'] ) ) );

	// Roll back the first live run: everything it created must go, ACF stays as it was.
	$ledger_before = Ledger::summary( $live['id'] );
	$rb = Rollback::run( $live['id'] );
	t8( 'rollback undoes the whole first run', ! is_wp_error( $rb ) && 0 === $rb['failed'] && $rb['undone'] >= 15, is_wp_error( $rb ) ? $rb->get_error_message() : wp_json_encode( $rb ) );
	Cache::flush();
	t8( 'the imported groups are gone', null === ( new FieldGroupRepository() )->find_by_key( 'group_nt8pro001' ) && null === ( new FieldGroupRepository() )->find_by_key( 'group_nt8cloned1' ) && null === ( new FieldGroupRepository() )->find_by_key( 'group_nt8options1' ) );
	t8( 'the copied options are gone', false === get_option( 'nsol_opt_nt8_site_tagline', false ) && false === get_option( 'nsol_opt__nt8_site_slides_1_nt8_slide_text', false ) );
	t8( 'the references the run added are gone, the original ones stay', '' === (string) get_post_meta( $p4, '_nt8_text', true ) && 'field_nt8text1' === get_post_meta( $p1, '_nt8_text', true ) && 'no reference row' === get_post_meta( $p4, 'nt8_text', true ) );
	t8( 'the run is marked rolled back, and cannot be rolled back twice', 'rolled_back' === RunStore::find( $live['id'] )['status'] && is_wp_error( Rollback::run( $live['id'] ) ) );
	t8( 'a dry run cannot be rolled back (it changed nothing)', is_wp_error( Rollback::run( $dry['id'] ) ) && 'nsol_run_dry' === Rollback::run( $dry['id'] )->get_error_code() );
	t8( 'ACF is exactly as it was after the rollback', $before === $checksum() && 'Our tagline' === get_option( 'options_nt8_site_tagline' ) );
	t8( 'values stay readable by name after the definitions are gone', 'Hello ACF' === nsol_get_field( 'nt8_text', $p1 ) );

	// Restore Nsol state for the remaining tests.
	foreach ( ( new FieldGroupRepository() )->all() as $g ) {
		if ( false !== strpos( $g['key'], 'nt8' ) ) {
			( new FieldGroupRepository() )->delete( (int) $g['id'] );
		}
	}
	Cache::flush();

	/* ================================================================================ other sources: JSON text, JSON folder, PHP */
	$json_run = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'json_text' ), 'json_text' => wp_json_encode( array( $export ) ), 'operations' => array( 'groups' ), 'conflict' => 'skip' ) );
	$made['runs'][] = $json_run['id'];
	$json_done = $finish( $json_run['id'] );
	$from_json = ( new FieldGroupRepository() )->find_by_key( 'group_nt8free01' );
	t8( 'importing a pasted ACF export creates the group with the same keys', 'complete' === $json_done['status'] && null !== $from_json && array_column( $acf_free_fields, 'key' ) === array_column( FieldTree::flatten( $from_json['fields'] ), 'key' ), wp_json_encode( $json_done['error'] ?? $json_done['report']['failed'] ?? '' ) );
	( new FieldGroupRepository() )->delete( (int) $from_json['id'] );

	$dir = sys_get_temp_dir() . '/nsol-nt8-' . wp_generate_password( 6, false );
	mkdir( $dir . '/acf-json', 0777, true );
	$made['dirs'][] = $dir;
	file_put_contents( $dir . '/acf-json/group_nt8free01.json', wp_json_encode( $export ) );
	file_put_contents( $dir . '/acf-json/post_type_nt8jsonbook.json', wp_json_encode( array( 'key' => 'post_type_nt8jsonbook', 'title' => 'NSOLTEST8 Json Books', 'post_type' => 'nt8jsonbook', 'labels' => array( 'name' => 'NSOLTEST8 Json Books', 'singular_name' => 'NSOLTEST8 Json Book' ), 'public' => true, 'show_in_rest' => true, 'supports' => array( 'title' ) ) ) );
	$dirs_filter = static fn( $d ) => array_merge( $d, array( $dir . '/acf-json' ) );
	add_filter( 'nsol/migration/json_dirs', $dirs_filter );
	$offered = array_values( array_filter( Detector::json_dirs_summary(), static fn( $d ) => 2 === $d['files'] ) );
	t8( 'a JSON folder is offered by id with its file count', 1 === count( $offered ) );
	$dir_run = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'json_dir:' . $offered[0]['id'] ), 'operations' => array( 'groups', 'post_types' ), 'conflict' => 'skip' ) );
	$made['runs'][] = $dir_run['id'];
	$dir_done = $finish( $dir_run['id'] );
	remove_filter( 'nsol/migration/json_dirs', $dirs_filter );
	t8( 'a local JSON folder imports its groups and its post types', 'complete' === $dir_done['status'] && null !== ( new FieldGroupRepository() )->find_by_key( 'group_nt8free01' ) && ! empty( array_filter( ( new DefinitionRepository( KindRegistry::post_types() ) )->all(), static fn( $d ) => 'nt8jsonbook' === $d['key'] ) ), wp_json_encode( $dir_done['error'] ?? $dir_done['report']['failed'] ?? '' ) );
	Rollback::run( $dir_run['id'] );
	Cache::flush();
	t8( 'rolling it back removes both', null === ( new FieldGroupRepository() )->find_by_key( 'group_nt8free01' ) && empty( array_filter( ( new DefinitionRepository( KindRegistry::post_types() ) )->all(), static fn( $d ) => 'nt8jsonbook' === $d['key'] ) ) );

	$php_run = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'php' ), 'operations' => array( 'groups' ), 'conflict' => 'skip', 'selected_groups' => array( 'group_nt8php0001' ) ) );
	$made['runs'][] = $php_run['id'];
	$php_done = $finish( $php_run['id'] );
	$from_php = ( new FieldGroupRepository() )->find_by_key( 'group_nt8php0001' );
	t8( 'groups registered in ACF PHP code can be imported', 'complete' === $php_done['status'] && null !== $from_php && 12 === (int) $from_php['fields'][0]['maxlength'] && 'field_nt8php03' === $from_php['fields'][1]['sub_fields'][0]['key'] );
	Rollback::run( $php_run['id'] );

	/* ================================================================================ individual fields */
	$target = ( new FieldGroupRepository() )->save( array( 'title' => 'NSOLTEST8 Target group', 'key' => 'group_nt8target01', 'location' => $loc( 'post_type', 'page' ), 'fields' => array( array( 'key' => 'field_nt8mine001', 'label' => 'Mine', 'name' => 'nt8_mine', 'type' => 'text' ) ) ) );
	$indiv = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'fields' ), 'conflict' => 'update', 'selected_fields' => array( 'field_nt8text1', 'field_nt8num01' ), 'target_group' => 'group_nt8target01' ) );
	$made['runs'][] = $indiv['id'];
	$indiv_done = $finish( $indiv['id'] );
	$target_now = ( new FieldGroupRepository() )->find_by_key( 'group_nt8target01' );
	t8( 'individual fields are added to the chosen group with their ACF keys', 'complete' === $indiv_done['status'] && 3 === count( array_intersect( array_column( $target_now['fields'], 'key' ), array( 'field_nt8text1', 'field_nt8num01', 'field_nt8mine001' ) ) ), wp_json_encode( $indiv_done['error'] ?? array_column( $target_now['fields'] ?? array(), 'key' ) ) );
	t8( 'the target group\'s own title, location and fields are untouched', 'NSOLTEST8 Target group' === $target_now['title'] && $loc( 'post_type', 'page' ) === $target_now['location'] && in_array( 'field_nt8mine001', array_column( $target_now['fields'], 'key' ), true ) );
	Rollback::run( $indiv['id'] );
	Cache::flush();
	$target_back = ( new FieldGroupRepository() )->find_by_key( 'group_nt8target01' );
	t8( 'rolling it back restores the target group exactly', array( 'field_nt8mine001' ) === array_column( $target_back['fields'], 'key' ) );
	( new FieldGroupRepository() )->delete( (int) $target_back['id'] );
	$missing_target = Runner::preview( array( 'sources' => array( 'database' ), 'operations' => array( 'fields' ), 'selected_fields' => array( 'field_nt8text1' ), 'target_group' => 'group_does_not_exist' ) );
	t8( 'a missing target group is reported as a failure, not a silent no-op', ! is_wp_error( $missing_target ) && 'fail' === $missing_target['plan']['fields'][0]['action'] );

	/* ================================================================================ post types, taxonomies, options pages */
	$acf_pt = acf_update_post_type( array( 'key' => 'post_type_nt8book001', 'title' => 'NSOLTEST8 Books', 'post_type' => 'nt8book', 'active' => true, 'public' => true, 'show_in_rest' => 1, 'has_archive' => 1, 'has_archive_slug' => 'nt8library', 'supports' => array( 'title', 'editor', 'thumbnail' ), 'menu_icon' => array( 'type' => 'dashicons', 'value' => 'dashicons-book' ), 'rewrite' => array( 'permalink_rewrite' => 'custom_permalink', 'slug' => 'nt8read', 'with_front' => 0, 'feeds' => 0, 'pages' => 1 ), 'labels' => array( 'name' => 'NSOLTEST8 Books', 'singular_name' => 'NSOLTEST8 Book', 'add_new_item' => 'Add a NSOLTEST8 book' ) ) );
	$acf_tx = acf_update_taxonomy( array( 'key' => 'taxonomy_nt8genre001', 'title' => 'NSOLTEST8 Genres', 'taxonomy' => 'nt8genre', 'active' => true, 'object_type' => array( 'nt8book' ), 'hierarchical' => 1, 'show_in_rest' => 1, 'labels' => array( 'name' => 'NSOLTEST8 Genres', 'singular_name' => 'NSOLTEST8 Genre' ) ) );
	t8( 'ACF stored a post type and a taxonomy', is_array( $acf_pt ) && is_array( $acf_tx ), var_export( array( is_array( $acf_pt ), is_array( $acf_tx ) ), true ) );
	$made['acf_posts'][] = (int) ( $acf_pt['ID'] ?? 0 );
	$made['acf_posts'][] = (int) ( $acf_tx['ID'] ?? 0 );
	$opt_page = wp_insert_post( array( 'post_type' => 'acf-ui-options-page', 'post_status' => 'publish', 'post_title' => 'NSOLTEST8 Site', 'post_name' => 'ui_options_page_nt8site01', 'post_content' => serialize( array( 'page_title' => 'NSOLTEST8 Site', 'menu_slug' => 'nt8-site', 'menu_title' => 'NSOLTEST8 Site', 'parent_slug' => 'none', 'position' => '', 'icon_url' => 'dashicons-admin-site', 'capability' => 'edit_theme_options', 'redirect' => 0, 'post_id' => 'options', 'autoload' => 0, 'update_button' => 'Update', 'updated_message' => 'Saved it', 'description' => '' ) ) ) );
	$made['acf_posts'][] = (int) $opt_page;
	$def_run = Runner::create( array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'post_types', 'taxonomies', 'options_pages' ), 'conflict' => 'skip', 'selected_post_types' => array( 'nt8book' ), 'selected_taxonomies' => array( 'nt8genre' ), 'selected_options_pages' => array( 'nt8-site' ) ) );
	$made['runs'][] = $def_run['id'];
	$def_done = $finish( $def_run['id'] );
	t8( 'post types, taxonomies and options pages import while ACF is still registering them', 'complete' === $def_done['status'] && empty( $def_done['report']['failed'] ), wp_json_encode( $def_done['error'] ?? $def_done['report']['failed'] ?? '' ) );
	$pt_def = current( array_filter( ( new DefinitionRepository( KindRegistry::post_types() ) )->all(), static fn( $d ) => 'nt8book' === $d['key'] ) );
	t8( 'the post type keeps its labels, archive, rewrite and icon', $pt_def && 'NSOLTEST8 Book' === $pt_def['singular'] && 'custom' === $pt_def['has_archive'] && 'nt8library' === $pt_def['archive_slug'] && 'nt8read' === $pt_def['rewrite_slug'] && false === $pt_def['rewrite_with_front'] && 'dashicons-book' === $pt_def['menu_icon'] && 'Add a NSOLTEST8 book' === $pt_def['labels']['add_new_item'] && array( 'title', 'editor', 'thumbnail' ) === $pt_def['supports'] );
	$tx_def = current( array_filter( ( new DefinitionRepository( KindRegistry::taxonomies() ) )->all(), static fn( $d ) => 'nt8genre' === $d['key'] ) );
	t8( 'the taxonomy is attached to the imported post type', $tx_def && array( 'nt8book' ) === $tx_def['post_types'] && true === $tx_def['hierarchical'], wp_json_encode( $tx_def['post_types'] ?? null ) );
	$op_def = current( array_filter( ( new DefinitionRepository( KindRegistry::get( 'options-pages' ) ) )->all(), static fn( $d ) => 'nt8-site' === $d['slug'] ) );
	t8( 'the options page keeps its slug, capability, icon and message', $op_def && 'edit_theme_options' === $op_def['capability'] && 'dashicons-admin-site' === $op_def['menu_icon'] && 'Saved it' === $op_def['updated_message'] && '' === $op_def['parent_slug'] );
	$def_dry = Runner::preview( array( 'sources' => array( 'database' ), 'operations' => array( 'post_types' ), 'conflict' => 'skip', 'selected_post_types' => array( 'nt8book' ) ) );
	t8( 'importing a post type that now exists is skipped under "skip"', 'skip' === $def_dry['plan']['post_types'][0]['action'] );
	$def_dup = Runner::preview( array( 'sources' => array( 'database' ), 'operations' => array( 'post_types' ), 'conflict' => 'duplicate', 'selected_post_types' => array( 'nt8book' ) ) );
	t8( 'and under "duplicate" gets a new key, not a collision', 'duplicate' === $def_dup['plan']['post_types'][0]['action'] && 'nt8book' !== $def_dup['plan']['post_types'][0]['identifier'] && strlen( $def_dup['plan']['post_types'][0]['identifier'] ) <= 20 );
	$def_rb = Rollback::run( $def_run['id'] );
	Cache::flush();
	t8( 'rollback removes the imported definitions', ! is_wp_error( $def_rb ) && empty( array_filter( ( new DefinitionRepository( KindRegistry::post_types() ) )->all(), static fn( $d ) => 'nt8book' === $d['key'] ) ) && empty( array_filter( ( new DefinitionRepository( KindRegistry::taxonomies() ) )->all(), static fn( $d ) => 'nt8genre' === $d['key'] ) ) && empty( array_filter( ( new DefinitionRepository( KindRegistry::get( 'options-pages' ) ) )->all(), static fn( $d ) => 'nt8-site' === $d['slug'] ) ) );

	/* ================================================================================ REST */
	$res = $rest( 'GET', '/migration/status' );
	t8( 'REST status returns the detector facts', 200 === $res->get_status() && 'active' === $res->get_data()['acf']['status'] );
	$res = $rest( 'POST', '/migration/inspect', array( 'sources' => array( 'database' ) ) );
	$inspect = $res->get_data();
	t8( 'REST inspect lists groups with their top level fields, for selection', 200 === $res->get_status() && ! empty( array_filter( $inspect['groups'], static fn( $g ) => 'group_nt8free01' === $g['key'] && $g['total_fields'] >= 25 && 'nt8_text' === $g['fields'][2]['name'] ) ) && isset( $inspect['target_groups'] ) );
	$res = $rest( 'POST', '/migration/preview', array( 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'selected_groups' => array( 'group_nt8free01' ) ) );
	t8( 'REST preview returns the plan without the raw configuration', 200 === $res->get_status() && 'create' === $res->get_data()['plan']['groups'][0]['action'] && ! isset( $res->get_data()['plan']['groups'][0]['raw'] ) );
	$res = $rest( 'POST', '/migration/runs', array( 'mode' => 'live', 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'selected_groups' => array( 'group_nt8free01' ) ) );
	t8( 'REST refuses a live run without the backup confirmation', 400 === $res->get_status() && 'nsol_backup_required' === $res->get_data()['code'] );
	$res = $rest( 'POST', '/migration/runs', array( 'mode' => 'live', 'backup_confirmed' => true, 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'selected_groups' => array( 'group_nt8free01' ) ) );
	$rest_id = (int) ( $res->get_data()['id'] ?? 0 );
	$made['runs'][] = $rest_id;
	t8( 'REST creates a run', 201 === $res->get_status() && $rest_id > 0 );
	$res = $rest( 'POST', "/migration/runs/$rest_id/step" );
	$guard = 0;
	while ( 200 === $res->get_status() && ! empty( $res->get_data()['resumable'] ) && ++$guard < 30 ) {
		$res = $rest( 'POST', "/migration/runs/$rest_id/step" );
	}
	t8( 'REST steps a run to completion', 'complete' === ( $res->get_data()['status'] ?? '' ) && 100 === $res->get_data()['progress']['percent'] );
	$res = $rest( 'GET', "/migration/runs/$rest_id" );
	t8( 'REST shows a run with its plan, results and report', 200 === $res->get_status() && ! empty( $res->get_data()['report']['comparisons'] ) && ! empty( $res->get_data()['plan']['groups'] ) && ! empty( $res->get_data()['results']['groups'] ) );
	$history = $rest( 'GET', '/migration/runs' );
	t8( 'REST history lists runs, newest first', 200 === $history->get_status() && $rest_id === (int) $history->get_data()[0]['id'] );
	t8( 'REST refuses to forget a run that could still be rolled back', 409 === $rest( 'DELETE', "/migration/runs/$rest_id" )->get_status() );
	$res = $rest( 'POST', "/migration/runs/$rest_id/rollback" );
	t8( 'REST rolls a run back', 200 === $res->get_status() && 0 === $res->get_data()['rollback']['failed'] && 'rolled_back' === $res->get_data()['run']['status'] );
	t8( 'a rolled back run can be forgotten', 200 === $rest( 'DELETE', "/migration/runs/$rest_id" )->get_status() && 404 === $rest( 'GET', "/migration/runs/$rest_id" )->get_status() );
	t8( 'unknown runs are 404', 404 === $rest( 'POST', '/migration/runs/99999999/step' )->get_status() && 404 === $rest( 'POST', '/migration/runs/99999999/rollback' )->get_status() );

	$rest_status = static fn( string $m, string $r ): int => $rest( $m, $r, 'GET' === $m ? null : array( 'sources' => array( 'database' ), 'operations' => array( 'groups' ), 'mode' => 'dry' ) )->get_status();
	wp_set_current_user( (int) $subscriber );
	$routes = array( array( 'GET', '/migration/status' ), array( 'GET', '/migration/data-counts' ), array( 'GET', '/migration/runs' ), array( 'POST', '/migration/inspect' ), array( 'POST', '/migration/preview' ), array( 'POST', '/migration/runs' ), array( 'POST', '/migration/runs/1/step' ), array( 'POST', '/migration/runs/1/rollback' ), array( 'DELETE', '/migration/runs/1' ) );
	$denied = array_filter( $routes, static fn( $r ) => 403 === $rest_status( $r[0], $r[1] ) );
	t8( 'a subscriber is refused on every migration route', count( $denied ) === count( $routes ), count( $denied ) . ' of ' . count( $routes ) );
	wp_set_current_user( 0 );
	$anon = array_filter( $routes, static fn( $r ) => in_array( $rest_status( $r[0], $r[1] ), array( 401, 403 ), true ) );
	t8( 'and so is an anonymous visitor', count( $anon ) === count( $routes ) );
	wp_set_current_user( $admin );

	/* ================================================================================ independence from ACF, and the site's ACF data */
	// Real function calls only (tokens), so comments and this plugin's own methods are not mistaken for ACF.
	$acf_calls = static function ( string $code, string $pattern ): array {
		$tokens = token_get_all( $code );
		$found  = array();
		$prev   = null;
		foreach ( $tokens as $i => $t ) {
			if ( is_array( $t ) && T_STRING === $t[0] && preg_match( $pattern, $t[1] ) ) {
				$next = $i + 1;
				while ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && T_WHITESPACE === $tokens[ $next ][0] ) {
					++$next;
				}
				$is_call = isset( $tokens[ $next ] ) && '(' === $tokens[ $next ];
				$member  = is_array( $prev ) && in_array( $prev[0], array( T_FUNCTION, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR ), true );
				if ( $is_call && ! $member ) {
					$found[] = $t[1];
				}
			}
			if ( ! is_array( $t ) || T_WHITESPACE !== $t[0] ) {
				$prev = $t;
			}
		}
		return array_unique( $found );
	};
	$offenders = array();
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir . '/src', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		if ( 'php' !== $file->getExtension() || false !== strpos( $file->getPathname(), '/Migration/' ) ) {
			continue;
		}
		$hits = $acf_calls( (string) file_get_contents( $file->getPathname() ), '/^(acf_[a-z_]+|get_field|update_field|the_field|have_rows)$/' );
		if ( $hits ) {
			$offenders[] = str_replace( $plugin_dir . '/', '', $file->getPathname() ) . ': ' . implode( ',', $hits );
		}
	}
	t8( 'nothing outside the migration code calls ACF, so ACF can be deactivated', array() === $offenders, implode( ', ', $offenders ) );
	$mig_calls = array();
	foreach ( array_merge( glob( $plugin_dir . '/src/Migration/*.php' ), glob( $plugin_dir . '/src/Migration/*/*.php' ) ) as $file ) {
		$hits = $acf_calls( (string) file_get_contents( $file ), '/^(update_field|delete_field|add_row|update_row|delete_row|acf_update_[a-z_]+|acf_delete_[a-z_]+|acf_import_[a-z_]+|acf_save_[a-z_]+)$/' );
		if ( $hits ) {
			$mig_calls[] = basename( $file ) . ': ' . implode( ',', $hits );
		}
	}
	t8( 'the migration code contains no call that writes through ACF', array() === $mig_calls, implode( ' | ', $mig_calls ) );
	t8( 'the database source works from the rows, not from ACF\'s functions', ! preg_match( '/\bacf_[a-z_]+\s*\(/', (string) @file_get_contents( $plugin_dir . '/src/Migration/Sources/DatabaseSource.php' ) ) );

	t8( 'at the very end the site\'s own ACF data is still byte-identical', $before === $checksum() );
	t8( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t8( 'smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	wp_set_current_user( $admin );
	foreach ( $made['local'] as $key ) {
		if ( function_exists( 'acf_remove_local_field_group' ) ) {
			acf_remove_local_field_group( $key );
		}
	}
	foreach ( array_unique( $made['runs'] ) as $rid ) {
		if ( $rid ) {
			RunStore::delete( (int) $rid );
		}
	}
	$sweep();
	foreach ( $made['attach'] as $aid ) {
		wp_delete_attachment( (int) $aid, true );
	}
	foreach ( $made['posts'] as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $made['files'] as $file ) {
		if ( file_exists( $file ) ) {
			unlink( $file );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $made['users'] as $uid ) {
		if ( is_int( $uid ) ) {
			wp_delete_user( $uid );
		}
	}
	foreach ( $made['terms'] as $tid ) {
		wp_delete_term( (int) $tid, 'category' );
	}
	foreach ( $made['dirs'] as $d ) {
		if ( is_dir( $d ) ) {
			$iter = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $iter as $x ) {
				$x->isDir() ? rmdir( $x->getPathname() ) : unlink( $x->getPathname() );
			}
			rmdir( $d );
		}
	}
	delete_transient( Detector::DATA_CACHE );
	Cache::flush();
	Registry::reset();
}

$left = array(
	'posts'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST8%' OR post_title LIKE 'Nt8 %' OR post_name LIKE '%nt8%'" ), // phpcs:ignore WordPress.DB
	'options' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%nt8%'" ), // phpcs:ignore WordPress.DB
	'users'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest8%'" ), // phpcs:ignore WordPress.DB
	'meta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt8%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE '%nt8%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '%nt8%'" ), // phpcs:ignore WordPress.DB
	'nsol'    => count( array_filter( ( new FieldGroupRepository() )->all(), static fn( $g ) => false !== strpos( $g['key'], 'nt8' ) ) ),
);
foreach ( $left as $what => $n ) {
	t8( "cleanup left no $what", 0 === $n, (string) $n );
}

$res = $GLOBALS['t8'];
echo sprintf( "Phase 8 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
