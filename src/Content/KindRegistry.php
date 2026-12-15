<?php
/**
 * The four kinds of content definition.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Content;

use Nsol\CustomFields\Content\Kinds\AbstractKind;
use Nsol\CustomFields\Content\Kinds\BlockKind;
use Nsol\CustomFields\Content\Kinds\OptionsPageKind;
use Nsol\CustomFields\Content\Kinds\PostTypeKind;
use Nsol\CustomFields\Content\Kinds\TaxonomyKind;

defined( 'ABSPATH' ) || exit;

final class KindRegistry {

	/** @var array<string,AbstractKind>|null */
	private static ?array $kinds = null;

	/**
	 * @return array<string,AbstractKind> slug => kind
	 */
	public static function all(): array {
		if ( null === self::$kinds ) {
			self::$kinds = array();
			foreach ( array( new PostTypeKind(), new TaxonomyKind(), new OptionsPageKind(), new BlockKind() ) as $kind ) {
				self::$kinds[ $kind->slug() ] = $kind;
			}
		}
		return self::$kinds;
	}

	public static function get( string $slug ): ?AbstractKind {
		return self::all()[ $slug ] ?? null;
	}

	public static function post_types(): PostTypeKind {
		return self::all()['post-types'];
	}

	public static function taxonomies(): TaxonomyKind {
		return self::all()['taxonomies'];
	}

	public static function options_pages(): OptionsPageKind {
		return self::all()['options-pages'];
	}

	public static function blocks(): BlockKind {
		return self::all()['blocks'];
	}
}
