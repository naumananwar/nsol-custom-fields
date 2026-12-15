<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Fields\Types\ButtonGroupField;
use Nsol\CustomFields\Fields\Types\CheckboxField;
use Nsol\CustomFields\Fields\Types\ColorPickerField;
use Nsol\CustomFields\Fields\Types\DatePickerField;
use Nsol\CustomFields\Fields\Types\DateTimePickerField;
use Nsol\CustomFields\Fields\Types\EmailField;
use Nsol\CustomFields\Fields\Types\GoogleMapField;
use Nsol\CustomFields\Fields\Types\LinkField;
use Nsol\CustomFields\Fields\Types\MessageField;
use Nsol\CustomFields\Fields\Types\PasswordField;
use Nsol\CustomFields\Fields\Types\RadioField;
use Nsol\CustomFields\Fields\Types\RangeField;
use Nsol\CustomFields\Fields\Types\SelectField;
use Nsol\CustomFields\Fields\Types\TabField;
use Nsol\CustomFields\Fields\Types\TimePickerField;
use Nsol\CustomFields\Fields\Types\TrueFalseField;
use Nsol\CustomFields\Fields\Types\UrlField;
use PHPUnit\Framework\TestCase;

final class NewFieldTypesTest extends TestCase {

	private function f( array $over = array() ): array {
		return $over + array( 'label' => 'Field', 'required' => false );
	}

	public function test_every_registered_type_has_unique_slug_label_icon_and_valid_defaults(): void {
		$slugs = array();
		foreach ( FieldTypeRegistry::instance()->all() as $slug => $type ) {
			$this->assertSame( $slug, $type->type() );
			$this->assertNotSame( '', $type->label(), $slug );
			$this->assertStringStartsWith( 'dashicons-', $type->icon(), $slug );
			$this->assertContains( $type->category(), array( 'basic', 'content', 'relational', 'advanced', 'layout' ), $slug );
			$this->assertArrayNotHasKey( $slug, $slugs );
			$slugs[ $slug ] = true;

			// Sanitising its own defaults must be stable (idempotent) and keep every default key.
			$defaults  = $type->defaults();
			$sanitised = $type->sanitize_settings( $defaults );
			$this->assertSame( array_keys( $defaults ), array_keys( $sanitised ), $slug );
			$this->assertSame( $sanitised, $type->sanitize_settings( $sanitised ), $slug . ' is idempotent' );
		}
		$this->assertCount( 35, $slugs );
	}

	public function test_sanitise_settings_drops_unknown_keys_for_every_type(): void {
		foreach ( FieldTypeRegistry::instance()->all() as $slug => $type ) {
			$this->assertArrayNotHasKey( 'evil', $type->sanitize_settings( array( 'evil' => 'x' ) ), $slug );
		}
	}

	public function test_presentational_types_store_nothing(): void {
		foreach ( array( 'message', 'tab', 'accordion', 'clone' ) as $slug ) {
			$this->assertFalse( FieldTypeRegistry::instance()->get( $slug )->stores_value(), $slug );
		}
		$this->assertFalse( ( new TabField() )->show_label() );
		$this->assertTrue( ( new MessageField() )->show_label() );
		$this->assertFalse( ( new MessageField() )->supports( 'required' ) );
	}

	/* ---------------- email / url / password ---------------- */

	public function test_email(): void {
		$t = new EmailField();
		$this->assertSame( 'a@b.co', $t->sanitize( ' a@b.co ', $this->f() ) );
		$this->assertSame( 'not an email', $t->sanitize( 'not an email', $this->f() ), 'invalid input is kept so it can be reported, not erased' );
		$this->assertIsString( $t->validate( $t->sanitize( 'not an email', $this->f() ), $this->f() ) );
		$this->assertTrue( $t->validate( 'a@b.co', $this->f() ) );
		$this->assertTrue( $t->validate( '', $this->f() ) );
		$this->assertIsString( $t->validate( 'bad', $this->f() ) );
		$this->assertIsString( $t->validate( '', $this->f( array( 'required' => true ) ) ) );
	}

	public function test_url(): void {
		$t = new UrlField();
		$this->assertTrue( UrlField::is_valid_url( 'https://example.com/a?b=1' ) );
		$this->assertTrue( UrlField::is_valid_url( '/relative/path' ) );
		$this->assertTrue( UrlField::is_valid_url( 'mailto:a@b.co' ) );
		$this->assertFalse( UrlField::is_valid_url( 'javascript:alert(1)' ) );
		$this->assertFalse( UrlField::is_valid_url( 'example.com' ) );
		$this->assertIsString( $t->validate( $t->sanitize( 'javascript:alert(1)', $this->f() ), $this->f() ), 'dangerous scheme is rejected, never stored' );
		$this->assertIsString( $t->validate( $t->sanitize( 'javascript://%0Aalert(1)', $this->f() ), $this->f() ) );
		$this->assertFalse( UrlField::is_acceptable( 'javascript://example.com/%0Aalert(1)' ) );
		$this->assertIsString( $t->validate( 'example.com', $this->f() ) );
		$this->assertTrue( $t->validate( 'https://example.com', $this->f() ) );
	}

	public function test_password_keeps_the_value_untouched(): void {
		$t = new PasswordField();
		$this->assertSame( ' p@ss "w0rd" <b> ', $t->sanitize( " p@ss \"w0rd\" <b> \0", $this->f() ) );
		$this->assertFalse( $t->supports( 'default_value' ) );
	}

	/* ---------------- range ---------------- */

	public function test_range(): void {
		$t     = new RangeField();
		$field = $this->f( $t->sanitize_settings( array( 'min' => 10, 'max' => 20, 'step' => 2 ) ) );
		$this->assertTrue( $t->validate( 12, $field ) );
		$this->assertIsString( $t->validate( 9, $field ) );
		$this->assertIsString( $t->validate( 21, $field ) );
		$this->assertIsString( $t->validate( 'abc', $field ) );
		$this->assertSame( 15, $t->sanitize( ' 15 ', $field ) );
	}

	public function test_range_settings_are_repaired(): void {
		$t = new RangeField();
		$s = $t->sanitize_settings( array( 'min' => 50, 'max' => 10, 'step' => -3 ) );
		$this->assertSame( array( 10, 50, 1 ), array( $s['min'], $s['max'], $s['step'] ) );
		$s = $t->sanitize_settings( array() );
		$this->assertSame( array( 0, 100, 1 ), array( $s['min'], $s['max'], $s['step'] ) );
	}

	/* ---------------- true / false ---------------- */

	public function test_true_false(): void {
		$t = new TrueFalseField();
		foreach ( array( '1', 1, 'true', 'on', 'yes', true ) as $truthy ) {
			$this->assertSame( 1, $t->sanitize( $truthy, array() ), var_export( $truthy, true ) );
		}
		foreach ( array( '0', 0, '', 'false', null, array(), 'maybe' ) as $falsy ) {
			$this->assertSame( 0, $t->sanitize( $falsy, array() ), var_export( $falsy, true ) );
		}
		$this->assertTrue( $t->format( '1', array() ) );
		$this->assertFalse( $t->format( '0', array() ) );
		$this->assertFalse( $t->format( '', array() ) );
	}

	public function test_true_false_required_means_ticked_and_default(): void {
		$t = new TrueFalseField();
		$this->assertIsString( $t->validate( 0, $this->f( array( 'required' => true ) ) ) );
		$this->assertTrue( $t->validate( 1, $this->f( array( 'required' => true ) ) ) );
		$this->assertTrue( $t->validate( 0, $this->f() ) );
		$this->assertSame( 1, $t->default_value( array( 'default_on' => true ) ) );
		$this->assertSame( 0, $t->default_value( array() ) );
	}

	/* ---------------- color ---------------- */

	public function test_color(): void {
		$t = new ColorPickerField();
		$this->assertSame( '#aabbcc', ColorPickerField::normalize_hex( '#ABC' ) );
		$this->assertSame( '#1a2b3c', ColorPickerField::normalize_hex( ' #1A2B3C ' ) );
		$this->assertNull( ColorPickerField::normalize_hex( 'red' ) );
		$this->assertNull( ColorPickerField::normalize_hex( '#12' ) );
		$this->assertNull( ColorPickerField::normalize_hex( '#12345g' ) );
		$this->assertSame( '#112233', $t->sanitize( '#123', $this->f() ) );
		$this->assertTrue( $t->validate( '#112233', $this->f() ) );
		$this->assertIsString( $t->validate( 'javascript:1', $this->f() ) );
		$this->assertSame( array( 'red' => 255, 'green' => 0, 'blue' => 128 ), $t->format( '#ff0080', array( 'return_format' => 'array' ) ) );
		$this->assertSame( '#ff0080', $t->format( '#ff0080', array() ) );
		$this->assertSame( '', $t->format( 'junk', array() ) );
	}

	/* ---------------- choices ---------------- */

	private function choice_field( array $over = array() ): array {
		return $over + $this->f( array( 'choices' => "red : Red\nblue : Blue\ngreen : Green", 'return_format' => 'value' ) );
	}

	public function test_select_single(): void {
		$t = new SelectField();
		$f = $this->choice_field();
		$this->assertSame( 'red', $t->sanitize( array( 'red', 'blue' ), $f ), 'single keeps the first' );
		$this->assertSame( '', $t->sanitize( '', $f ) );
		$this->assertTrue( $t->validate( 'red', $f ) );
		$this->assertIsString( $t->validate( 'purple', $f ), 'must be an available choice' );
		$this->assertIsString( $t->validate( '', $this->choice_field( array( 'required' => true ) ) ) );
		$this->assertSame( 'red', $t->format( 'red', $f ) );
		$this->assertSame( 'Red', $t->format( 'red', $this->choice_field( array( 'return_format' => 'label' ) ) ) );
		$this->assertSame( array( 'value' => 'red', 'label' => 'Red' ), $t->format( 'red', $this->choice_field( array( 'return_format' => 'array' ) ) ) );
	}

	public function test_select_multiple(): void {
		$t = new SelectField();
		$f = $this->choice_field( array( 'multiple' => true ) );
		$this->assertSame( array( 'red', 'blue' ), $t->sanitize( array( '', 'red', 'blue', 'red' ), $f ), 'empties and duplicates removed' );
		$this->assertTrue( $t->validate( array( 'red', 'blue' ), $f ) );
		$this->assertIsString( $t->validate( array( 'red', 'purple' ), $f ) );
		$this->assertIsString( $t->validate( array(), $this->choice_field( array( 'multiple' => true, 'required' => true ) ) ) );
		$this->assertSame( array( 'Red', 'Blue' ), $t->format( array( 'red', 'blue' ), $this->choice_field( array( 'multiple' => true, 'return_format' => 'label' ) ) ) );
		$this->assertSame( array(), $t->format( '', $f ) );
	}

	public function test_select_default_value(): void {
		$t = new SelectField();
		$this->assertSame( 'blue', $t->default_value( $this->choice_field( array( 'default_value' => ' blue ' ) ) ) );
		$this->assertSame( array( 'red', 'green' ), $t->default_value( $this->choice_field( array( 'multiple' => true, 'default_value' => "red\ngreen" ) ) ) );
		$this->assertNull( $t->default_value( $this->choice_field() ) );
	}

	public function test_checkbox_is_always_multiple(): void {
		$t = new CheckboxField();
		$f = $this->choice_field();
		$this->assertSame( array( 'red' ), $t->sanitize( 'red', $f ) );
		$this->assertSame( array(), $t->sanitize( array( '' ), $f ) );
		$this->assertSame( array( 'red', 'green' ), $t->format( array( 'red', 'green' ), $f ) );
		$this->assertIsString( $t->validate( array( 'nope' ), $f ) );
	}

	public function test_radio_and_button_group(): void {
		foreach ( array( new RadioField(), new ButtonGroupField() ) as $t ) {
			$f = $this->choice_field();
			$this->assertSame( 'blue', $t->sanitize( 'blue', $f ) );
			$this->assertTrue( $t->validate( 'blue', $f ) );
			$this->assertIsString( $t->validate( 'x', $f ) );
			$this->assertSame( 'Blue', $t->format( 'blue', $this->choice_field( array( 'return_format' => 'label' ) ) ) );
		}
		$this->assertSame( 'button_group', ( new ButtonGroupField() )->type() );
	}

	public function test_empty_choice_list_accepts_anything_that_is_text(): void {
		$t = new SelectField();
		$this->assertTrue( $t->validate( 'whatever', $this->f( array( 'choices' => '' ) ) ) );
	}

	public function test_choice_values_are_stripped_of_markup(): void {
		$this->assertSame( 'red', ( new SelectField() )->sanitize( '<b>red</b>', $this->choice_field() ) );
	}

	/* ---------------- link ---------------- */

	public function test_link(): void {
		$t = new LinkField();
		$v = $t->sanitize( array( 'url' => ' https://a.com ', 'title' => '<i>Go</i>', 'target' => '_blank' ), $this->f() );
		$this->assertSame( array( 'url' => 'https://a.com', 'title' => 'Go', 'target' => '_blank' ), $v );
		$this->assertSame( '', $t->sanitize( array( 'url' => 'https://a.com', 'target' => 'evil' ), $this->f() )['target'] );
		$this->assertIsString( $t->validate( $t->sanitize( array( 'url' => 'javascript:alert(1)' ), $this->f() ), $this->f() ), 'dangerous scheme is rejected' );
		$this->assertTrue( $t->validate( $v, $this->f() ) );
		$this->assertTrue( $t->validate( $t->sanitize( array(), $this->f() ), $this->f() ) );
		$this->assertIsString( $t->validate( $t->sanitize( array(), $this->f() ), $this->f( array( 'required' => true ) ) ) );
		$this->assertSame( '', $t->prepare_save( $t->sanitize( array(), $this->f() ), $this->f() ), 'empty link stores nothing' );
		$this->assertSame( $v, $t->format( $v, $this->f( array( 'return_format' => 'array' ) ) ) );
		$this->assertSame( 'https://a.com', $t->format( $v, $this->f( array( 'return_format' => 'url' ) ) ) );
		$this->assertSame( '', $t->format( '', $this->f( array( 'return_format' => 'url' ) ) ) );
		$this->assertSame( array(), $t->format( '', $this->f() ) );
	}

	/* ---------------- google map ---------------- */

	public function test_google_map(): void {
		$t = new GoogleMapField();
		$f = $this->f( $t->sanitize_settings( array() ) );
		$v = $t->sanitize( array( 'address' => ' <b>Berlin</b> ', 'lat' => '52.52', 'lng' => '13.405', 'zoom' => '99' ), $f );
		$this->assertSame( array( 'address' => 'Berlin', 'lat' => 52.52, 'lng' => 13.405, 'zoom' => 21 ), $v );
		$this->assertTrue( $t->validate( $v, $f ) );
		$this->assertIsString( $t->validate( $t->sanitize( array( 'lat' => '91', 'lng' => '0' ), $f ), $f ), 'latitude range' );
		$this->assertIsString( $t->validate( $t->sanitize( array( 'lat' => '0', 'lng' => '181' ), $f ), $f ), 'longitude range' );
		$this->assertIsString( $t->validate( $t->sanitize( array( 'lat' => '12', 'lng' => '' ), $f ), $f ), 'both coordinates needed' );
		$this->assertIsString( $t->validate( $t->sanitize( array( 'lat' => 'abc', 'lng' => '1' ), $f ), $f ) );
		$this->assertTrue( $t->validate( $t->sanitize( array( 'address' => 'Somewhere' ), $f ), $f ), 'address alone is allowed' );
		$this->assertTrue( $t->validate( $t->sanitize( array(), $f ), $f ) );
		$this->assertIsString( $t->validate( $t->sanitize( array(), $f ), array_merge( $f, array( 'required' => true ) ) ) );
		$this->assertSame( '', $t->prepare_save( $t->sanitize( array(), $f ), $f ) );
		$this->assertSame( array( 'address' => 'Berlin', 'lat' => 52.52, 'lng' => 13.405, 'zoom' => 21 ), $t->format( $v, $f ) );
		$this->assertSame( array(), $t->format( '', $f ) );
	}

	public function test_google_map_settings_are_clamped(): void {
		$s = ( new GoogleMapField() )->sanitize_settings( array( 'center_lat' => 500, 'center_lng' => -500, 'zoom' => 0, 'height' => 5 ) );
		$this->assertSame( array( 90.0, -180.0, 1, 100 ), array( $s['center_lat'], $s['center_lng'], $s['zoom'], $s['height'] ) );
	}

	/* ---------------- dates ---------------- */

	public function test_date_picker(): void {
		$t = new DatePickerField();
		$f = $this->f( $t->sanitize_settings( array( 'storage_format' => 'Ymd', 'return_format' => 'd/m/Y' ) ) );
		$this->assertSame( '20250131', $t->sanitize( '2025-01-31', $f ) );
		$this->assertTrue( $t->validate( '20250131', $f ) );
		$this->assertIsString( $t->validate( $t->sanitize( '2025-02-30', $f ), $f ) );
		$this->assertIsString( $t->validate( $t->sanitize( 'soon', $f ), $f ) );
		$this->assertTrue( $t->validate( '', $f ) );
		$this->assertSame( '31/01/2025', $t->format( '20250131', $f ) );
		$this->assertSame( '', $t->format( '', $f ) );
		$this->assertSame( '20250105', $t->default_value( array_merge( $f, array( 'default_value' => '2025-01-05' ) ) ) );
	}

	public function test_date_picker_bounds(): void {
		$t = new DatePickerField();
		$f = $this->f( $t->sanitize_settings( array( 'min' => '2025-01-10', 'max' => '2025-01-20', 'storage_format' => 'Ymd' ) ) );
		$this->assertSame( '2025-01-10', $f['min'] );
		$this->assertTrue( $t->validate( '20250110', $f ) );
		$this->assertTrue( $t->validate( '20250120', $f ) );
		$this->assertIsString( $t->validate( '20250109', $f ) );
		$this->assertIsString( $t->validate( '20250121', $f ) );
	}

	public function test_invalid_bounds_are_dropped_and_return_format_defaults(): void {
		$s = ( new DatePickerField() )->sanitize_settings( array( 'min' => 'yesterday', 'return_format' => '' ) );
		$this->assertSame( '', $s['min'] );
		$this->assertSame( 'd/m/Y', $s['return_format'] );
		$this->assertSame( 'Ymd', $s['storage_format'], 'unknown/missing storage falls back to the first choice' );
		$bad = ( new DatePickerField() )->sanitize_settings( array( 'storage_format' => 'd.m.y' ) );
		$this->assertSame( 'Ymd', $bad['storage_format'] );
	}

	public function test_datetime_and_time_pickers(): void {
		$dt = new DateTimePickerField();
		$f  = $this->f( $dt->sanitize_settings( array( 'storage_format' => 'Y-m-d H:i:s', 'return_format' => 'Y-m-d H:i' ) ) );
		$this->assertSame( '2025-01-31 09:30:00', $dt->sanitize( '2025-01-31T09:30', $f ) );
		$this->assertTrue( $dt->validate( '2025-01-31 09:30:00', $f ) );
		$this->assertIsString( $dt->validate( $dt->sanitize( '2025-01-31T25:30', $f ), $f ) );
		$this->assertSame( '2025-01-31 09:30', $dt->format( '2025-01-31 09:30:00', $f ) );

		$tp = new TimePickerField();
		$g  = $this->f( $tp->sanitize_settings( array() ) );
		$this->assertSame( '09:30:00', $tp->sanitize( '09:30', $g ) );
		$this->assertSame( '9:30 am', $tp->format( '09:30:00', $g ) );
		$this->assertIsString( $tp->validate( $tp->sanitize( '9am', $g ), $g ) );
	}

	/* ---------------- relational / media settings only (WordPress-dependent behaviour is in the smoke test) ---------------- */

	public function test_post_select_ids_helper_via_sanitize(): void {
		$po = FieldTypeRegistry::instance()->get( 'post_object' );
		$this->assertSame( 12, $po->sanitize( '12', array() ) );
		$this->assertSame( '', $po->sanitize( 'abc', array() ) );
		$this->assertSame( '', $po->sanitize( '-3', array() ) );
		$this->assertSame( array( 1, 2 ), $po->sanitize( array( '1', '2', '2', 'x', '0' ), array( 'multiple' => true ) ) );
		$rel = FieldTypeRegistry::instance()->get( 'relationship' );
		$this->assertSame( array( 5 ), $rel->sanitize( '5', array() ), 'relationship is always a list' );
		$this->assertTrue( $rel->is_empty( array() ) );
		$this->assertFalse( $rel->is_empty( array( 1 ) ) );
	}

	public function test_relationship_min_max_validation_needs_no_database(): void {
		$rel = FieldTypeRegistry::instance()->get( 'relationship' );
		$f   = $this->f( array( 'min' => 2, 'max' => 3 ) );
		$this->assertIsString( $rel->validate( array( 1 ), $f ), 'below minimum' );
		$this->assertIsString( $rel->validate( array( 1, 2, 3, 4 ), $f ), 'above maximum' );
	}

	public function test_relationship_min_max_are_ordered(): void {
		$s = FieldTypeRegistry::instance()->get( 'relationship' )->sanitize_settings( array( 'min' => 5, 'max' => 2 ) );
		$this->assertSame( array( 2, 5 ), array( $s['min'], $s['max'] ) );
	}

	public function test_media_sanitize(): void {
		$img = FieldTypeRegistry::instance()->get( 'image' );
		$this->assertSame( 42, $img->sanitize( '42', array() ) );
		$this->assertSame( '', $img->sanitize( '4x', array() ) );
		$this->assertSame( '', $img->sanitize( '0', array() ) );
		$this->assertSame( '', $img->sanitize( array( 1 ), array() ) );
		$this->assertTrue( $img->is_empty( '' ) );
		$this->assertFalse( $img->is_empty( 7 ) );
		$this->assertIsString( $img->validate( '', $this->f( array( 'required' => true ) ) ) );
	}

	public function test_taxonomy_and_user_sanitize(): void {
		$tax = FieldTypeRegistry::instance()->get( 'taxonomy' );
		$this->assertSame( array( 3, 4 ), $tax->sanitize( array( '3', '4', 'x' ), array( 'field_type' => 'checkbox' ) ) );
		$this->assertSame( 3, $tax->sanitize( array( '3', '4' ), array( 'field_type' => 'radio' ) ) );
		$user = FieldTypeRegistry::instance()->get( 'user' );
		$this->assertSame( 9, $user->sanitize( '9', array() ) );
		$this->assertSame( array( 9 ), $user->sanitize( array( '9' ), array( 'multiple' => true ) ) );
	}

	public function test_multiselect_settings_only_keep_known_choices(): void {
		$t = new class() extends \Nsol\CustomFields\Fields\AbstractField {
			public function type(): string {
				return 'ms';
			}
			public function label(): string {
				return 'MS';
			}
			public function settings_schema(): array {
				return array( array( 'name' => 'pick', 'label' => 'Pick', 'kind' => 'multiselect', 'default' => array(), 'choices' => array( 'a' => 'A', 'b' => 'B' ) ) );
			}
			public function sanitize( $value, array $field ) {
				return $value;
			}
			public function render( array $field, $value ): void {}
		};
		$this->assertSame( array( 'a' ), $t->sanitize_settings( array( 'pick' => array( 'a', 'zzz', 'a', array( 'x' ) ) ) )['pick'] );
		$this->assertSame( array(), $t->sanitize_settings( array( 'pick' => 'a' ) )['pick'] );
	}
}
