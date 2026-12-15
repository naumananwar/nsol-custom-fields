<?php
/**
 * Registry of field types. Types are instantiated lazily.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Fields;

use Nsol\CustomFields\Fields\Types\AccordionField;
use Nsol\CustomFields\Fields\Types\ButtonGroupField;
use Nsol\CustomFields\Fields\Types\CheckboxField;
use Nsol\CustomFields\Fields\Types\ColorPickerField;
use Nsol\CustomFields\Fields\Types\DatePickerField;
use Nsol\CustomFields\Fields\Types\DateTimePickerField;
use Nsol\CustomFields\Fields\Types\EmailField;
use Nsol\CustomFields\Fields\Types\FileField;
use Nsol\CustomFields\Fields\Types\GoogleMapField;
use Nsol\CustomFields\Fields\Types\ImageField;
use Nsol\CustomFields\Fields\Types\LinkField;
use Nsol\CustomFields\Fields\Types\MessageField;
use Nsol\CustomFields\Fields\Types\NumberField;
use Nsol\CustomFields\Fields\Types\OembedField;
use Nsol\CustomFields\Fields\Types\PageLinkField;
use Nsol\CustomFields\Fields\Types\PasswordField;
use Nsol\CustomFields\Fields\Types\PostObjectField;
use Nsol\CustomFields\Fields\Types\RadioField;
use Nsol\CustomFields\Fields\Types\RangeField;
use Nsol\CustomFields\Fields\Types\RelationshipField;
use Nsol\CustomFields\Fields\Types\SelectField;
use Nsol\CustomFields\Fields\Types\TabField;
use Nsol\CustomFields\Fields\Types\TaxonomyField;
use Nsol\CustomFields\Fields\Types\TextField;
use Nsol\CustomFields\Fields\Types\TextareaField;
use Nsol\CustomFields\Fields\Types\TimePickerField;
use Nsol\CustomFields\Fields\Types\TrueFalseField;
use Nsol\CustomFields\Fields\Types\UrlField;
use Nsol\CustomFields\Fields\Types\UserField;
use Nsol\CustomFields\Fields\Types\WysiwygField;
use Nsol\CustomFields\Fields\Types\RepeaterField;
use Nsol\CustomFields\Fields\Types\GroupField;
use Nsol\CustomFields\Fields\Types\GalleryField;
use Nsol\CustomFields\Fields\Types\FlexibleContentField;
use Nsol\CustomFields\Fields\Types\CloneField;

defined( 'ABSPATH' ) || exit;

final class FieldTypeRegistry {

	private static ?FieldTypeRegistry $instance = null;

	/** @var array<string,class-string<AbstractField>> */
	private array $classes = array();

	/** @var array<string,AbstractField> */
	private array $objects = array();

	private bool $filtered = false;

	public static function instance(): FieldTypeRegistry {
		return self::$instance ??= new self();
	}

	/** Fresh registry (tests). */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Built-in types by slug, in the order the builder lists them. Slugs are written out so that no class has to be
	 * loaded just to learn its slug: a class is loaded the first time its type is used. A test checks that every slug
	 * here matches what the class itself reports.
	 *
	 * @var array<string,class-string<AbstractField>>
	 */
	public const BUILT_IN = array(
		'text'             => TextField::class,
		'textarea'         => TextareaField::class,
		'number'           => NumberField::class,
		'range'            => RangeField::class,
		'email'            => EmailField::class,
		'url'              => UrlField::class,
		'password'         => PasswordField::class,
		'image'            => ImageField::class,
		'file'             => FileField::class,
		'wysiwyg'          => WysiwygField::class,
		'oembed'           => OembedField::class,
		'select'           => SelectField::class,
		'checkbox'         => CheckboxField::class,
		'radio'            => RadioField::class,
		'button_group'     => ButtonGroupField::class,
		'true_false'       => TrueFalseField::class,
		'link'             => LinkField::class,
		'post_object'      => PostObjectField::class,
		'page_link'        => PageLinkField::class,
		'relationship'     => RelationshipField::class,
		'taxonomy'         => TaxonomyField::class,
		'user'             => UserField::class,
		'google_map'       => GoogleMapField::class,
		'date_picker'      => DatePickerField::class,
		'date_time_picker' => DateTimePickerField::class,
		'time_picker'      => TimePickerField::class,
		'color_picker'     => ColorPickerField::class,
		'message'          => MessageField::class,
		'accordion'        => AccordionField::class,
		'tab'              => TabField::class,
		'gallery'          => GalleryField::class,
		'group'            => GroupField::class,
		'repeater'         => RepeaterField::class,
		'flexible_content' => FlexibleContentField::class,
		'clone'            => CloneField::class,
	);

	private function __construct() {
		$this->classes = self::BUILT_IN;
	}

	/**
	 * Register a field type class.
	 *
	 * @param class-string<AbstractField> $class Class extending AbstractField.
	 * @throws \InvalidArgumentException When the class is not a field type.
	 */
	public function register( string $class ): void {
		$this->add( $class );
		unset( $this->objects[ ( new $class() )->type() ] );
	}

	/**
	 * Get a type by slug.
	 */
	public function get( string $type ): ?AbstractField {
		$this->apply_filter();
		if ( ! isset( $this->classes[ $type ] ) ) {
			return null;
		}
		return $this->objects[ $type ] ??= new $this->classes[ $type ]();
	}

	public function has( string $type ): bool {
		$this->apply_filter();
		return isset( $this->classes[ $type ] );
	}

	/**
	 * All types, instantiated, in registration order.
	 *
	 * @return array<string,AbstractField>
	 */
	public function all(): array {
		$this->apply_filter();
		$out = array();
		foreach ( array_keys( $this->classes ) as $type ) {
			$out[ $type ] = $this->get( $type ); // Registration order, not the order types happened to be used in.
		}
		return $out;
	}

	private function add( string $class ): void {
		if ( ! is_subclass_of( $class, AbstractField::class ) ) {
			throw new \InvalidArgumentException( sprintf( '%s must extend %s.', $class, AbstractField::class ) );
		}
		$this->classes[ ( new $class() )->type() ] = $class;
	}

	/**
	 * Let other code add types via the `nsol/field_types` filter (once).
	 */
	private function apply_filter(): void {
		if ( $this->filtered || ! function_exists( 'apply_filters' ) ) {
			return;
		}
		$this->filtered = true;
		$extra          = apply_filters( 'nsol/field_types', array() );
		foreach ( is_array( $extra ) ? $extra : array() as $class ) {
			if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, AbstractField::class ) ) {
				$this->add( $class );
			}
		}
	}
}
