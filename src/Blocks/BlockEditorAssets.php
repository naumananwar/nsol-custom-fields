<?php
/**
 * Loads the block editor integration (build/blocks.js) and the field scripts it needs.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Blocks;

use Nsol\CustomFields\Admin\FieldAssets;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class BlockEditorAssets {

	public function init(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		$config = BlockRegistry::editor_config();
		if ( ! $config ) {
			return;
		}
		$asset_file = NSOL_CF_PATH . 'build/blocks.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			Logger::error( 'build/blocks.js is missing; run npm run build.' );
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_style( 'nsol-cf-admin', NSOL_CF_URL . 'assets/css/admin.css', array(), NSOL_CF_VERSION );
		// The field form lives inside the editor, so every kind of widget may be needed.
		FieldAssets::enqueue( array( 'media', 'editor', 'color', 'picker', 'map', 'oembed', 'range', 'tabs', 'accordion', 'gallery' ) );

		wp_enqueue_script( 'nsol-cf-blocks', NSOL_CF_URL . 'build/blocks.js', array_merge( $asset['dependencies'], array( 'nsol-cf-fields' ) ), $asset['version'], true );
		wp_set_script_translations( 'nsol-cf-blocks', 'nsol-custom-fields' );
		wp_add_inline_script( 'nsol-cf-blocks', 'window.nsolCfBlocks = ' . wp_json_encode( array( 'blocks' => $config ) ) . ';', 'before' );
	}
}
