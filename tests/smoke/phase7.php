<?php
/**
 * Phase 7 smoke test. Run inside WordPress:  wp eval-file tests/smoke/phase7.php
 *
 * WooCommerce (real, active on the test site): location rules and contexts, Product data panels and tabs, saving with
 * the product, variation fields and WooCommerce's variation save, product category fields, shop page output, and the
 * WooCommerce REST API (read, write, all-or-nothing, permissions).
 *
 * Elementor: NOT installed on the test site. That section runs the dynamic tags against stand-ins for Elementor's base
 * classes (tests/stubs-elementor.php): it proves our tags and converters behave, not that Elementor accepts them.
 *
 * Creates records prefixed "NSOLTEST7" / "nt7" and removes everything, even on failure.
 */

use Nsol\CustomFields\Admin\PostMetabox;
use Nsol\CustomFields\Api\Display;
use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Cache;
use Nsol\CustomFields\Integrations\Elementor\Bootstrap as ElementorBootstrap;
use Nsol\CustomFields\Integrations\Elementor\Source;
use Nsol\CustomFields\Integrations\WooCommerce\VariationScreen;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\FieldGroupRepository;
use Nsol\CustomFields\Storage\ObjectRef;
use Nsol\CustomFields\Storage\PostTypes;
use Nsol\CustomFields\Storage\Registry;

$GLOBALS['t7'] = array( 'pass' => 0, 'fail' => array() );

function t7( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		++$GLOBALS['t7']['pass'];
		return;
	}
	$GLOBALS['t7']['fail'][] = $name . ( $detail ? " ($detail)" : '' );
	echo "  FAIL: $name $detail\n";
}

if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
	echo "WooCommerce is not active on this site; the Phase 7 smoke test needs it.\n";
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

/** Delete every product, variation, page and attachment this test could have created, by title (also heals an interrupted run). */
$sweep = static function (): void {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST7%' AND post_type IN ('product_variation')" ); // phpcs:ignore WordPress.DB
	$ids = array_merge( $ids, $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST7%' AND post_type NOT IN ('product_variation')" ) ); // phpcs:ignore WordPress.DB
	foreach ( $ids as $id ) {
		foreach ( get_children( array( 'post_parent' => (int) $id, 'post_type' => 'product_variation', 'fields' => 'ids', 'post_status' => 'any' ) ) as $child ) {
			wp_delete_post( (int) $child, true );
		}
		'attachment' === get_post_type( (int) $id ) ? wp_delete_attachment( (int) $id, true ) : wp_delete_post( (int) $id, true );
	}
};
$sweep();

$groups   = new FieldGroupRepository();
$repo_opt = new DefinitionRepository( KindRegistry::get( 'options-pages' ) );
$made     = array( 'groups' => array(), 'posts' => array(), 'users' => array(), 'terms' => array(), 'attach' => array(), 'files' => array(), 'defs' => array() );

$rest = static function ( string $method, string $route, ?array $body = null ) {
	$request = new WP_REST_Request( $method, $route );
	if ( null !== $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $request );
};
$ids_of = static fn( array $g ): array => array_column( $g, 'id' );
$field_key = static function ( array $groups_list, string $name ): ?string {
	foreach ( $groups_list as $g ) {
		foreach ( $g['fields'] as $f ) {
			if ( $f['name'] === $name ) {
				return $f['key'];
			}
		}
	}
	return null;
};

try {
	wp_set_current_user( $admin );
	rest_get_server();

	/* ============================ fixtures: products, categories, users ============================ */
	$parent_cat = wp_insert_term( 'NSOLTEST7 Parent', 'product_cat' );
	$child_cat  = wp_insert_term( 'NSOLTEST7 Child', 'product_cat', array( 'parent' => (int) $parent_cat['term_id'] ) );
	$other_cat  = wp_insert_term( 'NSOLTEST7 Other', 'product_cat' );
	$parent_id  = (int) $parent_cat['term_id'];
	$child_id   = (int) $child_cat['term_id'];
	$other_id   = (int) $other_cat['term_id'];
	$made['terms'] = array( $child_id, $parent_id, $other_id );

	$simple = new WC_Product_Simple();
	$simple->set_name( 'NSOLTEST7 simple' );
	$simple->set_regular_price( '10' );
	$simple->set_status( 'publish' );
	$simple->set_category_ids( array( $child_id ) );
	$simple_id = $simple->save();

	$plain = new WC_Product_Simple();
	$plain->set_name( 'NSOLTEST7 plain' );
	$plain->set_regular_price( '5' );
	$plain->set_status( 'publish' );
	$plain->set_category_ids( array( $other_id ) );
	$plain_id = $plain->save();

	$variable = new WC_Product_Variable();
	$variable->set_name( 'NSOLTEST7 variable' );
	$variable->set_status( 'publish' );
	$attr = new WC_Product_Attribute();
	$attr->set_name( 'Size' );
	$attr->set_options( array( 'S', 'M' ) );
	$attr->set_visible( true );
	$attr->set_variation( true );
	$variable->set_attributes( array( $attr ) );
	$variable->set_category_ids( array( $parent_id ) );
	$variable_id = $variable->save();
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $variable_id );
	$variation->set_attributes( array( 'size' => 'S' ) );
	$variation->set_regular_price( '12' );
	$variation->set_status( 'publish' );
	$variation_id = $variation->save();
	WC_Product_Variable::sync( $variable_id );

	$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST7 page', 'post_status' => 'publish', 'post_author' => $admin ) );
	$made['posts'] = array( $simple_id, $plain_id, $variation_id, $variable_id, $page );

	$subscriber = wp_insert_user( array( 'user_login' => 'nsoltest7sub', 'user_pass' => wp_generate_password(), 'user_email' => 'nsoltest7sub@example.invalid', 'role' => 'subscriber' ) );
	$made['users'][] = $subscriber;

	$upload = wp_upload_dir();
	$png    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( array( 1, 2 ) as $i ) {
		$path = trailingslashit( $upload['path'] ) . 'nsoltest7-' . $i . '-' . strtolower( wp_generate_password( 5, false ) ) . '.png';
		file_put_contents( $path, $png );
		$made['files'][] = $path;
		$aid = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'NSOLTEST7 img ' . $i, 'post_status' => 'inherit' ), $path );
		wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $path ) );
		$made['attach'][] = $aid;
	}
	list( $img1, $img2 ) = $made['attach'];
	$txt = trailingslashit( $upload['path'] ) . 'nsoltest7-doc-' . strtolower( wp_generate_password( 5, false ) ) . '.txt';
	file_put_contents( $txt, 'hello' );
	$made['files'][] = $txt;
	$doc = wp_insert_attachment( array( 'post_mime_type' => 'text/plain', 'post_title' => 'NSOLTEST7 doc', 'post_status' => 'inherit' ), $txt );
	$made['attach'][] = $doc;

	/* ============================ fixtures: field groups ============================ */
	$loc = static fn( string $param, string $op, string $value ): array => array( array( array( 'param' => $param, 'operator' => $op, 'value' => $value ) ) );
	$make = static function ( array $config ) use ( $groups, &$made ) {
		$g = $groups->save( $config );
		t7( 'fixture group saved: ' . $config['title'], ! is_wp_error( $g ), is_wp_error( $g ) ? $g->get_error_message() : '' );
		$made['groups'][] = (int) ( $g['id'] ?? 0 );
		return $g;
	};

	$g_general = $make( array(
		'title' => 'NSOLTEST7 General', 'location' => $loc( 'post_type', '==', 'product' ), 'wc_panel' => 'general', 'wc_output' => 'additional_information',
		'fields' => array(
			array( 'label' => 'Nt7 Material', 'type' => 'text' ),
			array( 'label' => 'Nt7 Photo', 'type' => 'image', 'return_format' => 'array' ),
			array( 'label' => 'Nt7 Link', 'type' => 'url' ),
			array( 'label' => 'Nt7 Secret', 'type' => 'password' ),
			array( 'label' => 'Nt7 Specs', 'type' => 'repeater', 'sub_fields' => array(
				array( 'label' => 'Spec Name', 'name' => 'spec_name', 'type' => 'text', 'required' => true ),
				array( 'label' => 'Spec Value', 'name' => 'spec_value', 'type' => 'text' ),
			) ),
		),
	) );
	$g_pricing = $make( array( 'title' => 'NSOLTEST7 Pricing', 'location' => $loc( 'post_type', '==', 'product' ), 'wc_panel' => 'pricing', 'fields' => array( array( 'label' => 'Nt7 Msrp', 'type' => 'text' ) ) ) );
	$g_tab     = $make( array( 'title' => 'NSOLTEST7 Simple tab', 'location' => $loc( 'wc_product_type', '==', 'simple' ), 'wc_panel' => 'tab', 'wc_output' => 'tab', 'fields' => array( array( 'label' => 'Nt7 Notes', 'type' => 'textarea' ) ) ) );
	$g_summary = $make( array( 'title' => 'NSOLTEST7 Parent cat', 'location' => $loc( 'wc_product_cat', '==', (string) $parent_id ), 'wc_output' => 'after_summary', 'fields' => array( array( 'label' => 'Nt7 Badge', 'type' => 'text' ) ) ) );
	$g_cart    = $make( array( 'title' => 'NSOLTEST7 After cart', 'location' => $loc( 'post_type', '==', 'product' ), 'wc_output' => 'after_cart', 'fields' => array( array( 'label' => 'Nt7 Warranty', 'type' => 'text' ) ) ) );
	$g_notvar  = $make( array( 'title' => 'NSOLTEST7 Not variable', 'location' => $loc( 'wc_product_type', '!=', 'variable' ), 'fields' => array( array( 'label' => 'Nt7 Boxed', 'type' => 'text' ) ) ) );
	$g_var     = $make( array( 'title' => 'NSOLTEST7 Variation', 'location' => $loc( 'wc_variation', '==', 'all' ), 'fields' => array(
		array( 'label' => 'Nt7 Var Note', 'type' => 'text', 'required' => true ),
		array( 'label' => 'Nt7 Var Gtin', 'type' => 'text' ),
	) ) );
	$g_var_cat = $make( array( 'title' => 'NSOLTEST7 Variation parent cat', 'location' => array( array( array( 'param' => 'wc_variation', 'operator' => '==', 'value' => 'all' ), array( 'param' => 'wc_variation_cat', 'operator' => '==', 'value' => (string) $parent_id ) ) ), 'fields' => array( array( 'label' => 'Nt7 Var Cat Only', 'type' => 'text' ) ) ) );
	$g_var_other = $make( array( 'title' => 'NSOLTEST7 Variation other cat', 'location' => array( array( array( 'param' => 'wc_variation', 'operator' => '==', 'value' => 'all' ), array( 'param' => 'wc_variation_cat', 'operator' => '==', 'value' => (string) $other_id ) ) ), 'fields' => array( array( 'label' => 'Nt7 Var Other Only', 'type' => 'text' ) ) ) );
	$g_cat = $make( array( 'title' => 'NSOLTEST7 Category', 'location' => $loc( 'taxonomy', '==', 'product_cat' ), 'fields' => array( array( 'label' => 'Nt7 Cat Color', 'type' => 'text' ) ) ) );
	Cache::flush();

	/* ============================ location rules and contexts ============================ */
	$ctx_simple   = ContextBuilder::for_post( get_post( $simple_id ) );
	$ctx_variable = ContextBuilder::for_post( get_post( $variable_id ) );
	$ctx_plain    = ContextBuilder::for_post( get_post( $plain_id ) );
	$ctx_page     = ContextBuilder::for_post( get_post( $page ) );
	$match        = static fn( array $ctx ): array => $ids_of( Registry::groups_for_context( $ctx ) );

	t7( 'product context carries its type and categories', 'simple' === $ctx_simple['wc_product_type'] && 'variable' === $ctx_variable['wc_product_type'] );
	t7( 'product categories include the ancestors', in_array( (string) $child_id, $ctx_simple['wc_product_cats'], true ) && in_array( (string) $parent_id, $ctx_simple['wc_product_cats'], true ) && ! in_array( (string) $other_id, $ctx_simple['wc_product_cats'], true ) );
	t7( 'a page has no WooCommerce context', ! isset( $ctx_page['wc_product_type'] ) && ! isset( $ctx_page['wc_product_cats'] ) );
	t7( '"all products": post type rule matches products only', in_array( (int) $g_general['id'], $match( $ctx_simple ), true ) && in_array( (int) $g_general['id'], $match( $ctx_variable ), true ) && ! in_array( (int) $g_general['id'], $match( $ctx_page ), true ) );
	t7( 'a product type rule matches that type only', in_array( (int) $g_tab['id'], $match( $ctx_simple ), true ) && ! in_array( (int) $g_tab['id'], $match( $ctx_variable ), true ) );
	t7( 'the type rule "is not" matches other product types, never a page', in_array( (int) $g_notvar['id'], $match( $ctx_simple ), true ) && ! in_array( (int) $g_notvar['id'], $match( $ctx_variable ), true ) && ! in_array( (int) $g_notvar['id'], $match( $ctx_page ), true ) );
	t7( 'a category rule matches the product and (through ancestors) sub categories', in_array( (int) $g_summary['id'], $match( $ctx_simple ), true ) && in_array( (int) $g_summary['id'], $match( $ctx_variable ), true ) && ! in_array( (int) $g_summary['id'], $match( $ctx_plain ), true ) );
	$ctx_new = ContextBuilder::for_new_product( 'simple', array( $child_id ) );
	t7( 'a product that does not exist yet can be matched too', in_array( (int) $g_tab['id'], $match( $ctx_new ), true ) && in_array( (int) $g_summary['id'], $match( $ctx_new ), true ) );

	$ctx_var = ContextBuilder::for_variation( $variation_id );
	t7( 'variation context names the screen, parent type and parent categories', 'wc_variation' === $ctx_var['screen'] && in_array( 'variable', $ctx_var['wc_variation'], true ) && in_array( (string) $parent_id, $ctx_var['wc_variation_cats'], true ) );
	t7( 'variation groups apply to variations', in_array( (int) $g_var['id'], $match( $ctx_var ), true ) );
	t7( 'variation groups do not apply to products, product groups not to variations', ! in_array( (int) $g_var['id'], $match( $ctx_simple ), true ) && ! in_array( (int) $g_general['id'], $match( $ctx_var ), true ) );
	t7( 'the category rule applies on the variation screen through the parent product', in_array( (int) $g_var_cat['id'], $match( $ctx_var ), true ) && ! in_array( (int) $g_var_other['id'], $match( $ctx_var ), true ) );
	t7( 'a category-only group does not leak onto variations', ! in_array( (int) $g_summary['id'], $match( $ctx_var ), true ) );
	t7( 'the category screen gets category groups', in_array( (int) $g_cat['id'], $match( ContextBuilder::for_term( 'product_cat', $child_id ) ), true ) && ! in_array( (int) $g_cat['id'], $match( ContextBuilder::for_term( 'category' ) ), true ) );
	t7( 'every WooCommerce rule is offered to the builder with choices', array( 'wc_product_type', 'wc_product_cat', 'wc_variation', 'wc_variation_cat' ) === array_values( array_intersect( array( 'wc_product_type', 'wc_product_cat', 'wc_variation', 'wc_variation_cat' ), array_keys( Nsol\CustomFields\Location\RuleRegistry::instance()->all() ) ) ) );
	$type_choices = array_column( Nsol\CustomFields\Location\RuleRegistry::instance()->all()['wc_product_type']->choices(), 'value' );
	t7( 'product type choices come from WooCommerce', in_array( 'simple', $type_choices, true ) && in_array( 'variable', $type_choices, true ) && in_array( 'all', $type_choices, true ) );
	$cat_choices = array_column( Nsol\CustomFields\Location\RuleRegistry::instance()->all()['wc_product_cat']->choices(), 'value' );
	t7( 'category choices list product categories', in_array( (string) $parent_id, $cat_choices, true ) );

	t7( 'WooCommerce group settings are stored and read back', 'general' === Registry::group_by_key( $g_general['key'] )['wc_panel'] && 'additional_information' === Registry::group_by_key( $g_general['key'] )['wc_output'] && 'metabox' === Registry::group_by_key( $g_notvar['key'] )['wc_panel'] );

	/* ============================ product screen: panels, tabs, boxes ============================ */
	$post = get_post( $simple_id );
	$GLOBALS['post'] = $post;
	setup_postdata( $post );

	$box = new PostMetabox();
	$box_groups = apply_filters( 'nsol/metabox_groups', Registry::groups_for_context( $ctx_simple ), $post );
	$box_ids    = $ids_of( $box_groups );
	t7( 'groups placed in the Product data panel are not shown as boxes', ! in_array( (int) $g_general['id'], $box_ids, true ) && ! in_array( (int) $g_pricing['id'], $box_ids, true ) && ! in_array( (int) $g_tab['id'], $box_ids, true ) );
	t7( 'groups left in "box" placement still are', in_array( (int) $g_notvar['id'], $box_ids, true ) );
	t7( 'the box filter leaves other post types alone', count( apply_filters( 'nsol/metabox_groups', Registry::groups_for_context( $ctx_page ), get_post( $page ) ) ) === count( Registry::groups_for_context( $ctx_page ) ) );

	ob_start();
	do_action( 'woocommerce_product_options_general_product_data' );
	$general = ob_get_clean();
	t7( 'General tab shows the group with its fields and a nonce', false !== strpos( $general, 'NSOLTEST7 General' ) && false !== strpos( $general, 'name="nsol_cf[field_' ) && false !== strpos( $general, 'nsol_cf_nonce' ) && false === strpos( $general, 'NSOLTEST7 Pricing' ), substr( $general, 0, 200 ) );
	ob_start();
	do_action( 'woocommerce_product_options_pricing' );
	$pricing = ob_get_clean();
	t7( 'the pricing spot shows only the pricing group', false !== strpos( $pricing, 'NSOLTEST7 Pricing' ) && false === strpos( $pricing, 'NSOLTEST7 General' ) );
	ob_start();
	do_action( 'woocommerce_product_options_inventory_product_data' );
	t7( 'a section with no group prints nothing', '' === trim( ob_get_clean() ) );

	$tabs = apply_filters( 'woocommerce_product_data_tabs', array( 'general' => array( 'label' => 'General' ) ) );
	t7( 'a group can have a Product data tab of its own', isset( $tabs[ 'nsol_' . $g_tab['key'] ] ) && 'NSOLTEST7 Simple tab' === $tabs[ 'nsol_' . $g_tab['key'] ]['label'] && isset( $tabs['general'] ) );
	t7( 'the tab points at its panel', 'nsol_panel_' . $g_tab['key'] === $tabs[ 'nsol_' . $g_tab['key'] ]['target'] );
	ob_start();
	do_action( 'woocommerce_product_data_panels' );
	$panels = ob_get_clean();
	t7( 'the tab panel is printed with its fields', false !== strpos( $panels, 'id="nsol_panel_' . $g_tab['key'] . '"' ) && false !== strpos( $panels, 'woocommerce_options_panel' ) && false !== strpos( $panels, 'name="nsol_cf[field_' ) );

	$GLOBALS['post'] = get_post( $variable_id );
	setup_postdata( $GLOBALS['post'] );
	$tabs = apply_filters( 'woocommerce_product_data_tabs', array() );
	t7( 'the simple-product tab is not offered for a variable product', ! isset( $tabs[ 'nsol_' . $g_tab['key'] ] ) );
	$GLOBALS['post'] = $post;
	setup_postdata( $post );

	// Box registration really leaves out the panel groups.
	global $wp_meta_boxes;
	$wp_meta_boxes = array();
	$box->add_meta_boxes( 'product', $post );
	$registered = array();
	foreach ( (array) ( $wp_meta_boxes['product'] ?? array() ) as $context ) {
		foreach ( $context as $priority ) {
			$registered = array_merge( $registered, array_keys( array_filter( (array) $priority ) ) );
		}
	}
	t7( 'only box groups become meta boxes', in_array( 'nsol-cf-group-' . $g_notvar['key'], $registered, true ) && ! in_array( 'nsol-cf-group-' . $g_general['key'], $registered, true ) && ! in_array( 'nsol-cf-group-' . $g_tab['key'], $registered, true ), implode( ',', $registered ) );

	/* ============================ saving panel fields with the product ============================ */
	$all_ctx_groups = Registry::groups_for_context( $ctx_simple );
	$k_material = $field_key( $all_ctx_groups, 'nt7_material' );
	$k_msrp     = $field_key( $all_ctx_groups, 'nt7_msrp' );
	$k_notes    = $field_key( $all_ctx_groups, 'nt7_notes' );
	$k_boxed    = $field_key( $all_ctx_groups, 'nt7_boxed' );
	$k_specs    = $field_key( $all_ctx_groups, 'nt7_specs' );
	$k_photo    = $field_key( $all_ctx_groups, 'nt7_photo' );
	$k_link     = $field_key( $all_ctx_groups, 'nt7_link' );
	$spec_subs  = array();
	foreach ( $all_ctx_groups as $g ) {
		foreach ( $g['fields'] as $f ) {
			if ( 'nt7_specs' === $f['name'] ) {
				foreach ( $f['sub_fields'] as $s ) {
					$spec_subs[ $s['name'] ] = $s['key'];
				}
			}
		}
	}
	$_POST = array(
		PostMetabox::NONCE_FIELD => wp_create_nonce( PostMetabox::NONCE_ACTION ),
		PostMetabox::INPUT       => array(
			$k_material => 'Oak',
			$k_msrp     => '$12',
			$k_notes    => "Line one\nLine two",
			$k_boxed    => 'In a box',
			$k_photo    => (string) $img1,
			$k_link     => 'https://example.com/guide',
			$k_specs    => array(
				array( $spec_subs['spec_name'] => 'Weight', $spec_subs['spec_value'] => '2 kg' ),
				array( $spec_subs['spec_name'] => 'Width', $spec_subs['spec_value'] => '30 cm' ),
			),
		),
	);
	$box->save( $simple_id, get_post( $simple_id ) );
	$_POST = array();
	t7( 'fields of every placement are saved with the product', 'Oak' === get_post_meta( $simple_id, 'nt7_material', true ) && '$12' === get_post_meta( $simple_id, 'nt7_msrp', true ) && "Line one\nLine two" === get_post_meta( $simple_id, 'nt7_notes', true ) && 'In a box' === get_post_meta( $simple_id, 'nt7_boxed', true ) );
	t7( 'the repeater is stored in the ACF layout', '2' === (string) get_post_meta( $simple_id, 'nt7_specs', true ) && 'Weight' === get_post_meta( $simple_id, 'nt7_specs_0_spec_name', true ) && '30 cm' === get_post_meta( $simple_id, 'nt7_specs_1_spec_value', true ) );
	t7( 'the API reads them back', 'Oak' === nsol_get_field( 'nt7_material', $simple_id ) && 2 === count( nsol_get_field( 'nt7_specs', $simple_id ) ) && $img1 === nsol_get_field( 'nt7_photo', $simple_id )['ID'] );
	$_POST = array( PostMetabox::NONCE_FIELD => 'bogus', PostMetabox::INPUT => array( $k_material => 'Hacked' ) );
	$box->save( $simple_id, get_post( $simple_id ) );
	$_POST = array();
	t7( 'a bad nonce saves nothing', 'Oak' === get_post_meta( $simple_id, 'nt7_material', true ) );

	// Fields that do not apply to a product are not written for it.
	t7( 'a tab group of another product type is not applied to the wrong product', null === $field_key( Registry::groups_for_context( $ctx_variable ), 'nt7_notes' ) );

	/* ============================ variations ============================ */
	$vparent = get_post( $variable_id );
	$vpost   = get_post( $variation_id );
	ob_start();
	do_action( 'woocommerce_product_after_variable_attributes', 0, array(), $vpost );
	$vhtml = ob_get_clean();
	t7( 'variation fields are printed inside the variation with their own input names', false !== strpos( $vhtml, 'NSOLTEST7 Variation' ) && false !== strpos( $vhtml, 'name="nsol_cf_variation[' . $variation_id . '][field_' ) && false === strpos( $vhtml, 'NSOLTEST7 General' ), substr( $vhtml, 0, 200 ) );
	ob_start();
	do_action( 'woocommerce_product_after_variable_attributes', 0, array(), get_post( $plain_id ) );
	$none = ob_get_clean();
	t7( 'a variation-like post that no group matches prints nothing extra', false === strpos( $none, 'NSOLTEST7 General' ) );

	$vgroups   = Registry::groups_for_context( ContextBuilder::for_variation( $variation_id ) );
	$k_vnote   = $field_key( $vgroups, 'nt7_var_note' );
	$k_vgtin   = $field_key( $vgroups, 'nt7_var_gtin' );
	$_POST = array( VariationScreen::INPUT => array( $variation_id => array( $k_vnote => 'Blue strap', $k_vgtin => '12345' ) ) );
	do_action( 'woocommerce_save_product_variation', $variation_id, 0 );
	$_POST = array();
	t7( 'WooCommerce\'s variation save stores the variation fields', 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ) && '12345' === get_post_meta( $variation_id, 'nt7_var_gtin', true ) );
	t7( 'variation values read back through the API', 'Blue strap' === nsol_get_field( 'nt7_var_note', $variation_id ) );

	WC_Admin_Meta_Boxes::$meta_box_errors = array();
	$_POST = array( VariationScreen::INPUT => array( $variation_id => array( $k_vnote => '', $k_vgtin => 'new gtin' ) ) );
	do_action( 'woocommerce_save_product_variation', $variation_id, 0 );
	$_POST = array();
	t7( 'an invalid variation field is reported in WooCommerce\'s own error list', 1 === count( WC_Admin_Meta_Boxes::$meta_box_errors ) && false !== strpos( WC_Admin_Meta_Boxes::$meta_box_errors[0], (string) $variation_id ), wp_json_encode( WC_Admin_Meta_Boxes::$meta_box_errors ) );
	t7( 'the invalid field keeps its old value', 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ) );
	WC_Admin_Meta_Boxes::$meta_box_errors = array();

	$_POST = array();
	do_action( 'woocommerce_save_product_variation', $variation_id, 0 );
	t7( 'a variation whose fields were not on the form is left alone', 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ) && array() === WC_Admin_Meta_Boxes::$meta_box_errors );
	$_POST = array( VariationScreen::INPUT => array( $plain_id => array( $k_vnote => 'wrong id' ) ) );
	do_action( 'woocommerce_save_product_variation', $variation_id, 0 );
	$_POST = array();
	t7( 'input meant for another variation is not applied', 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ) && '' === (string) get_post_meta( $plain_id, 'nt7_var_note', true ) );

	wp_set_current_user( (int) $subscriber );
	$_POST = array( VariationScreen::INPUT => array( $variation_id => array( $k_vnote => 'Hacked' ) ) );
	do_action( 'woocommerce_save_product_variation', $variation_id, 0 );
	$_POST = array();
	wp_set_current_user( $admin );
	t7( 'a user who cannot edit the variation cannot change its fields', 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ) );

	/* ============================ product categories ============================ */
	$cat_key = $field_key( Registry::groups_for_context( ContextBuilder::for_term( 'product_cat', $child_id ) ), 'nt7_cat_color' );
	$tref    = new ReflectionClass( Nsol\CustomFields\Admin\Screens\TermScreen::class );
	$_POST   = array( $tref->getConstant( 'NONCE_FIELD' ) => wp_create_nonce( $tref->getConstant( 'NONCE_ACTION' ) ), 'nsol_cf' => array( $cat_key => 'teal' ) );
	$save    = new ReflectionMethod( Nsol\CustomFields\Admin\Screens\TermScreen::class, 'save' );
	$save->setAccessible( true );
	$save->invoke( new Nsol\CustomFields\Admin\Screens\TermScreen(), $child_id, 'product_cat' );
	$_POST = array();
	t7( 'product category fields save through the category screen', 'teal' === get_term_meta( $child_id, 'nt7_cat_color', true ) && 'teal' === nsol_get_field( 'nt7_cat_color', 'term_' . $child_id ) );

	/* ============================ shop page output ============================ */
	nsol_update_field( 'nt7_badge', 'Best <seller>', $simple_id );
	nsol_update_field( 'nt7_warranty', '2 years', $simple_id );
	$product_obj = wc_get_product( $simple_id );
	$rows = apply_filters( 'woocommerce_display_product_attributes', array(), $product_obj );
	$keys = array_keys( $rows );
	t7( 'additional information gets one row per field with a value', isset( $rows[ 'nsol_' . $k_material ] ) && 'Nt7 Material' === $rows[ 'nsol_' . $k_material ]['label'], wp_json_encode( $keys ) );
	t7( 'the row shows the stored value', 'Oak' === wp_strip_all_tags( $rows[ 'nsol_' . $k_material ]['value'] ?? '' ) );
	t7( 'an image field becomes an img tag, a repeater a table, a url a link', isset( $rows[ 'nsol_' . $k_photo ] ) && false !== strpos( $rows[ 'nsol_' . $k_photo ]['value'], '<img' ) && false !== strpos( $rows[ 'nsol_' . $k_specs ]['value'], '<table' ) && false !== strpos( $rows[ 'nsol_' . $k_specs ]['value'], '2 kg' ) && false !== strpos( $rows[ 'nsol_' . $k_link ]['value'], '<a href="https://example.com/guide"' ) );
	t7( 'password fields never reach the shop page', ! isset( $rows[ 'nsol_' . $field_key( $all_ctx_groups, 'nt7_secret' ) ] ) );
	t7( 'groups with another output place add no rows', ! isset( $rows[ 'nsol_' . $field_key( $all_ctx_groups, 'nt7_notes' ) ] ) && ! isset( $rows[ 'nsol_' . $field_key( $all_ctx_groups, 'nt7_warranty' ) ] ) );
	t7( 'empty fields are left out', array() === apply_filters( 'woocommerce_display_product_attributes', array(), wc_get_product( $plain_id ) ) );
	$kept = apply_filters( 'woocommerce_display_product_attributes', array( 'weight' => array( 'label' => 'Weight', 'value' => '1' ) ), $product_obj );
	t7( 'existing rows are kept', isset( $kept['weight'] ) );

	$shop_tabs = apply_filters( 'woocommerce_product_tabs', array() );
	t7( 'the Additional information tab is added when a group brings rows', isset( $shop_tabs['additional_information'] ) );
	t7( 'a group shown as a tab becomes a product tab', isset( $shop_tabs[ 'nsol_' . $g_tab['key'] ] ) && 'NSOLTEST7 Simple tab' === $shop_tabs[ 'nsol_' . $g_tab['key'] ]['title'] );
	ob_start();
	call_user_func( $shop_tabs[ 'nsol_' . $g_tab['key'] ]['callback'], 'x', array() );
	$tab_html = ob_get_clean();
	t7( 'the tab prints the group', false !== strpos( $tab_html, 'Line one' ) && false !== strpos( $tab_html, 'nsol-wc-group' ), $tab_html );

	$GLOBALS['product'] = $product_obj;
	ob_start();
	do_action( 'woocommerce_single_product_summary' );
	$summary = ob_get_clean();
	t7( 'a group shown after the summary is printed there, escaped', false !== strpos( $summary, 'Best &lt;seller&gt;' ) && false === strpos( $summary, '<seller>' ), substr( $summary, -200 ) );
	ob_start();
	do_action( 'woocommerce_after_add_to_cart_form' );
	$cart = ob_get_clean();
	t7( 'a group shown after the cart form is printed there', false !== strpos( $cart, '2 years' ) );
	$GLOBALS['post'] = get_post( $plain_id );
	setup_postdata( $GLOBALS['post'] );
	$GLOBALS['product'] = wc_get_product( $plain_id );
	ob_start();
	do_action( 'woocommerce_single_product_summary' );
	t7( 'a product the group does not apply to shows nothing of it', false === strpos( ob_get_clean(), 'nsol-wc-group' ) );
	$GLOBALS['post'] = $post;
	setup_postdata( $post );

	$html = nsol_get_group_html( $g_general['key'], $simple_id );
	t7( 'nsol_get_group_html returns a definition list of the values', false !== strpos( $html, '<dl' ) && false !== strpos( $html, 'Oak' ) && false !== strpos( $html, '<table' ) && false === strpos( $html, 'hunter' ) );
	t7( 'nsol_get_group_html is empty for an unknown group or an empty object', '' === nsol_get_group_html( 'group_nope_nope', $simple_id ) && '' === nsol_get_group_html( $g_general['key'], $plain_id ) );
	ob_start();
	nsol_the_group( $g_summary['key'], $simple_id );
	t7( 'nsol_the_group echoes it', false !== strpos( ob_get_clean(), 'Best &lt;seller&gt;' ) );

	// Display escaping and shapes.
	$text_field = array( 'type' => 'text', 'label' => 'x', 'name' => 'x', 'key' => 'field_x' );
	t7( 'Display escapes text', '&lt;b&gt;x&lt;/b&gt;' === Display::field_html( $text_field, '<b>x</b>' ) );
	t7( 'Display prints Yes / No for true-false', 'Yes' === Display::field_html( array( 'type' => 'true_false' ) + $text_field, true ) && 'No' === Display::field_html( array( 'type' => 'true_false' ) + $text_field, false ) );
	t7( 'Display links emails and refuses bad ones', false !== strpos( Display::field_html( array( 'type' => 'email' ) + $text_field, 'a@example.com' ), 'mailto:a@example.com' ) && '' === Display::field_html( array( 'type' => 'email' ) + $text_field, 'not an email' ) );
	t7( 'Display drops dangerous URLs', false === strpos( Display::field_html( array( 'type' => 'url' ) + $text_field, 'javascript:alert(1)' ), 'javascript' ) );
	t7( 'Display adds rel to links that open a new window', false !== strpos( Display::field_html( array( 'type' => 'link' ) + $text_field, array( 'url' => 'https://x.test', 'title' => 'X', 'target' => '_blank' ) ), 'noopener' ) );
	t7( 'Display swatches only valid colours', false !== strpos( Display::field_html( array( 'type' => 'color_picker' ) + $text_field, '#ff0000' ), 'background:#ff0000' ) && false === strpos( Display::field_html( array( 'type' => 'color_picker' ) + $text_field, 'red;x:y' ), 'style=' ) );
	$hook_seen = null;
	$filter    = static function ( $html, $field ) use ( &$hook_seen ) {
		$hook_seen = $field['name'];
		return '[' . $html . ']';
	};
	add_filter( 'nsol/field_html', $filter, 10, 2 );
	t7( 'the nsol/field_html filter can change a value\'s HTML', '[a]' === Display::field_html( $text_field, 'a' ) && 'x' === $hook_seen );
	remove_filter( 'nsol/field_html', $filter, 10 );

	/* ============================ WooCommerce REST API ============================ */
	$res = $rest( 'GET', '/wc/v3/products/' . $simple_id );
	$d   = $res->get_data();
	t7( 'the product response carries nsol_fields', 200 === $res->get_status() && isset( $d['nsol_fields'] ) && 'Oak' === ( (array) $d['nsol_fields'] )['nt7_material'], (string) $res->get_status() );
	$nf = (array) $d['nsol_fields'];
	t7( 'it uses the same field exposure rules (no passwords, formatted values)', ! array_key_exists( 'nt7_secret', $nf ) && 2 === count( $nf['nt7_specs'] ) && $img1 === (int) $nf['nt7_photo']['ID'] );
	t7( 'it carries only fields of groups that apply to the product', array_key_exists( 'nt7_notes', $nf ) && array_key_exists( 'nt7_badge', $nf ) && ! array_key_exists( 'nt7_var_note', $nf ) );
	$res = $rest( 'GET', '/wc/v3/products/' . $plain_id );
	$plain_fields = (array) $res->get_data()['nsol_fields'];
	t7( 'a product other groups do not apply to does not get their fields', ! array_key_exists( 'nt7_badge', $plain_fields ) && ! array_key_exists( 'nt7_var_note', $plain_fields ) && array_key_exists( 'nt7_notes', $plain_fields ), wp_json_encode( array_keys( $plain_fields ) ) );

	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'nsol_fields' => array( 'nt7_material' => 'Walnut', 'nt7_specs' => array( array( 'spec_name' => 'Height', 'spec_value' => '1 m' ) ) ) ) );
	t7( 'a product update stores nsol_fields', 200 === $res->get_status() && 'Walnut' === get_post_meta( $simple_id, 'nt7_material', true ) && 1 === count( nsol_get_field( 'nt7_specs', $simple_id ) ) && 'Height' === nsol_get_field( 'nt7_specs', $simple_id )[0]['spec_name'], (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	t7( 'and returns them', 'Walnut' === ( (array) $res->get_data()['nsol_fields'] )['nt7_material'] );

	$before_name = get_the_title( $simple_id );
	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'name' => 'NSOLTEST7 renamed', 'nsol_fields' => array( 'nt7_material' => 'Should not save', 'nt7_specs' => array( array( 'spec_value' => 'no name' ) ) ) ) );
	$e   = $res->get_data();
	t7( 'invalid fields reject the whole product update with 422 and per-field errors', 422 === $res->get_status() && isset( $e['data']['errors']['nt7_specs'] ), (string) $res->get_status() . wp_json_encode( $e ) );
	t7( 'nothing was saved: not the fields, not the product change', $before_name === get_the_title( $simple_id ) && 'Walnut' === get_post_meta( $simple_id, 'nt7_material', true ) );
	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'nsol_fields' => array( 'nt7_nope' => 1, 'nt7_secret' => 'x' ) ) );
	t7( 'unknown fields and password fields are refused', 400 === $res->get_status() && false !== strpos( wp_json_encode( $res->get_data() ), 'nt7_secret' ) && '' === (string) get_post_meta( $simple_id, 'nt7_secret', true ), (string) $res->get_status() );
	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'name' => 'NSOLTEST7 simple renamed' ) );
	t7( 'a product update without nsol_fields behaves as before', 200 === $res->get_status() && 'Walnut' === get_post_meta( $simple_id, 'nt7_material', true ) && 'NSOLTEST7 simple renamed' === get_the_title( $simple_id ) );

	$res = $rest( 'POST', '/wc/v3/products', array( 'name' => 'NSOLTEST7 created', 'type' => 'simple', 'regular_price' => '3', 'categories' => array( array( 'id' => $child_id ) ), 'nsol_fields' => array( 'nt7_material' => 'Pine', 'nt7_badge' => 'New', 'nt7_notes' => 'From REST' ) ) );
	$new_id = (int) ( $res->get_data()['id'] ?? 0 );
	$made['posts'][] = $new_id;
	t7( 'creating a product with nsol_fields stores them (groups matched by type and category)', 201 === $res->get_status() && 'Pine' === get_post_meta( $new_id, 'nt7_material', true ) && 'New' === get_post_meta( $new_id, 'nt7_badge', true ) && 'From REST' === get_post_meta( $new_id, 'nt7_notes', true ), (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	$count_before = (int) ( new WP_Query( array( 'post_type' => 'product', 's' => 'NSOLTEST7 rejected', 'post_status' => 'any', 'fields' => 'ids', 'no_found_rows' => false ) ) )->found_posts;
	$res = $rest( 'POST', '/wc/v3/products', array( 'name' => 'NSOLTEST7 rejected', 'type' => 'simple', 'regular_price' => '3', 'nsol_fields' => array( 'nt7_specs' => array( array( 'spec_value' => 'x' ) ) ) ) );
	$found = (int) ( new WP_Query( array( 'post_type' => 'product', 's' => 'NSOLTEST7 rejected', 'post_status' => 'any', 'fields' => 'ids' ) ) )->found_posts;
	t7( 'creating a product with invalid fields fails and creates nothing', 422 === $res->get_status() && $found === $count_before, (string) $res->get_status() . ' found ' . $found );
	$res = $rest( 'POST', '/wc/v3/products', array( 'name' => 'NSOLTEST7 simple type', 'type' => 'variable', 'nsol_fields' => array( 'nt7_notes' => 'simple only' ) ) );
	t7( 'a field of a group that does not apply to the new product type is refused', 400 === $res->get_status() && 0 === (int) ( new WP_Query( array( 'post_type' => 'product', 's' => 'NSOLTEST7 simple type', 'post_status' => 'any', 'fields' => 'ids' ) ) )->found_posts, (string) $res->get_status() );
	if ( 201 === $res->get_status() ) {
		$made['posts'][] = (int) $res->get_data()['id'];
	}

	$res = $rest( 'GET', "/wc/v3/products/$variable_id/variations/$variation_id" );
	t7( 'variations carry nsol_fields', 200 === $res->get_status() && 'Blue strap' === ( (array) ( $res->get_data()['nsol_fields'] ?? array() ) )['nt7_var_note'], (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	$res = $rest( 'PUT', "/wc/v3/products/$variable_id/variations/$variation_id", array( 'nsol_fields' => array( 'nt7_var_gtin' => '999' ) ) );
	t7( 'a variation update stores nsol_fields', 200 === $res->get_status() && '999' === get_post_meta( $variation_id, 'nt7_var_gtin', true ), (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	$res = $rest( 'PUT', "/wc/v3/products/$variable_id/variations/$variation_id", array( 'nsol_fields' => array( 'nt7_var_note' => '', 'nt7_var_gtin' => '000' ) ) );
	t7( 'an invalid variation field rejects the update', 422 === $res->get_status() && '999' === get_post_meta( $variation_id, 'nt7_var_gtin', true ) && 'Blue strap' === get_post_meta( $variation_id, 'nt7_var_note', true ), (string) $res->get_status() );

	$res = $rest( 'GET', '/wc/v3/products/categories/' . $child_id );
	t7( 'categories carry nsol_fields', 200 === $res->get_status() && 'teal' === ( (array) ( $res->get_data()['nsol_fields'] ?? array() ) )['nt7_cat_color'], (string) $res->get_status() );
	$res = $rest( 'PUT', '/wc/v3/products/categories/' . $child_id, array( 'nsol_fields' => array( 'nt7_cat_color' => 'navy' ) ) );
	t7( 'a category update stores nsol_fields', 200 === $res->get_status() && 'navy' === get_term_meta( $child_id, 'nt7_cat_color', true ), (string) $res->get_status() . wp_json_encode( $res->get_data() ) );
	$res = $rest( 'PUT', '/wc/v3/products/categories/' . $child_id, array( 'name' => 'NSOLTEST7 Child renamed', 'nsol_fields' => array( 'nt7_unknown' => 'x' ) ) );
	t7( 'invalid category fields reject the update before the category changes', 400 === $res->get_status() && 'NSOLTEST7 Child' === get_term( $child_id )->name && 'navy' === get_term_meta( $child_id, 'nt7_cat_color', true ), (string) $res->get_status() );
	$res = $rest( 'POST', '/wc/v3/products/categories', array( 'name' => 'NSOLTEST7 New cat', 'nsol_fields' => array( 'nt7_cat_color' => 'red' ) ) );
	if ( 201 === $res->get_status() ) {
		$made['terms'][] = (int) $res->get_data()['id'];
	}
	t7( 'a category can be created with nsol_fields', 201 === $res->get_status() && 'red' === get_term_meta( (int) ( $res->get_data()['id'] ?? 0 ), 'nt7_cat_color', true ), (string) $res->get_status() );

	wp_set_current_user( 0 );
	$res = $rest( 'GET', '/wc/v3/products/' . $simple_id );
	t7( 'WooCommerce\'s own access control still applies (anonymous is refused, no fields leak)', in_array( $res->get_status(), array( 401, 403 ), true ) && false === strpos( wp_json_encode( $res->get_data() ), 'Walnut' ), (string) $res->get_status() );
	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'nsol_fields' => array( 'nt7_material' => 'hack' ) ) );
	t7( 'anonymous writes are refused', in_array( $res->get_status(), array( 401, 403 ), true ) && 'Walnut' === get_post_meta( $simple_id, 'nt7_material', true ) );
	wp_set_current_user( (int) $subscriber );
	$res = $rest( 'PUT', '/wc/v3/products/' . $simple_id, array( 'nsol_fields' => array( 'nt7_material' => 'hack' ) ) );
	t7( 'a subscriber cannot write product fields', 403 === $res->get_status() && 'Walnut' === get_post_meta( $simple_id, 'nt7_material', true ), (string) $res->get_status() );
	wp_set_current_user( $admin );

	/* ============================ Elementor (stand-ins) ============================ */
	if ( class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) {
		echo "  NOTE: a real Elementor is loaded; the stand-in section is skipped.\n";
	} else {
		require_once $plugin_dir . '/tests/stubs-elementor.php';

		$def = $repo_opt->save( array( 'slug' => 'nt7-site', 'page_title' => 'NSOLTEST7 Site' ) );
		$made['defs'][] = (int) $def['id'];
		$g_opt = $make( array( 'title' => 'NSOLTEST7 Options', 'location' => $loc( 'options_page', '==', 'nt7-site' ), 'fields' => array( array( 'label' => 'Nt7 Tagline', 'type' => 'text' ) ) ) );
		$g_el  = $make( array(
			'title' => 'NSOLTEST7 Elementor', 'location' => $loc( 'post_type', '==', 'page' ),
			'fields' => array(
				array( 'label' => 'Nt7 E Text', 'type' => 'text' ),
				array( 'label' => 'Nt7 E Select', 'type' => 'select', 'choices' => "a : Alpha\nb : Beta", 'multiple' => true, 'return_format' => 'value' ),
				array( 'label' => 'Nt7 E Bool', 'type' => 'true_false' ),
				array( 'label' => 'Nt7 E Num', 'type' => 'number' ),
				array( 'label' => 'Nt7 E Color', 'type' => 'color_picker' ),
				array( 'label' => 'Nt7 E Url', 'type' => 'url' ),
				array( 'label' => 'Nt7 E Email', 'type' => 'email' ),
				array( 'label' => 'Nt7 E Link', 'type' => 'link' ),
				array( 'label' => 'Nt7 E Image', 'type' => 'image', 'return_format' => 'array' ),
				array( 'label' => 'Nt7 E File', 'type' => 'file', 'return_format' => 'array' ),
				array( 'label' => 'Nt7 E Gallery', 'type' => 'gallery' ),
				array( 'label' => 'Nt7 E Rel', 'type' => 'relationship', 'post_type' => array( 'page' ), 'return_format' => 'object' ),
				array( 'label' => 'Nt7 E Tax', 'type' => 'taxonomy', 'taxonomy' => 'product_cat', 'field_type' => 'checkbox', 'save_terms' => false, 'return_format' => 'object' ),
				array( 'label' => 'Nt7 E User', 'type' => 'user', 'return_format' => 'object' ),
				array( 'label' => 'Nt7 E Rep', 'type' => 'repeater', 'sub_fields' => array(
					array( 'label' => 'Rep Label', 'name' => 'rep_label', 'type' => 'text' ),
					array( 'label' => 'Rep Level', 'name' => 'rep_level', 'type' => 'select', 'choices' => "1 : Low\n2 : High" ),
				) ),
				array( 'label' => 'Nt7 E Flex', 'type' => 'flexible_content', 'layouts' => array(
					array( 'label' => 'Hero', 'name' => 'hero', 'sub_fields' => array( array( 'label' => 'Hero Head', 'name' => 'head', 'type' => 'text' ) ) ),
					array( 'label' => 'Text', 'name' => 'body_text', 'sub_fields' => array( array( 'label' => 'Body', 'name' => 'body', 'type' => 'text' ) ) ),
				) ),
				array( 'label' => 'Nt7 E Group', 'type' => 'group', 'sub_fields' => array( array( 'label' => 'City', 'type' => 'text' ) ) ),
				array( 'label' => 'Nt7 E Pass', 'type' => 'password' ),
			),
		) );
		Cache::flush();

		$other_page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'NSOLTEST7 related', 'post_status' => 'publish' ) );
		$made['posts'][] = $other_page;
		$author = $subscriber;
		wp_update_post( array( 'ID' => $page, 'post_author' => $author ) );
		nsol_update_field( 'nt7_e_text', 'Hello <b>world</b>', $page );
		nsol_update_field( 'nt7_e_select', array( 'a', 'b' ), $page );
		nsol_update_field( 'nt7_e_bool', 1, $page );
		nsol_update_field( 'nt7_e_num', 42, $page );
		nsol_update_field( 'nt7_e_color', '#112233', $page );
		nsol_update_field( 'nt7_e_url', 'https://example.com/a', $page );
		nsol_update_field( 'nt7_e_email', 'me@example.com', $page );
		nsol_update_field( 'nt7_e_link', array( 'url' => 'https://example.com/l', 'title' => 'Go there', 'target' => '' ), $page );
		nsol_update_field( 'nt7_e_image', $img1, $page );
		nsol_update_field( 'nt7_e_file', $doc, $page );
		nsol_update_field( 'nt7_e_gallery', array( $img2, $img1 ), $page );
		nsol_update_field( 'nt7_e_rel', array( $other_page, $simple_id ), $page );
		nsol_update_field( 'nt7_e_tax', array( $parent_id, $child_id ), $page );
		nsol_update_field( 'nt7_e_user', array( $subscriber ), $page );
		nsol_update_field( 'nt7_e_rep', array( array( 'rep_label' => 'First', 'rep_level' => '2' ), array( 'rep_label' => '<Second>', 'rep_level' => '1' ) ), $page );
		nsol_update_field( 'nt7_e_flex', array( array( 'acf_fc_layout' => 'hero', 'head' => 'Big' ), array( 'acf_fc_layout' => 'body_text', 'body' => 'Copy' ) ), $page );
		nsol_update_field( 'nt7_e_group', array( 'city' => 'Rome' ), $page );
		nsol_update_field( 'nt7_e_pass', 'hunter2', $page );
		nsol_update_option( 'nt7_tagline', 'Our tagline' );

		$GLOBALS['post'] = get_post( $page );
		setup_postdata( $GLOBALS['post'] );
		$gkey = static function ( string $name ) use ( $field_key ): string {
			$all = Registry::groups();
			$fk  = $field_key( $all, $name );
			return $fk . ':' . $name;
		};

		// Registration.
		$manager = new class() {
			public array $groups = array();
			public array $tags   = array();
			public function register_group( $name, $args ) {
				$this->groups[ $name ] = $args;
			}
			public function register( $tag ) {
				$this->tags[ $tag->get_name() ] = $tag;
			}
		};
		t7( 'the plugin hooks Elementor\'s dynamic tag registration', false !== has_action( 'elementor/dynamic_tags/register' ) );
		do_action( 'elementor/dynamic_tags/register', $manager );
		t7( 'the tags register under one group', array( 'nsol' ) === array_keys( $manager->groups ) && 'Nsol Custom Fields' === $manager->groups['nsol']['title'] );
		t7( 'all ten tags register', 10 === count( $manager->tags ) && array( 'nsol-text', 'nsol-number', 'nsol-color', 'nsol-url', 'nsol-image', 'nsol-gallery', 'nsol-relationship', 'nsol-user', 'nsol-taxonomy', 'nsol-repeater' ) === array_keys( $manager->tags ), implode( ',', array_keys( $manager->tags ) ) );
		$by = $manager->tags;
		t7( 'every tag is in the group and has a title and categories', ! array_filter( $by, static fn( $t ) => 'nsol' !== $t->get_group() || '' === $t->get_title() || ! $t->get_categories() ) );
		t7( 'categories match what each tag returns', array( 'text', 'post_meta' ) === $by['nsol-text']->get_categories() && array( 'url' ) === $by['nsol-url']->get_categories() && in_array( 'image', $by['nsol-image']->get_categories(), true ) && array( 'gallery' ) === $by['nsol-gallery']->get_categories() && array( 'number' ) === $by['nsol-number']->get_categories() && array( 'color' ) === $by['nsol-color']->get_categories() );
		t7( 'the panel shows the chosen field', 'key' === $by['nsol-text']->get_panel_template_setting_key() );

		// Controls.
		$controls = $by['nsol-text']->expose_controls();
		$offered  = array_merge( ...array_map( static fn( $g ) => array_keys( $g['options'] ), $controls['key']['groups'] ) );
		t7( 'the text tag offers text-like fields grouped by field group', in_array( $gkey( 'nt7_e_text' ), $offered, true ) && in_array( $gkey( 'nt7_e_select' ), $offered, true ) && in_array( $gkey( 'nt7_e_rel' ), $offered, true ) );
		t7( 'it does not offer images, galleries or containers', ! in_array( $gkey( 'nt7_e_image' ), $offered, true ) && ! in_array( $gkey( 'nt7_e_gallery' ), $offered, true ) && ! in_array( $gkey( 'nt7_e_rep' ), $offered, true ) );
		t7( 'password fields are not offered by any tag', ! array_filter( $by, static function ( $tag ) use ( $gkey ) {
			$c = $tag->expose_controls();
			$all = isset( $c['key']['groups'] ) ? array_merge( array(), ...array_map( static fn( $g ) => array_keys( $g['options'] ), $c['key']['groups'] ) ) : array();
			return in_array( $gkey( 'nt7_e_pass' ), $all, true ) || in_array( $gkey( 'nt7_secret' ), $all, true );
		} ) );
		t7( 'options page fields are offered with an options prefix and a labelled group', (bool) array_filter( $controls['key']['groups'], static fn( $g ) => false !== strpos( $g['label'], 'options page' ) && array_filter( array_keys( $g['options'] ), static fn( $k ) => 0 === strpos( $k, 'option:' ) ) ) );
		t7( 'a source control chooses current object or the post author', isset( $controls['source']['options']['auto'], $controls['source']['options']['author'] ) );
		$img_controls = $by['nsol-image']->expose_controls();
		t7( 'the image tag offers images, galleries and files', (bool) array_filter( $img_controls['key']['groups'], static fn( $g ) => isset( $g['options'][ $gkey( 'nt7_e_image' ) ] ) && isset( $g['options'][ $gkey( 'nt7_e_gallery' ) ] ) && isset( $g['options'][ $gkey( 'nt7_e_file' ) ] ) ) );

		$tag = static function ( string $name, array $settings ) use ( $manager ) {
			$class = get_class( $manager->tags[ $name ] );
			return new $class( array( 'settings' => $settings ) );
		};
		$render = static function ( $t ): string {
			ob_start();
			$t->render();
			return ob_get_clean();
		};

		// Text tag.
		t7( 'text: plain text is escaped', 'Hello &lt;b&gt;world&lt;/b&gt;' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_text' ) ) ) ) );
		t7( 'text: choices print their labels, in order', 'Alpha, Beta' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_select' ) ) ) ) );
		t7( 'text: true/false prints Yes', 'Yes' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_bool' ) ) ) ) );
		t7( 'text: a link prints its title', 'Go there' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_link' ) ) ) ) );
		t7( 'text: a relationship prints the titles', 'NSOLTEST7 related, NSOLTEST7 simple renamed' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_rel' ) ) ) ), $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_rel' ) ) ) ) );
		t7( 'text: an unknown field or an empty setting prints nothing', '' === $render( $tag( 'nsol-text', array( 'key' => 'field_nope:nope' ) ) ) && '' === $render( $tag( 'nsol-text', array() ) ) );
		t7( 'text: reading from the post author finds nothing the author has not saved', '' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_text' ), 'source' => 'author' ) ) ) );
		t7( 'text: the field is also found by name when its key changed', 'Hello &lt;b&gt;world&lt;/b&gt;' === $render( $tag( 'nsol-text', array( 'key' => 'field_gone:nt7_e_text' ) ) ) );

		// Source = author: reads the author's user fields, not the post's.
		t7( 'author source resolves to the post author', Source::ref_for( 'author', false, Source::current_env() ) == new ObjectRef( ObjectRef::USER, $author ) );
		t7( 'the current page environment is the post in the loop', (int) $page === Source::current_env()['post_id'] && $author === Source::current_env()['post_author'] );

		// Number, colour.
		t7( 'number: returns a number', 42 === $tag( 'nsol-number', array( 'key' => $gkey( 'nt7_e_num' ) ) )->get_value() );
		t7( 'number: a non-numeric field gives an empty value', '' === $tag( 'nsol-number', array( 'key' => $gkey( 'nt7_e_text' ) ) )->get_value() );
		t7( 'color: returns the hex colour', '#112233' === $tag( 'nsol-color', array( 'key' => $gkey( 'nt7_e_color' ) ) )->get_value() );
		t7( 'color: a text field is not a colour', '' === $tag( 'nsol-color', array( 'key' => $gkey( 'nt7_e_text' ) ) )->get_value() );

		// URL.
		t7( 'url: url field', 'https://example.com/a' === $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_url' ) ) )->get_value() );
		t7( 'url: email field becomes mailto', 'mailto:me@example.com' === $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_email' ) ) )->get_value() );
		t7( 'url: link field', 'https://example.com/l' === $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_link' ) ) )->get_value() );
		t7( 'url: file field', str_starts_with( $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_file' ) ) )->get_value(), 'http' ) && str_ends_with( $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_file' ) ) )->get_value(), '.txt' ) );
		t7( 'url: a related post gives its permalink', get_permalink( $other_page ) === $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_rel' ) ) )->get_value() );
		update_post_meta( $page, 'nt7_e_url', 'javascript:alert(1)' );
		t7( 'url: dangerous schemes are dropped', '' === $tag( 'nsol-url', array( 'key' => $gkey( 'nt7_e_url' ) ) )->get_value() );
		update_post_meta( $page, 'nt7_e_url', 'https://example.com/a' );

		// Image, gallery.
		$img = $tag( 'nsol-image', array( 'key' => $gkey( 'nt7_e_image' ) ) )->get_value();
		t7( 'image: id and url', $img1 === $img['id'] && str_starts_with( $img['url'], 'http' ), wp_json_encode( $img ) );
		$gal1 = $tag( 'nsol-image', array( 'key' => $gkey( 'nt7_e_gallery' ) ) )->get_value();
		t7( 'image: a gallery gives its first image', $img2 === $gal1['id'] );
		t7( 'image: a file that is not an image gives nothing', array( 'id' => 0, 'url' => '' ) === $tag( 'nsol-image', array( 'key' => $gkey( 'nt7_e_file' ) ) )->get_value() );
		t7( 'image: an empty field gives nothing', array( 'id' => 0, 'url' => '' ) === $tag( 'nsol-image', array( 'key' => 'field_nope:nope' ) )->get_value() );
		$gallery = $tag( 'nsol-gallery', array( 'key' => $gkey( 'nt7_e_gallery' ) ) )->get_value();
		t7( 'gallery: ids and urls in order', 2 === count( $gallery ) && $img2 === $gallery[0]['id'] && $img1 === $gallery[1]['id'] && str_starts_with( $gallery[0]['url'], 'http' ) );
		t7( 'gallery: nothing when the field is empty', array() === $tag( 'nsol-gallery', array( 'key' => 'field_nope:nope' ) )->get_value() );

		// Relationship, taxonomy, user.
		$rel = $render( $tag( 'nsol-relationship', array( 'key' => $gkey( 'nt7_e_rel' ), 'links' => 'yes', 'separator' => ' | ' ) ) );
		t7( 'relationship: links, own separator, escaped', false !== strpos( $rel, '<a href="' . esc_url( get_permalink( $other_page ) ) . '">NSOLTEST7 related</a> | <a' ), $rel );
		t7( 'relationship: titles only without links', false === strpos( $render( $tag( 'nsol-relationship', array( 'key' => $gkey( 'nt7_e_rel' ) ) ) ), '<a' ) );
		t7( 'relationship: the separator is escaped', false === strpos( $render( $tag( 'nsol-relationship', array( 'key' => $gkey( 'nt7_e_rel' ), 'separator' => '<script>' ) ) ), '<script>' ) );
		$terms_html = $render( $tag( 'nsol-taxonomy', array( 'key' => $gkey( 'nt7_e_tax' ), 'links' => 'yes' ) ) );
		t7( 'taxonomy: term names as links', false !== strpos( $terms_html, 'NSOLTEST7 Parent' ) && false !== strpos( $terms_html, 'NSOLTEST7 Child' ) && false !== strpos( $terms_html, '<a href=' ), $terms_html );
		t7( 'taxonomy: names only by default', false === strpos( $render( $tag( 'nsol-taxonomy', array( 'key' => $gkey( 'nt7_e_tax' ) ) ) ), '<a' ) );
		$sub_user = get_userdata( $subscriber );
		t7( 'user: display name by default', esc_html( $sub_user->display_name ) === $render( $tag( 'nsol-user', array( 'key' => $gkey( 'nt7_e_user' ) ) ) ) );
		update_user_meta( $subscriber, 'description', 'Bio <i>text</i>' );
		t7( 'user: a chosen public property, escaped', 'Bio &lt;i&gt;text&lt;/i&gt;' === $render( $tag( 'nsol-user', array( 'key' => $gkey( 'nt7_e_user' ), 'property' => 'description' ) ) ) );
		t7( 'user: an email address or password hash cannot be asked for', '' === $render( $tag( 'nsol-user', array( 'key' => $gkey( 'nt7_e_user' ), 'property' => 'user_email' ) ) ) && '' === $render( $tag( 'nsol-user', array( 'key' => $gkey( 'nt7_e_user' ), 'property' => 'user_pass' ) ) ) );

		// Repeater, flexible, group.
		t7( 'repeater: a sub field of a row', 'First' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'sub_field' => 'rep_label', 'row' => 1 ) ) ) );
		t7( 'repeater: another row, escaped', '&lt;Second&gt;' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'sub_field' => 'rep_label', 'row' => 2 ) ) ) );
		t7( 'repeater: sub fields are shown by their own type (choice labels)', 'High' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'sub_field' => 'rep_level', 'row' => 1 ) ) ) );
		t7( 'repeater: the number of rows', '2' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'output' => 'count' ) ) ) );
		t7( 'repeater: a missing row or sub field prints nothing', '' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'sub_field' => 'rep_label', 'row' => 9 ) ) ) && '' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_rep' ), 'sub_field' => 'nope', 'row' => 1 ) ) ) );
		t7( 'flexible content: a sub field of a row in its layout', 'Big' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_flex' ), 'sub_field' => 'head', 'row' => 1 ) ) ) && 'Copy' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_flex' ), 'sub_field' => 'body', 'row' => 2 ) ) ) );
		t7( 'group: a sub field', 'Rome' === $render( $tag( 'nsol-repeater', array( 'key' => $gkey( 'nt7_e_group' ), 'sub_field' => 'city' ) ) ) );

		// Options.
		$opt_key = 'option:' . $field_key( Registry::groups(), 'nt7_tagline' ) . ':nt7_tagline';
		t7( 'options: a field marked as an options page field reads the options page', 'Our tagline' === $render( $tag( 'nsol-text', array( 'key' => $opt_key ) ) ) );
		t7( 'options: the same field does not read the current post', '' === $render( $tag( 'nsol-text', array( 'key' => $field_key( Registry::groups(), 'nt7_tagline' ) . ':nt7_tagline' ) ) ) );

		// Terms and authors archives resolve through the same reader.
		$term_read = Source::read( array( 'key' => $gkey( 'nt7_cat_color' ) ), array( 'term_id' => $child_id ) );
		t7( 'archives: a term archive reads the term\'s fields', null !== $term_read && 'navy' === $term_read['value'] );
		nsol_update_field( 'nt7_e_text', 'Author level value', 'user_' . $author );
		$author_read = Source::read( array( 'key' => $gkey( 'nt7_e_text' ) ), array( 'author_id' => $author ) );
		t7( 'archives: an author archive reads the user\'s fields', null !== $author_read && 'Author level value' === $author_read['value'] );
		t7( 'the "post author" source reads the author\'s fields from a post', 'Author level value' === $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_text' ), 'source' => 'author' ) ) ) );

		// Output is escaped in every text path, for every field.
		nsol_update_field( 'nt7_e_text', '<img src=x onerror=alert(1)>', $page );
		t7( 'nothing a tag prints can carry markup from a text field', false === strpos( $render( $tag( 'nsol-text', array( 'key' => $gkey( 'nt7_e_text' ) ) ) ), '<img' ) );
		$GLOBALS['post'] = $post;
		setup_postdata( $post );
	}

	t7( 'no PHP warnings or notices came from the plugin', array() === $php_issues, implode( ' | ', array_slice( $php_issues, 0, 5 ) ) );
} catch ( Throwable $e ) {
	t7( 'smoke test ran without an uncaught error', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	restore_error_handler();
	$_POST = array();
	unset( $GLOBALS['post'], $GLOBALS['product'] );
	wp_set_current_user( $admin );

	foreach ( array_unique( $made['posts'] ) as $pid ) {
		if ( $pid ) {
			foreach ( get_children( array( 'post_parent' => (int) $pid, 'post_type' => 'product_variation', 'fields' => 'ids', 'post_status' => 'any' ) ) as $child ) {
				wp_delete_post( (int) $child, true );
			}
			wp_delete_post( (int) $pid, true );
		}
	}
	foreach ( $made['attach'] as $aid ) {
		wp_delete_attachment( (int) $aid, true );
	}
	foreach ( array_unique( $made['terms'] ) as $tid ) {
		wp_delete_term( (int) $tid, 'product_cat' );
	}
	foreach ( $made['groups'] as $gid ) {
		if ( $gid ) {
			$groups->delete( (int) $gid );
		}
	}
	foreach ( $made['defs'] as $did ) {
		$repo_opt->delete( (int) $did );
	}
	foreach ( get_posts( array( 'post_type' => array( PostTypes::FIELD_GROUP, PostTypes::FIELD, PostTypes::OPTIONS_PAGE ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => 'NSOLTEST7' ) ) as $leftover ) {
		wp_delete_post( $leftover, true );
	}
	$sweep();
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
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'nsol\\_opt\\_%nt7\\_%'" ); // phpcs:ignore WordPress.DB
	Cache::flush();
	Registry::reset();
}

global $wpdb;
$left = array(
	'posts'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE '%NSOLTEST7%'" ), // phpcs:ignore WordPress.DB
	'terms'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE name LIKE '%NSOLTEST7%'" ), // phpcs:ignore WordPress.DB
	'options' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%nt7%'" ), // phpcs:ignore WordPress.DB
	'users'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'nsoltest7%'" ), // phpcs:ignore WordPress.DB
	'meta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '%nt7\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE 'nt7\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '%nt7\\_%'" ), // phpcs:ignore WordPress.DB
);
foreach ( $left as $what => $n ) {
	t7( "cleanup left no $what", 0 === $n, (string) $n );
}

$res = $GLOBALS['t7'];
echo sprintf( "Phase 7 smoke: %d passed, %d failed\n", $res['pass'], count( $res['fail'] ) );
if ( $res['fail'] ) {
	echo "Failures:\n - " . implode( "\n - ", $res['fail'] ) . "\n";
	exit( 1 );
}
