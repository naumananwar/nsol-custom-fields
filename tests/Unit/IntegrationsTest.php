<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Integrations\Elementor\Source;
use Nsol\CustomFields\Location\Rules\WcProductCatRule;
use Nsol\CustomFields\Location\Rules\WcProductTypeRule;
use Nsol\CustomFields\Location\Rules\WcVariationCatRule;
use Nsol\CustomFields\Location\Rules\WcVariationRule;
use Nsol\CustomFields\Storage\GroupNormalizer;
use Nsol\CustomFields\Storage\ObjectRef;
use PHPUnit\Framework\TestCase;

final class IntegrationsTest extends TestCase {

	/* ------------------------------------------------------------------ Elementor source */

	public function test_field_setting_is_split_into_key_name_and_options_flag(): void {
		$this->assertSame( array( 'key' => 'field_abc', 'name' => 'subtitle', 'option' => false ), Source::parse_setting( 'field_abc:subtitle' ) );
		$this->assertSame( array( 'key' => 'field_abc', 'name' => 'tagline', 'option' => true ), Source::parse_setting( 'option:field_abc:tagline' ) );
		$this->assertSame( array( 'key' => '', 'name' => '', 'option' => false ), Source::parse_setting( '' ) );
		$this->assertSame( array( 'key' => 'field_x', 'name' => 'a:b', 'option' => false ), Source::parse_setting( 'field_x:a:b' ), 'only the first colon separates' );
	}

	public function test_the_object_a_tag_reads_from(): void {
		$page = array( 'post_id' => 7, 'post_author' => 3 );
		$this->assertEquals( new ObjectRef( ObjectRef::POST, 7 ), Source::ref_for( 'auto', false, $page ) );
		$this->assertEquals( new ObjectRef( ObjectRef::USER, 3 ), Source::ref_for( 'author', false, $page ), 'the post author' );
		$this->assertEquals( new ObjectRef( ObjectRef::OPTION ), Source::ref_for( 'auto', true, $page ), 'an options page field always reads options' );
		$this->assertEquals( new ObjectRef( ObjectRef::OPTION ), Source::ref_for( 'author', true, $page ) );
		$this->assertEquals( new ObjectRef( ObjectRef::TERM, 12 ), Source::ref_for( 'auto', false, array( 'term_id' => 12 ) ), 'a term archive' );
		$this->assertEquals( new ObjectRef( ObjectRef::USER, 5 ), Source::ref_for( 'auto', false, array( 'author_id' => 5 ) ), 'an author archive' );
		$this->assertEquals( new ObjectRef( ObjectRef::POST, 7 ), Source::ref_for( 'auto', false, array( 'post_id' => 7, 'author_id' => 5 ) ), 'a post in the loop wins over the archive author' );
		$this->assertNull( Source::ref_for( 'auto', false, array() ), 'nothing to read from' );
		$this->assertNull( Source::ref_for( 'author', false, array( 'post_id' => 7 ) ), 'no author known' );
	}

	public function test_numbers_and_colors_are_validated(): void {
		$this->assertSame( 5, Source::number( '5' ) );
		$this->assertSame( 2.5, Source::number( '2.5' ) );
		$this->assertSame( 0, Source::number( 0 ) );
		$this->assertSame( '', Source::number( 'abc' ) );
		$this->assertSame( '', Source::number( null ) );
		$this->assertSame( '', Source::number( array( 1 ) ) );
		$this->assertSame( '#ff0000', Source::color( '#ff0000' ) );
		$this->assertSame( '', Source::color( 'red; background:url(x)' ) );
		$this->assertSame( '', Source::color( null ) );
	}

	public function test_a_user_tag_can_only_ask_for_public_properties(): void {
		foreach ( array( 'user_email', 'user_pass', 'user_login', 'ID', 'roles', '' ) as $private ) {
			$this->assertSame( '', Source::user( 1, $private ), $private );
			$this->assertNotContains( $private, Source::USER_PROPERTIES );
		}
	}

	public function test_no_tag_offers_password_fields(): void {
		foreach ( array( Source::TEXT_TYPES, Source::NUMBER_TYPES, Source::COLOR_TYPES, Source::URL_TYPES, Source::IMAGE_TYPES, Source::GALLERY_TYPES, Source::RELATION_TYPES, Source::USER_TYPES, Source::TAXONOMY_TYPES, Source::REPEATER_TYPES ) as $types ) {
			$this->assertNotContains( 'password', $types );
		}
	}

	/* ------------------------------------------------------------------ WooCommerce rules */

	public function test_product_rules_only_speak_about_products(): void {
		$type = new WcProductTypeRule();
		$cat  = new WcProductCatRule();

		$product = array( 'screen' => 'post', 'post_type' => 'product', 'wc_product_type' => 'variable', 'wc_product_cats' => array( '5', '9' ) );
		$this->assertTrue( $type->matches( '==', 'variable', $product ) );
		$this->assertFalse( $type->matches( '==', 'simple', $product ) );
		$this->assertTrue( $type->matches( '!=', 'simple', $product ) );
		$this->assertTrue( $type->matches( '==', 'all', $product ) );
		$this->assertTrue( $cat->matches( '==', '9', $product ) );
		$this->assertFalse( $cat->matches( '==', '1', $product ) );
		$this->assertTrue( $cat->matches( '!=', '1', $product ) );

		// An ordinary post or page is not a product: "is not" must not match it.
		$page = array( 'screen' => 'post', 'post_type' => 'page' );
		$this->assertFalse( $type->matches( '!=', 'variable', $page ) );
		$this->assertFalse( $type->matches( '==', 'all', $page ) );
		$this->assertFalse( $cat->matches( '!=', '9', $page ) );
		foreach ( array( 'user', 'term', 'comment', 'options_page', 'block' ) as $screen ) {
			$this->assertFalse( $type->matches( '!=', 'x', array( 'screen' => $screen ) ), $screen );
		}
	}

	public function test_variation_rule_and_the_category_rule_on_the_variation_screen(): void {
		$variation = new WcVariationRule();
		$ctx       = array( 'screen' => 'wc_variation', 'wc_variation' => array( 'all', 'variable' ), 'wc_variation_cats' => array( '5' ) );
		$this->assertTrue( $variation->matches( '==', 'all', $ctx ) );
		$this->assertTrue( $variation->matches( '==', 'variable', $ctx ) );
		$this->assertFalse( $variation->matches( '==', 'variable-subscription', $ctx ) );
		$this->assertTrue( $variation->matches( '!=', 'variable-subscription', $ctx ) );
		$vcat = new WcVariationCatRule();
		$this->assertTrue( $vcat->matches( '==', '5', $ctx ), 'the parent product\'s categories apply to its variations through their own rule' );
		$this->assertFalse( $vcat->matches( '==', '6', $ctx ) );
		$this->assertTrue( $vcat->matches( '!=', '6', $ctx ) );
		$this->assertFalse( ( new WcProductCatRule() )->matches( '==', '5', $ctx + array( 'wc_product_cats' => array( '5' ) ) ), 'the product category rule never speaks about a variation' );
		$this->assertFalse( ( new WcProductCatRule() )->matches( '!=', '6', $ctx + array( 'wc_product_cats' => array( '5' ) ) ) );
		$this->assertFalse( $vcat->matches( '==', '5', array( 'screen' => 'post', 'post_type' => 'product', 'wc_variation_cats' => array( '5' ) ) ), 'and the variation rule never speaks about a product' );

		// Variation rules do not leak onto product screens, and product type rules not onto variations.
		$this->assertFalse( $variation->matches( '==', 'all', array( 'screen' => 'post', 'post_type' => 'product' ) ) );
		$this->assertFalse( ( new WcProductTypeRule() )->matches( '==', 'variable', $ctx ) );
		$this->assertFalse( $variation->matches( '==', 'all', array( 'screen' => 'wc_variation', 'wc_variation' => array() ) ) );
	}

	/* ------------------------------------------------------------------ group settings */

	private function group( array $over = array() ) {
		return ( new GroupNormalizer() )->normalize(
			array_merge(
				array( 'key' => 'group_wc1', 'title' => 'T', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'product' ) ) ), 'fields' => array() ),
				$over
			)
		);
	}

	public function test_woocommerce_settings_default_and_validate(): void {
		$g = $this->group();
		$this->assertSame( 'metabox', $g['wc_panel'] );
		$this->assertSame( 'none', $g['wc_output'] );

		foreach ( GroupNormalizer::WC_PANELS as $panel ) {
			$this->assertSame( $panel, $this->group( array( 'wc_panel' => $panel ) )['wc_panel'] );
		}
		foreach ( GroupNormalizer::WC_OUTPUTS as $output ) {
			$this->assertSame( $output, $this->group( array( 'wc_output' => $output ) )['wc_output'] );
		}
		$bad = $this->group( array( 'wc_panel' => 'hacked', 'wc_output' => '<script>' ) );
		$this->assertSame( 'metabox', $bad['wc_panel'] );
		$this->assertSame( 'none', $bad['wc_output'] );
	}
}
