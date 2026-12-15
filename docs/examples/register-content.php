<?php
/**
 * Example: registering custom content from code (a theme's functions.php, or a plugin).
 *
 * Everything registered here is read-only in the admin (it lives in code, not in the database) and wins over a
 * stored definition with the same key. Call these on `nsol/init`, or while your theme loads.
 */

add_action(
	'nsol/init',
	static function () {
		nsol_register_post_type(
			array(
				'key'          => 'book',
				'singular'     => 'Book',
				'plural'       => 'Books',
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => 'default',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'menu_icon'    => 'dashicons-book',
			)
		);

		nsol_register_taxonomy(
			array(
				'key'          => 'genre',
				'singular'     => 'Genre',
				'plural'       => 'Genres',
				'post_types'   => array( 'book' ),
				'hierarchical' => true,
				'show_in_rest' => true,
			)
		);

		// A top level options page with a sub page (shown as a nested section of the same menu).
		nsol_register_options_page(
			array(
				'slug'       => 'site-settings',
				'page_title' => 'Site settings',
				'menu_icon'  => 'dashicons-admin-site',
				'capability' => 'manage_options',
				'redirect'   => true,
			)
		);
		nsol_register_options_page(
			array(
				'slug'        => 'site-contact',
				'page_title'  => 'Contact details',
				'parent_slug' => 'site-settings',
			)
		);

		// A block rendered by a template file. Assign fields with a field group whose location is
		// "Block is equal to acme/testimonial".
		nsol_register_block(
			array(
				'name'            => 'testimonial',
				'namespace'       => 'acme',
				'title'           => 'Testimonial',
				'category'        => 'text',
				'icon'            => 'format-quote',
				'mode'            => 'preview',
				'render_template' => __DIR__ . '/nsol-blocks/testimonial/render.php',
			)
		);

		// A block rendered by a callback (no template file).
		nsol_register_block(
			array(
				'name'            => 'divider',
				'namespace'       => 'acme',
				'title'           => 'Divider',
				'render_callback' => static function ( $block, $content, $is_preview ) {
					return '<hr class="' . esc_attr( 'acme-divider' . ( $is_preview ? ' is-preview' : '' ) ) . '" />';
				},
			)
		);

		// Every block.json that has an "nsol" section inside this folder (see nsol-blocks/testimonial/block.json).
		nsol_register_blocks_from_directory( __DIR__ . '/nsol-blocks' );
	}
);
