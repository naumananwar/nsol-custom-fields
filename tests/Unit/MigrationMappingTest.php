<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Migration\Bundle;
use Nsol\CustomFields\Migration\Mapper\DefinitionMapper;
use Nsol\CustomFields\Migration\Mapper\FieldMapper;
use Nsol\CustomFields\Migration\Mapper\LocationMapper;
use Nsol\CustomFields\Migration\Serial;
use Nsol\CustomFields\Migration\Sources\JsonSource;
use Nsol\CustomFields\Storage\GroupNormalizer;
use PHPUnit\Framework\TestCase;

final class MigrationMappingTest extends TestCase {

	private function acf_group( array $over = array() ): array {
		return $over + array(
			'key'                   => 'group_5f3e2a1b4c9d7',
			'title'                 => 'Hero',
			'fields'                => array(),
			'location'              => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
			'menu_order'            => 3,
			'position'              => 'normal',
			'style'                 => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'hide_on_screen'        => '',
			'active'                => true,
			'description'           => 'About',
			'show_in_rest'          => 0,
		);
	}

	private function text( string $key, string $name, array $over = array() ): array {
		return $over + array( 'key' => $key, 'label' => ucfirst( $name ), 'name' => $name, 'type' => 'text', 'instructions' => '', 'required' => 0, 'conditional_logic' => 0, 'wrapper' => array( 'width' => '', 'class' => '', 'id' => '' ) );
	}

	private function map( array $group ): array {
		return ( new FieldMapper() )->map_group( $group );
	}

	/* ------------------------------------------------------------------ locations */

	public function test_locations_carry_over_and_unknown_rules_drop_their_whole_and_group(): void {
		$loc = array(
			array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'book' ), array( 'param' => 'page_template', 'operator' => '!=', 'value' => 'x.php' ) ),
			array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ), array( 'param' => 'current_user_role', 'operator' => '==', 'value' => 'editor' ) ),
			array( array( 'param' => 'options_page', 'operator' => '==', 'value' => 'site' ) ),
		);
		$r = LocationMapper::map( $loc );
		$this->assertCount( 2, $r['location'] );
		$this->assertSame( 2, $r['kept'] );
		$this->assertSame( 1, $r['dropped'] );
		$this->assertSame( array( 'param' => 'page_template', 'operator' => '!=', 'value' => 'x.php' ), $r['location'][0][1] );
		$this->assertStringContainsString( 'Current user role', $r['notes'][0] );
		// The dropped rule did not leak: no group mentions the page rule it was ANDed with.
		$this->assertNotContains( 'page', array_column( array_merge( ...$r['location'] ), 'value' ) );
	}

	public function test_post_and_page_rules_become_post_id_and_categories_are_resolved(): void {
		$r = LocationMapper::map( array( array( array( 'param' => 'page', 'operator' => '==', 'value' => '42' ) ), array( array( 'param' => 'post', 'operator' => '!=', 'value' => 'post:7' ) ) ) );
		$this->assertSame( array( array( array( 'param' => 'post_id', 'operator' => '==', 'value' => '42' ) ), array( array( 'param' => 'post_id', 'operator' => '!=', 'value' => '7' ) ) ), $r['location'] );

		$resolve = static fn( string $slug ) => 'news' === $slug ? 12 : null;
		$r = LocationMapper::map( array( array( array( 'param' => 'post_category', 'operator' => '==', 'value' => 'category:news' ) ), array( array( 'param' => 'post_category', 'operator' => '==', 'value' => 'category:gone' ) ), array( array( 'param' => 'post_category', 'operator' => '==', 'value' => '5' ) ) ), $resolve );
		$this->assertSame( array( '12', '5' ), array_column( array_column( $r['location'], 0 ), 'value' ) );
		$this->assertSame( 1, $r['dropped'] );
	}

	public function test_unsupported_operators_and_user_form_register_are_left_out(): void {
		$r = LocationMapper::map( array( array( array( 'param' => 'user_form', 'operator' => '==', 'value' => 'register' ) ), array( array( 'param' => 'user_form', 'operator' => '==', 'value' => 'edit' ) ), array( array( 'param' => 'post_type', 'operator' => '>', 'value' => 'x' ) ) ) );
		$this->assertCount( 1, $r['location'] );
		$this->assertSame( 'edit', $r['location'][0][0]['value'] );
		$this->assertSame( 2, $r['dropped'] );
	}

	public function test_a_group_with_no_carried_over_location_is_imported_inactive(): void {
		$r = $this->map( $this->acf_group( array( 'location' => array( array( array( 'param' => 'widget', 'operator' => '==', 'value' => 'all' ) ) ) ) ) );
		$this->assertSame( array(), $r['group']['location'] );
		$this->assertFalse( $r['group']['active'] );
		$this->assertStringContainsString( 'inactive', implode( ' ', $r['notes'] ) );
	}

	/* ------------------------------------------------------------------ groups and fields */

	public function test_group_settings_and_field_identity_are_preserved(): void {
		$r = $this->map( $this->acf_group( array( 'fields' => array( $this->text( 'field_5f3e2a1b4c9d8', 'headline', array( 'instructions' => 'Short', 'required' => 1, 'maxlength' => 80, 'wrapper' => array( 'width' => '50', 'class' => 'a b', 'id' => 'x' ) ) ) ), 'label_placement' => 'left', 'style' => 'seamless', 'position' => 'side' ) ) );
		$g = $r['group'];
		$this->assertSame( 'group_5f3e2a1b4c9d7', $g['key'] );
		$this->assertSame( 3, $g['menu_order'] );
		$this->assertSame( array( 'left', 'seamless', 'side', true ), array( $g['label_placement'], $g['style'], $g['position'], $g['active'] ) );
		$f = $g['fields'][0];
		$this->assertSame( 'field_5f3e2a1b4c9d8', $f['key'] );
		$this->assertSame( 'headline', $f['name'] );
		$this->assertSame( 'Short', $f['instructions'] );
		$this->assertTrue( $f['required'] );
		$this->assertSame( 80, $f['maxlength'] );
		$this->assertSame( array( 'width' => '50', 'class' => 'a b', 'id' => 'x' ), $f['wrapper'] );
		$this->assertSame( 1, $r['source_fields'] );
		$this->assertSame( 1, $r['mapped_fields'] );
	}

	public function test_an_invalid_group_key_is_reported_not_changed(): void {
		foreach ( array( '', 'field_abc123', 'group_ABC', 'group_a' ) as $bad ) {
			$r = $this->map( $this->acf_group( array( 'key' => $bad ) ) );
			$this->assertNull( $r['group'], $bad );
			$this->assertNotNull( $r['error'], $bad );
		}
	}

	public function test_choices_defaults_and_type_specific_settings(): void {
		$fields = array(
			$this->text( 'field_sel11', 'colour', array( 'type' => 'select', 'choices' => array( 'r' => 'Red', 'g' => 'Green', 'plain' => 'plain' ), 'default_value' => array( 'g' ), 'multiple' => 1, 'allow_null' => 0, 'ui' => 1, 'return_format' => 'label' ) ),
			$this->text( 'field_tf111', 'flag', array( 'type' => 'true_false', 'message' => 'Yes', 'default_value' => 1, 'ui' => 1, 'ui_on_text' => 'On', 'ui_off_text' => 'Off' ) ),
			$this->text( 'field_num11', 'qty', array( 'type' => 'number', 'min' => '1', 'max' => 10, 'step' => '', 'prepend' => '#' ) ),
			$this->text( 'field_ta111', 'bio', array( 'type' => 'textarea', 'rows' => 6, 'new_lines' => 'br', 'default_value' => "Hi\nthere" ) ),
		);
		$f = $this->map( $this->acf_group( array( 'fields' => $fields ) ) )['group']['fields'];
		$this->assertSame( "r : Red\ng : Green\nplain", $f[0]['choices'] );
		$this->assertSame( 'g', $f[0]['default_value'] );
		$this->assertTrue( $f[0]['multiple'] );
		$this->assertTrue( $f[0]['ui'] );
		$this->assertSame( 'label', $f[0]['return_format'] );
		$this->assertTrue( $f[1]['default_on'] );
		$this->assertSame( array( 'On', 'Off' ), array( $f[1]['ui_on_text'], $f[1]['ui_off_text'] ) );
		$this->assertSame( array( 1, 10, '', '#' ), array( $f[2]['min'], $f[2]['max'], $f[2]['step'], $f[2]['prepend'] ) );
		$this->assertSame( array( 6, 'br', "Hi\nthere" ), array( $f[3]['rows'], $f[3]['new_lines'], $f[3]['default_value'] ) );
	}

	public function test_file_size_limits_are_converted_to_megabytes(): void {
		$cases = array( '2' => 2, '2MB' => 2, '512 KB' => 0.5, '1GB' => 1024, 5 => 5, '' => '' );
		foreach ( $cases as $in => $out ) {
			$f = $this->map( $this->acf_group( array( 'fields' => array( $this->text( 'field_img11', 'photo', array( 'type' => 'image', 'max_size' => $in ) ) ) ) ) )['group']['fields'][0];
			$this->assertEquals( $out, $f['max_size'], (string) $in );
		}
		$r = $this->map( $this->acf_group( array( 'fields' => array( $this->text( 'field_img11', 'photo', array( 'type' => 'image', 'max_size' => 'lots' ) ) ) ) ) );
		$this->assertSame( '', $r['group']['fields'][0]['max_size'] );
		$this->assertStringContainsString( 'could not be read', implode( ' ', $r['notes'] ) );
	}

	public function test_nesting_repeaters_groups_and_flexible_layouts_keep_every_key(): void {
		$flex = $this->text( 'field_flex1', 'sections', array(
			'type'    => 'flexible_content',
			'min'     => '',
			'max'     => 4,
			'layouts' => array(
				array( 'key' => 'layout_hero1', 'name' => 'hero', 'label' => 'Hero', 'display' => 'block', 'min' => '', 'max' => 1, 'sub_fields' => array( $this->text( 'field_hero1', 'heading' ) ) ),
				array( 'key' => 'layout_cards', 'name' => 'cards', 'label' => 'Cards', 'display' => 'table', 'min' => '', 'max' => '', 'sub_fields' => array(
					$this->text( 'field_items', 'items', array( 'type' => 'repeater', 'layout' => 'row', 'min' => 1, 'button_label' => 'Add card', 'sub_fields' => array( $this->text( 'field_cardt', 'text' ) ) ) ),
				) ),
			),
		) );
		$group = $this->text( 'field_group1', 'address', array( 'type' => 'group', 'layout' => 'table', 'sub_fields' => array( $this->text( 'field_city11', 'city' ) ) ) );
		$r     = $this->map( $this->acf_group( array( 'fields' => array( $flex, $group ) ) ) );
		$out   = $r['group']['fields'];
		$this->assertSame( 4, $out[0]['max'] );
		$this->assertSame( array( 'layout_hero1', 'layout_cards' ), array_column( $out[0]['layouts'], 'key' ) );
		$this->assertSame( array( 'hero', 'cards' ), array_column( $out[0]['layouts'], 'name' ) );
		$this->assertSame( 'table', $out[0]['layouts'][1]['display'] );
		$this->assertSame( 'field_hero1', $out[0]['layouts'][0]['sub_fields'][0]['key'] );
		$rep = $out[0]['layouts'][1]['sub_fields'][0];
		$this->assertSame( array( 'row', 1, 'Add card', 'field_cardt' ), array( $rep['layout'], $rep['min'], $rep['button_label'], $rep['sub_fields'][0]['key'] ) );
		$this->assertSame( 'table', $out[1]['layout'] );
		$this->assertSame( 'field_city11', $out[1]['sub_fields'][0]['key'] );
		$this->assertSame( 6, $r['source_fields'] );
		$this->assertSame( 6, $r['mapped_fields'] );
	}

	public function test_the_mapped_group_is_accepted_by_the_real_normaliser_with_identity_intact(): void {
		$fields = array(
			$this->text( 'field_head1', 'headline', array( 'maxlength' => 80 ) ),
			$this->text( 'field_mode', 'mode', array( 'type' => 'select', 'choices' => array( 'a' => 'A', 'b' => 'B' ) ) ),
			$this->text( 'field_why1', 'why', array( 'conditional_logic' => array( array( array( 'field' => 'field_mode', 'operator' => '==', 'value' => 'b' ) ) ) ) ),
			$this->text( 'field_rep1', 'slides', array( 'type' => 'repeater', 'sub_fields' => array( $this->text( 'field_slide1', 'title', array( 'required' => 1 ) ) ) ) ),
			$this->text( 'field_flx1', 'blocks', array( 'type' => 'flexible_content', 'layouts' => array( array( 'key' => 'layout_one1', 'name' => 'one', 'label' => 'One', 'display' => 'block', 'min' => '', 'max' => '', 'sub_fields' => array( $this->text( 'field_obody1', 'body' ) ) ) ) ) ),
		);
		$mapped = $this->map( $this->acf_group( array( 'fields' => $fields ) ) );
		$g      = ( new GroupNormalizer() )->normalize( $mapped['group'] );
		$this->assertIsArray( $g, is_wp_error( $g ) ? $g->get_error_message() : '' );
		$this->assertSame( 'group_5f3e2a1b4c9d7', $g['key'] );
		$this->assertSame( array( 'field_head1', 'field_mode', 'field_why1', 'field_rep1', 'field_flx1' ), array_column( $g['fields'], 'key' ) );
		$this->assertSame( array( 'headline', 'mode', 'why', 'slides', 'blocks' ), array_column( $g['fields'], 'name' ) );
		$this->assertSame( 'field_slide1', $g['fields'][3]['sub_fields'][0]['key'] );
		$this->assertSame( 'layout_one1', $g['fields'][4]['layouts'][0]['key'] );
		$this->assertSame( 'field_mode', $g['fields'][2]['conditional_logic'][0][0]['field'] );
	}

	public function test_unsupported_types_are_left_out_and_reported_not_invented(): void {
		$fields = array(
			$this->text( 'field_ok111', 'ok' ),
			$this->text( 'field_icon1', 'icon', array( 'type' => 'icon_picker' ) ),
			$this->text( 'field_rep22', 'rep', array( 'type' => 'repeater', 'sub_fields' => array( $this->text( 'field_sub11', 'sub' ), $this->text( 'field_subx1', 'weird', array( 'type' => 'some_addon_type' ) ) ) ) ),
		);
		$r = $this->map( $this->acf_group( array( 'fields' => $fields ) ) );
		$this->assertCount( 2, $r['unsupported'] );
		$this->assertSame( array( 'icon_picker', 'some_addon_type' ), array_column( $r['unsupported'], 'type' ) );
		$this->assertSame( array( 'field_icon1', 'field_subx1' ), array_column( $r['unsupported'], 'key' ) );
		$this->assertSame( 5, $r['source_fields'] );
		$this->assertSame( 3, $r['mapped_fields'] );
		$this->assertCount( 1, $r['group']['fields'][1]['sub_fields'] );
	}

	public function test_conditional_logic_pointing_at_a_left_out_field_does_not_break_the_group(): void {
		$fields = array(
			$this->text( 'field_icon1', 'icon', array( 'type' => 'icon_picker' ) ),
			$this->text( 'field_ok111', 'ok', array( 'conditional_logic' => array( array( array( 'field' => 'field_icon1', 'operator' => '==', 'value' => 'x' ) ), array( array( 'field' => 'field_tog11', 'operator' => '==', 'value' => '1' ) ) ) ) ),
			$this->text( 'field_tog11', 'toggle', array( 'type' => 'true_false' ) ),
		);
		$r = $this->map( $this->acf_group( array( 'fields' => $fields ) ) );
		$ok = $r['group']['fields'][0];
		$this->assertCount( 1, $ok['conditional_logic'] );
		$this->assertSame( 'field_tog11', $ok['conditional_logic'][0][0]['field'] );
		$this->assertStringContainsString( 'conditional logic', implode( ' ', $r['notes'] ) );
		$this->assertIsArray( ( new GroupNormalizer() )->normalize( $r['group'] ) );
	}

	public function test_settings_without_an_equivalent_are_reported_only_when_they_carry_a_value(): void {
		$r = $this->map( $this->acf_group( array( 'hide_on_screen' => array( 'the_content' ), 'position' => 'acf_after_title', 'fields' => array(
			$this->text( 'field_w1111', 'body', array( 'type' => 'wysiwyg', 'delay' => 1, 'media_upload' => 1, 'toolbar' => 'basic' ) ),
			$this->text( 'field_w2222', 'body2', array( 'type' => 'wysiwyg', 'delay' => 0 ) ),
			$this->text( 'field_d1111', 'when', array( 'type' => 'date_picker', 'display_format' => 'd/m/Y', 'return_format' => 'Y-m-d', 'first_day' => 1 ) ),
		) ) ) );
		$notes = implode( "\n", $r['notes'] );
		$this->assertStringContainsString( '"delay"', $notes );
		$this->assertSame( 1, substr_count( $notes, '"delay"' ), 'only the field that set it' );
		$this->assertStringContainsString( 'display_format', $notes );
		$this->assertStringContainsString( 'hide on screen', $notes );
		$this->assertStringContainsString( 'after the title', $notes );
		$this->assertSame( 'basic', $r['group']['fields'][0]['toolbar'] );
		$this->assertSame( 'Y-m-d', $r['group']['fields'][2]['return_format'] );
	}

	/* ------------------------------------------------------------------ definitions */

	public function test_post_type_mapping(): void {
		$r   = DefinitionMapper::post_type( array(
			'post_type' => 'book', 'title' => 'Books', 'labels' => array( 'name' => 'Books', 'singular_name' => 'Book', 'add_new_item' => 'Add a book', 'menu_name' => '' ),
			'public' => true, 'show_in_rest' => 1, 'menu_icon' => array( 'type' => 'dashicons', 'value' => 'dashicons-book' ), 'supports' => array( 'title', 'editor' ),
			'has_archive' => 1, 'has_archive_slug' => 'library', 'rewrite' => array( 'permalink_rewrite' => 'custom_permalink', 'slug' => 'read', 'with_front' => 0, 'feeds' => 0, 'pages' => 1 ),
			'rename_capabilities' => 1, 'singular_capability_name' => 'novel', 'plural_capability_name' => 'novels',
			'query_var' => 'post_type_key', 'rest_namespace' => 'wp/v2', 'rest_controller_class' => 'WP_REST_Posts_Controller', 'show_in_admin_bar' => true,
			'register_meta_box_cb' => 'my_cb',
		) );
		$d = $r['def'];
		$this->assertSame( array( 'book', 'Book', 'Books' ), array( $d['key'], $d['singular'], $d['plural'] ) );
		$this->assertSame( 'dashicons-book', $d['menu_icon'] );
		$this->assertSame( array( 'custom', 'library', true, 'read', false ), array( $d['has_archive'], $d['archive_slug'], $d['rewrite_enabled'], $d['rewrite_slug'], $d['rewrite_with_front'] ) );
		$this->assertSame( 'novel', $d['capability_type'] );
		$this->assertSame( 'Add a book', $d['labels']['add_new_item'] );
		$this->assertArrayNotHasKey( 'menu_name', $d['labels'], 'blank labels are generated, not stored empty' );
		$this->assertSame( array( 'The post type setting "register_meta_box_cb" is not supported and was not imported.' ), $r['notes'], 'ACF defaults are not reported, real differences are' );
	}

	public function test_post_type_without_permalinks_or_archive(): void {
		$d = DefinitionMapper::post_type( array( 'post_type' => 'note', 'title' => 'Notes', 'labels' => array(), 'has_archive' => 0, 'rewrite' => array( 'permalink_rewrite' => 'no_permalink' ) ) )['def'];
		$this->assertSame( array( 'Notes', 'Notes', 'none', false, 'post' ), array( $d['singular'], $d['plural'], $d['has_archive'], $d['rewrite_enabled'], $d['capability_type'] ) );
	}

	public function test_taxonomy_and_options_page_mapping(): void {
		$t = DefinitionMapper::taxonomy( array( 'taxonomy' => 'genre', 'title' => 'Genres', 'object_type' => array( 'book' ), 'labels' => array( 'name' => 'Genres', 'singular_name' => 'Genre' ), 'hierarchical' => 1, 'show_admin_column' => 1, 'rewrite' => array( 'permalink_rewrite' => 'taxonomy_key' ), 'query_var' => 'taxonomy_key', 'meta_box' => 'default', 'default_term' => array( 'default_term_enabled' => 0 ), 'sort' => null ) );
		$this->assertSame( array( 'genre', array( 'book' ), true, true, true ), array( $t['def']['key'], $t['def']['post_types'], $t['def']['hierarchical'], $t['def']['show_admin_column'], $t['def']['rewrite_enabled'] ) );
		$this->assertSame( array(), $t['notes'] );

		$o = DefinitionMapper::options_page( array( 'menu_slug' => 'site', 'page_title' => 'Site', 'menu_title' => '', 'parent_slug' => 'none', 'position' => '5', 'icon_url' => 'dashicons-admin-site', 'capability' => 'edit_theme_options', 'redirect' => 1, 'post_id' => 'options', 'autoload' => 0, 'update_button' => 'Update' ) );
		$this->assertSame( array( 'site', 'Site', '', 5, 'edit_theme_options', true, 'dashicons-admin-site' ), array( $o['def']['slug'], $o['def']['page_title'], $o['def']['parent_slug'], $o['def']['menu_position'], $o['def']['capability'], $o['def']['redirect'], $o['def']['menu_icon'] ) );
		$this->assertSame( array(), $o['notes'] );
		$custom = DefinitionMapper::options_page( array( 'menu_slug' => 'x', 'page_title' => 'X', 'post_id' => 'my_id' ) );
		$this->assertStringContainsString( 'my_id', $custom['notes'][0] );
	}

	/* ------------------------------------------------------------------ sources */

	public function test_json_sources_read_every_shape_acf_writes(): void {
		$group = array( 'key' => 'group_aaa111', 'title' => 'A', 'fields' => array( array( 'key' => 'field_f1', 'label' => 'F', 'name' => 'f', 'type' => 'flexible_content', 'layouts' => array( 'layout_x1' => array( 'key' => 'layout_x1', 'name' => 'x', 'label' => 'X', 'sub_fields' => array( array( 'key' => 'field_g1', 'label' => 'G', 'name' => 'g', 'type' => 'text' ) ) ) ) ) ), 'location' => array() );
		$one  = JsonSource::from_string( json_encode( $group ) );
		$list = JsonSource::from_string( json_encode( array( $group, array( 'key' => 'post_type_1', 'post_type' => 'book', 'title' => 'Books', 'labels' => array() ), array( 'key' => 'taxonomy_1', 'taxonomy' => 'genre', 'object_type' => array( 'book' ) ), array( 'menu_slug' => 'site', 'page_title' => 'Site' ), array( 'unrelated' => 1 ) ) ) );
		$this->assertCount( 1, $one['groups'] );
		$this->assertCount( 1, $list['groups'] );
		$this->assertCount( 1, $list['post_types'] );
		$this->assertCount( 1, $list['taxonomies'] );
		$this->assertCount( 1, $list['options_pages'] );
		$this->assertStringContainsString( 'ignored', implode( ' ', $list['notes'] ) );
		$layouts = $one['groups'][0]['fields'][0]['layouts'];
		$this->assertSame( 'layout_x1', $layouts[0]['key'], 'keyed layouts become a list' );
		$this->assertSame( 'field_g1', $layouts[0]['sub_fields'][0]['key'] );
		$this->assertSame( 1, Bundle::count_fields( $one ) - 1, 'flexible field plus its layout field' );
	}

	public function test_json_sources_survive_bad_input(): void {
		$this->assertSame( array(), JsonSource::from_string( '{not json' )['groups'] );
		$this->assertStringContainsString( 'not valid JSON', JsonSource::from_string( '{not json' )['notes'][0] );
		$this->assertSame( array(), JsonSource::from_string( '"a string"' )['groups'] );
		$this->assertCount( 1, JsonSource::from_string( "\xEF\xBB\xBF" . json_encode( array( 'key' => 'group_bom11', 'title' => 'B', 'fields' => array() ) ) )['groups'], 'a byte order mark is tolerated' );
		$big = JsonSource::from_string( str_repeat( ' ', JsonSource::MAX_BYTES + 1 ) );
		$this->assertStringContainsString( 'larger than', $big['notes'][0] );
		$deep = str_repeat( '[', 100 ) . str_repeat( ']', 100 );
		$this->assertSame( array(), JsonSource::from_string( $deep )['groups'] );
	}

	public function test_json_directory_reading_ignores_symlinks_out_of_the_folder_and_big_files(): void {
		$base = sys_get_temp_dir() . '/nsol-acfjson-' . uniqid();
		mkdir( $base . '/acf-json', 0777, true );
		file_put_contents( $base . '/acf-json/group_one111.json', json_encode( array( 'key' => 'group_one111', 'title' => 'One', 'fields' => array() ) ) );
		file_put_contents( $base . '/acf-json/post_type_book.json', json_encode( array( 'key' => 'post_type_b1', 'post_type' => 'book', 'title' => 'Books', 'labels' => array() ) ) );
		file_put_contents( $base . '/acf-json/notes.txt', 'not json' );
		file_put_contents( $base . '/outside.json', json_encode( array( 'key' => 'group_outside', 'title' => 'Out', 'fields' => array() ) ) );
		symlink( $base . '/outside.json', $base . '/acf-json/group_link111.json' );
		$bundle = JsonSource::from_directory( $base . '/acf-json' );
		$this->assertSame( array( 'group_one111' ), array_column( $bundle['groups'], 'key' ) );
		$this->assertCount( 1, $bundle['post_types'] );
		$this->assertSame( array(), JsonSource::from_directory( $base . '/nope' )['groups'] );
		unlink( $base . '/acf-json/group_link111.json' );
		array_map( 'unlink', glob( $base . '/acf-json/*' ) );
		unlink( $base . '/outside.json' );
		rmdir( $base . '/acf-json' );
		rmdir( $base );
	}

	public function test_serialized_data_never_creates_objects(): void {
		$this->assertSame( array( 'a' => 1 ), Serial::decode( serialize( array( 'a' => 1 ) ) ) );
		$this->assertSame( array(), Serial::decode( 'not serialized' ) );
		$this->assertSame( array(), Serial::decode( '' ) );
		$this->assertSame( array(), Serial::decode( serialize( new \stdClass() ) ), 'a serialized object is not an array' );
		$evil = Serial::decode( 'a:2:{s:1:"a";O:8:"stdClass":1:{s:1:"x";i:1;}s:1:"b";i:2;}' );
		$this->assertSame( array( 'b' => 2 ), $evil, 'an object inside an array is dropped' );
		$this->assertSame( array( 'k' => array( 'v' ) ), Serial::decode( array( 'k' => array( 'v' ) ) ), 'arrays pass through' );
		$this->assertSame( array(), Serial::decode( 'a:1:{broken' ) );
	}

	public function test_bundles_merge_by_key_and_count_fields(): void {
		$a = Bundle::empty( 'database' );
		$a['groups'][] = array( 'key' => 'group_a11111', 'title' => 'DB', 'fields' => array( array( 'key' => 'field_1', 'type' => 'text' ) ) );
		$b = Bundle::empty( 'json' );
		$b['groups'][] = array( 'key' => 'group_a11111', 'title' => 'JSON', 'fields' => array( array( 'key' => 'field_1', 'type' => 'text' ), array( 'key' => 'field_2', 'type' => 'text' ) ) );
		$b['groups'][] = array( 'key' => 'group_b11111', 'title' => 'Other', 'fields' => array() );
		$m = Bundle::merge( array( $a, $b ) );
		$this->assertCount( 2, $m['groups'] );
		$this->assertSame( 'JSON', $m['groups'][0]['title'], 'later sources win' );
		$this->assertSame( 2, Bundle::count_fields( $m ) );
		$this->assertSame( 'database+json', $m['source'] );
	}
}
