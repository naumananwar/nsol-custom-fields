<?php
/**
 * Registers blocks from block.json files.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

use Nsol\CustomFields\Content\Kinds\BlockKind;
use Nsol\CustomFields\Content\LocalRegistry;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Standard block.json fields (name, title, description, category, icon, keywords, supports, parent) are read as usual;
 * the plugin's own settings live under an `nsol` key:
 *
 *   { "name": "acme/hero", "title": "Hero", "icon": "star-filled",
 *     "nsol": { "renderTemplate": "render.php", "mode": "preview", "jsx": false, "usesContext": ["postId"] } }
 *
 * `renderTemplate` is relative to the folder that holds the block.json and must stay inside it.
 */
final class JsonBlockLoader {

	/**
	 * Register every `{dir}/{block}/block.json` (and `{dir}/block.json`) that has an `nsol` key.
	 *
	 * @return int Number of blocks registered.
	 */
	public static function load_directory( string $dir ): int {
		$root = realpath( $dir );
		if ( false === $root || ! is_dir( $root ) ) {
			return 0;
		}
		$files = array_merge( glob( $root . '/block.json' ) ?: array(), glob( $root . '/*/block.json' ) ?: array() );
		$count = 0;
		foreach ( $files as $file ) {
			if ( self::load_file( $file ) ) {
				++$count;
			}
		}
		return $count;
	}

	public static function load_file( string $file ): bool {
		$real = realpath( $file );
		if ( false === $real || ! is_readable( $real ) || filesize( $real ) > 262144 ) {
			return false;
		}
		$json = json_decode( (string) file_get_contents( $real ), true );
		if ( ! is_array( $json ) || ! isset( $json['name'] ) || ! is_string( $json['name'] ) || ! isset( $json['nsol'] ) || ! is_array( $json['nsol'] ) ) {
			return false; // Not one of ours (a regular block.json is left to WordPress).
		}
		$config = self::to_config( $json, dirname( $real ) );
		if ( null === $config ) {
			Logger::warning( 'block.json ignored: invalid name', array( 'file' => $real ) );
			return false;
		}
		$def = LocalRegistry::add( 'blocks', $config, 'json' );
		if ( is_wp_error( $def ) ) {
			Logger::error( 'block.json rejected', array( 'file' => $real, 'error' => $def->get_error_message() ) );
			return false;
		}
		return true;
	}

	/**
	 * Map block.json to a block definition. Pure apart from resolving the template path.
	 *
	 * @param array<string,mixed> $json Decoded block.json.
	 * @param string              $dir  Real path of the folder holding it.
	 * @return array<string,mixed>|null Null when the name is not namespace/name.
	 */
	public static function to_config( array $json, string $dir ): ?array {
		if ( 1 !== preg_match( '#^([a-z][a-z0-9-]*)/([a-z][a-z0-9-]*)$#', (string) $json['name'], $m ) ) {
			return null;
		}
		$nsol     = is_array( $json['nsol'] ?? null ) ? $json['nsol'] : array();
		$supports = is_array( $json['supports'] ?? null ) ? $json['supports'] : array();
		$category = isset( $json['category'] ) && is_string( $json['category'] ) && in_array( $json['category'], BlockKind::CATEGORIES, true ) ? $json['category'] : 'design';
		$icon     = isset( $json['icon'] ) && is_string( $json['icon'] ) ? preg_replace( '/^dashicons-/', '', $json['icon'] ) : 'block-default';

		$template = '';
		if ( isset( $nsol['renderTemplate'] ) && is_string( $nsol['renderTemplate'] ) && TemplateResolver::is_safe_relative( $nsol['renderTemplate'] ) ) {
			$resolved = realpath( $dir . '/' . $nsol['renderTemplate'] );
			if ( false !== $resolved && 0 === strpos( $resolved, $dir . DIRECTORY_SEPARATOR ) ) {
				$template = $resolved;
			}
		}

		return array(
			'name'            => $m[2],
			'namespace'       => $m[1],
			'title'           => isset( $json['title'] ) && is_string( $json['title'] ) ? $json['title'] : $m[2],
			'description'     => isset( $json['description'] ) && is_string( $json['description'] ) ? $json['description'] : '',
			'category'        => $category,
			'icon'            => (string) $icon,
			'keywords'        => implode( ', ', array_filter( (array) ( $json['keywords'] ?? array() ), 'is_string' ) ),
			'render_template' => $template,
			'mode'            => isset( $nsol['mode'] ) && is_string( $nsol['mode'] ) ? $nsol['mode'] : 'preview',
			'jsx'             => ! empty( $nsol['jsx'] ),
			'allowed_blocks'  => implode( ', ', array_filter( (array) ( $nsol['allowedBlocks'] ?? array() ), 'is_string' ) ),
			'uses_context'    => implode( ', ', array_filter( (array) ( $nsol['usesContext'] ?? $json['usesContext'] ?? array( 'postId', 'postType' ) ), 'is_string' ) ),
			'example'         => ! array_key_exists( 'example', $json ) || ! empty( $json['example'] ),
			'align'           => isset( $supports['align'] ) && is_array( $supports['align'] ) ? array_values( array_filter( $supports['align'], 'is_string' ) ) : array(),
			'multiple'        => ! isset( $supports['multiple'] ) || (bool) $supports['multiple'],
			'anchor'          => ! empty( $supports['anchor'] ),
			'custom_class'    => ! isset( $supports['customClassName'] ) || (bool) $supports['customClassName'],
			'parent'          => implode( ', ', array_filter( (array) ( $json['parent'] ?? array() ), 'is_string' ) ),
		);
	}
}
