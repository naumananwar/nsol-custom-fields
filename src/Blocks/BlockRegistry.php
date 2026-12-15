<?php
/**
 * Registers blocks (defined in the admin, in PHP or in block.json files) with WordPress.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

use Nsol\CustomFields\Content\DefinitionRepository;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Content\Kinds\BlockKind;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class BlockRegistry {

	/** @return array<string,array<string,mixed>> block name (identifier) => definition */
	public static function definitions(): array {
		return ( new DefinitionRepository( KindRegistry::blocks() ) )->active();
	}

	/** Look up an active definition by its full name ("nsol/hero"). */
	public static function by_full_name( string $full_name ): ?array {
		foreach ( self::definitions() as $def ) {
			if ( BlockKind::full_name( $def ) === $full_name ) {
				return $def;
			}
		}
		return null;
	}

	public static function register_all(): void {
		foreach ( self::definitions() as $def ) {
			self::register( $def );
		}
	}

	/**
	 * @param array<string,mixed> $def Definition.
	 */
	public static function register( array $def ): bool {
		$name = BlockKind::full_name( $def );
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			Logger::warning( 'Block not registered: the name is already in use', array( 'block' => $name ) );
			return false;
		}
		$type = register_block_type( $name, self::args( $def ) );
		if ( ! $type ) {
			Logger::error( 'Block registration failed', array( 'block' => $name ) );
			return false;
		}
		return true;
	}

	/**
	 * Arguments for register_block_type(). Pure apart from the render callback closure.
	 *
	 * @param array<string,mixed> $def Normalised definition.
	 * @return array<string,mixed>
	 */
	public static function args( array $def ): array {
		$csv = static fn( string $v ): array => '' === $v ? array() : explode( ', ', $v );

		$supports = array(
			'align'           => $def['align'] ? $def['align'] : false,
			'anchor'          => (bool) $def['anchor'],
			'customClassName' => (bool) $def['custom_class'],
			'multiple'        => (bool) $def['multiple'],
			'html'            => false,
		);
		$args = array(
			'api_version'     => 3,
			'title'           => $def['title'],
			'description'     => $def['description'],
			'category'        => $def['category'],
			'icon'            => $def['icon'],
			'keywords'        => $csv( $def['keywords'] ),
			'supports'        => $supports,
			'attributes'      => array(
				'data' => array( 'type' => 'object', 'default' => array() ),
				'mode' => array( 'type' => 'string', 'default' => $def['mode'] ),
			),
			'uses_context'    => $csv( $def['uses_context'] ),
			'render_callback' => static fn( $attributes, $content = '', $block = null ) => BlockRenderer::render( $def, is_array( $attributes ) ? $attributes : array(), (string) $content, $block ),
		);
		$parent = $csv( $def['parent'] );
		if ( $parent ) {
			$args['parent'] = $parent;
		}
		if ( $def['example'] ) {
			$args['example'] = array( 'attributes' => array( 'data' => array(), 'mode' => 'preview' ) );
		}
		return $args;
	}

	/**
	 * What the editor script needs to know about each block.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function editor_config(): array {
		$out = array();
		foreach ( self::definitions() as $def ) {
			$out[] = array(
				'name'          => BlockKind::full_name( $def ),
				'title'         => $def['title'],
				'mode'          => $def['mode'],
				'jsx'           => (bool) $def['jsx'],
				'allowedBlocks' => '' === $def['allowed_blocks'] ? null : explode( ', ', $def['allowed_blocks'] ),
				'source'        => $def['source'],
			);
		}
		return $out;
	}

	/**
	 * Hide blocks from post types they are restricted to (`allowed_block_types_all` filter).
	 *
	 * @param bool|string[]            $allowed Currently allowed block types.
	 * @param \WP_Block_Editor_Context $context Editor context.
	 * @return bool|string[]
	 */
	public static function filter_allowed( $allowed, $context ) {
		$post_type = isset( $context->post->post_type ) ? (string) $context->post->post_type : '';
		if ( '' === $post_type ) {
			return $allowed;
		}
		$hidden = array();
		foreach ( self::definitions() as $def ) {
			if ( $def['post_types'] && ! in_array( $post_type, $def['post_types'], true ) ) {
				$hidden[] = BlockKind::full_name( $def );
			}
		}
		if ( ! $hidden ) {
			return $allowed;
		}
		if ( true === $allowed ) {
			$allowed = array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() );
		}
		return is_array( $allowed ) ? array_values( array_diff( $allowed, $hidden ) ) : $allowed;
	}
}
