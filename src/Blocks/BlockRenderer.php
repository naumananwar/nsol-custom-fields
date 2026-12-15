<?php
/**
 * Server-side rendering of blocks.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

use Nsol\CustomFields\Api\Values;
use Nsol\CustomFields\Content\Kinds\BlockKind;
use Nsol\CustomFields\Core\Logger;
use Nsol\CustomFields\Fields\FieldTypeRegistry;
use Nsol\CustomFields\Location\ContextBuilder;
use Nsol\CustomFields\Storage\MemoryBag;
use Nsol\CustomFields\Storage\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * A block is rendered by, in order of preference: the `render_callback` given in PHP, the template named in the
 * definition, or `nsol-blocks/{name}.php` in the child then parent theme. Templates receive:
 *
 *   $block               array: name, id, data, align, className, anchor, mode
 *   $fields              array: every field of the block's field groups, formatted (name => value)
 *   $content             string: inner blocks (when the block allows them)
 *   $is_preview          bool: rendering for the editor
 *   $post_id             int: post being rendered
 *   $context             array: block context requested with "Context to receive"
 *   $wrapper_attributes  string: class/id/style attributes for the root element (escaped)
 *   $block_object        WP_Block|null
 *
 * and can call `Nsol\CustomFields\Api\Values::get( 'field_name' )`, which reads from the current block.
 */
final class BlockRenderer {

	/**
	 * @param array<string,mixed> $def        Block definition.
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Inner blocks HTML.
	 * @param \WP_Block|null      $block      Block instance.
	 */
	public static function render( array $def, array $attributes, string $content = '', $block = null ): string {
		$name       = BlockKind::full_name( $def );
		$data       = is_array( $attributes['data'] ?? null ) ? $attributes['data'] : array();
		$is_preview = BlockContext::is_preview();
		$context    = ( $block instanceof \WP_Block && is_array( $block->context ) ) ? $block->context : array();
		$post_id    = (int) ( $context['postId'] ?? get_the_ID() ?: 0 );
		$post       = $post_id ? get_post( $post_id ) : null;

		$ref   = MemoryBag::create( $data );
		$info  = array(
			'name'      => $name,
			'id'        => 'block_' . substr( md5( wp_json_encode( $attributes ) . $name ), 0, 12 ),
			'data'      => $data,
			'align'     => (string) ( $attributes['align'] ?? '' ),
			'className' => (string) ( $attributes['className'] ?? '' ),
			'anchor'    => (string) ( $attributes['anchor'] ?? '' ),
			'mode'      => (string) ( $attributes['mode'] ?? $def['mode'] ),
		);
		BlockContext::push( $ref, $info, $is_preview, $post_id );

		try {
			$fields = array();
			foreach ( Registry::groups_for_context( ContextBuilder::for_block( $name, $post instanceof \WP_Post ? $post : null ) ) as $group ) {
				foreach ( $group['fields'] as $field ) {
					$type = FieldTypeRegistry::instance()->get( $field['type'] );
					if ( null !== $type && $type->stores_value() ) {
						$fields[ $field['name'] ] = Values::get( $field['name'], $ref );
					}
				}
			}

			$vars = array(
				'block'              => $info,
				'fields'             => $fields,
				'content'            => $content,
				'is_preview'         => $is_preview,
				'post_id'            => $post_id,
				'context'            => $context,
				'wrapper_attributes' => self::wrapper_attributes( $info ),
				'block_object'       => $block,
			);
			return self::output( $def, $vars, $is_preview );
		} catch ( \Throwable $e ) {
			Logger::error( 'Block template failed', array( 'block' => $name, 'error' => $e->getMessage(), 'file' => basename( $e->getFile() ), 'line' => $e->getLine() ) );
			return $is_preview ? '<p class="nsol-block-error">' . esc_html( sprintf( /* translators: %s: error message */ __( 'The block template failed: %s', 'nsol-custom-fields' ), $e->getMessage() ) ) . '</p>' : '';
		} finally {
			BlockContext::pop();
			MemoryBag::release( $ref );
		}
	}

	/**
	 * @param array<string,mixed> $def        Definition.
	 * @param array<string,mixed> $vars       Template variables.
	 * @param bool                $is_preview Editor preview.
	 */
	private static function output( array $def, array $vars, bool $is_preview ): string {
		if ( isset( $def['render_callback'] ) && is_callable( $def['render_callback'] ) ) {
			ob_start();
			$returned = call_user_func( $def['render_callback'], $vars['block'], $vars['content'], $vars['is_preview'], $vars['post_id'], $vars['context'], $vars );
			$echoed   = (string) ob_get_clean();
			return is_string( $returned ) ? $echoed . $returned : $echoed;
		}

		$file = self::locate_template( $def );
		if ( null === $file ) {
			if ( $is_preview || ( function_exists( 'wp_get_current_user' ) && current_user_can( 'edit_posts' ) ) ) {
				/* translators: %s: template path */
				return '<p class="nsol-block-missing">' . esc_html( sprintf( __( 'No template found for this block. Create %s in your theme.', 'nsol-custom-fields' ), self::default_relative( $def ) ) ) . '</p>';
			}
			return '';
		}

		ob_start();
		( static function ( string $__file, array $__vars ): void {
			extract( $__vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract -- documented template variables.
			include $__file;
		} )( $file, $vars );
		return (string) ob_get_clean();
	}

	/** Relative path searched when the definition names none. */
	public static function default_relative( array $def ): string {
		return '' !== $def['render_template'] && TemplateResolver::is_safe_relative( $def['render_template'] ) ? $def['render_template'] : 'nsol-blocks/' . $def['name'] . '.php';
	}

	/**
	 * Absolute template path, or null.
	 *
	 * @param array<string,mixed> $def Definition.
	 */
	public static function locate_template( array $def ): ?string {
		$named = (string) $def['render_template'];
		// Absolute paths can only come from code registrations (the admin form rejects them).
		if ( '' !== $named && '/' === $named[0] && in_array( $def['source'] ?? '', array( 'local', 'json' ), true ) ) {
			return is_file( $named ) ? $named : null;
		}
		$dirs = array_values( array_unique( array_filter( (array) apply_filters( 'nsol/block_template_dirs', array( get_stylesheet_directory(), get_template_directory() ) ) ) ) );
		return TemplateResolver::resolve( self::default_relative( $def ), $dirs );
	}

	/**
	 * Root element attributes (class, id, style) the editor and the front end agree on.
	 *
	 * @param array<string,mixed> $info Block info.
	 */
	private static function wrapper_attributes( array $info ): string {
		if ( function_exists( 'get_block_wrapper_attributes' ) && class_exists( '\WP_Block_Supports' ) && ! empty( \WP_Block_Supports::$block_to_render ) ) {
			return get_block_wrapper_attributes();
		}
		$class = 'wp-block-' . str_replace( '/', '-', $info['name'] ) . ( '' !== $info['className'] ? ' ' . $info['className'] : '' ) . ( '' !== $info['align'] ? ' align' . $info['align'] : '' );
		return 'class="' . esc_attr( $class ) . '"' . ( '' !== $info['anchor'] ? ' id="' . esc_attr( $info['anchor'] ) . '"' : '' );
	}
}
