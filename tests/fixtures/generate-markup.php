<?php
/**
 * Regenerates the HTML fixtures the Jest tests run against, from the real PHP renderer:
 *
 *   wp eval-file wp-content/plugins/nsol-custom-fields/tests/fixtures/generate-markup.php
 *
 * Nothing is saved to the database. Re-run whenever the markup of containers or rows changes, then run `npm test`.
 */

use Nsol\CustomFields\Admin\FieldRenderer;
use Nsol\CustomFields\Storage\GroupNormalizer;

$dir = dirname( __FILE__ );

$render = static function ( array $fields, array $values ): string {
	$group = ( new GroupNormalizer() )->normalize( array( 'title' => 'Fixture', 'fields' => $fields ) );
	if ( is_wp_error( $group ) ) {
		fwrite( STDERR, 'Fixture group invalid: ' . $group->get_error_message() . "\n" );
		exit( 1 );
	}
	// Values arrive keyed by field name; the renderer wants them keyed by field key.
	$by_key = array();
	foreach ( $group['fields'] as $field ) {
		if ( array_key_exists( $field['name'], $values ) ) {
			$by_key[ $field['key'] ] = $values[ $field['name'] ];
		}
	}
	ob_start();
	echo '<div class="nsol-cf-fields nsol-cf-labels-top" id="fixture-root">';
	FieldRenderer::render_fields( $group['fields'], $by_key, array( 'name' => 'nsol_cf', 'label_placement' => 'top', 'instruction_placement' => 'label' ) );
	echo '</div>';
	return (string) ob_get_clean();
};

// A repeater with plain fields, a switch, a searchable select, an image and a nested repeater.
$repeater = $render(
	array(
		array(
			'label' => 'Slides', 'key' => 'field_slides', 'type' => 'repeater', 'min' => 1, 'max' => 4, 'layout' => 'block', 'collapsed' => 'field_title',
			'sub_fields' => array(
				array( 'label' => 'Title', 'key' => 'field_title', 'type' => 'text' ),
				array( 'label' => 'Qty', 'key' => 'field_qty', 'type' => 'number' ),
				array( 'label' => 'Flag', 'key' => 'field_flag', 'type' => 'true_false' ),
				array( 'label' => 'Kind', 'key' => 'field_kind', 'type' => 'select', 'choices' => "a : Alpha\nb : Beta", 'ui' => true ),
				array( 'label' => 'Photo', 'key' => 'field_photo', 'type' => 'image' ),
				array(
					'label' => 'Buttons', 'key' => 'field_buttons', 'type' => 'repeater',
					'sub_fields' => array(
						array( 'label' => 'Label', 'key' => 'field_label', 'type' => 'text' ),
						array( 'label' => 'Url', 'key' => 'field_url', 'type' => 'url' ),
					),
				),
				array( 'label' => 'Why', 'key' => 'field_why', 'type' => 'text', 'conditional_logic' => array( array( array( 'field' => 'field_flag', 'operator' => '==', 'value' => '1' ) ) ) ),
			),
		),
	),
	array(
		'slides' => array(
			array( 'title' => 'First', 'qty' => 1, 'flag' => 0, 'kind' => 'b', 'photo' => '', 'buttons' => array( array( 'label' => 'Go', 'url' => 'https://a.test' ), array( 'label' => 'More', 'url' => 'https://b.test' ) ), 'why' => '' ),
			array( 'title' => 'Second', 'qty' => 2, 'flag' => 1, 'kind' => 'a', 'photo' => '', 'buttons' => array(), 'why' => 'because' ),
		),
	)
);
file_put_contents( $dir . '/markup-repeater.html', $repeater );

// Flexible content with two layouts (hero limited to one use).
$flexible = $render(
	array(
		array(
			'label' => 'Sections', 'key' => 'field_sections', 'type' => 'flexible_content', 'min' => '', 'max' => 3, 'button_label' => 'Add Section',
			'layouts' => array(
				array( 'label' => 'Hero', 'name' => 'hero', 'key' => 'layout_hero1', 'max' => 1, 'sub_fields' => array( array( 'label' => 'Heading', 'key' => 'field_heading', 'type' => 'text' ) ) ),
				array( 'label' => 'Text', 'name' => 'text', 'key' => 'layout_text1', 'sub_fields' => array( array( 'label' => 'Body', 'key' => 'field_body', 'type' => 'textarea' ) ) ),
			),
		),
	),
	array(
		'sections' => array(
			array( 'acf_fc_layout' => 'hero', 'heading' => 'Welcome' ),
			array( 'acf_fc_layout' => 'text', 'body' => 'Some text' ),
		),
	)
);
file_put_contents( $dir . '/markup-flexible.html', $flexible );

// A group containing a tab-free mix, and a row repeater that holds a nested editor.
$nested_editor = $render(
	array(
		array(
			'label' => 'Notes', 'key' => 'field_notes', 'type' => 'repeater',
			'sub_fields' => array( array( 'label' => 'Body', 'key' => 'field_nbody', 'type' => 'wysiwyg', 'toolbar' => 'basic' ) ),
		),
	),
	array( 'notes' => array( array( 'body' => '<p>Hello</p>' ) ) )
);
file_put_contents( $dir . '/markup-editor.html', $nested_editor );

echo "Wrote markup-repeater.html, markup-flexible.html, markup-editor.html\n";
