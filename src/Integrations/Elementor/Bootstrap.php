<?php
/**
 * Elementor integration: dynamic tags for the fields.
 *
 * Nothing here loads Elementor classes until Elementor asks for the tags, so the plugin works without Elementor.
 * Needs Elementor 3.5 or later (the `elementor/dynamic_tags/register` hook); Elementor Free is enough, Pro's dynamic
 * content uses the same tags.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

final class Bootstrap {

	public const GROUP = 'nsol';

	/** Class names of the tags, in the order they are offered. */
	public const TAGS = array(
		'TextTag',
		'NumberTag',
		'ColorTag',
		'UrlTag',
		'ImageTag',
		'GalleryTag',
		'RelationshipTag',
		'UserTag',
		'TaxonomyTag',
		'RepeaterTag',
	);

	public static function init(): void {
		add_action( 'elementor/dynamic_tags/register', array( self::class, 'register' ) );
	}

	/**
	 * @param object $manager Elementor's dynamic tags manager.
	 */
	public static function register( $manager ): void {
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'register_group' ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}
		$manager->register_group( self::GROUP, array( 'title' => esc_html__( 'Nsol Custom Fields', 'nsol-custom-fields' ) ) );
		foreach ( self::TAGS as $tag ) {
			$class = __NAMESPACE__ . '\\Tags\\' . $tag;
			$manager->register( new $class() );
		}
	}
}
