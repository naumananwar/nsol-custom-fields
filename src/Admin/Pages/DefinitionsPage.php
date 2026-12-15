<?php
/**
 * Post Types, Taxonomies, Options Pages and Blocks screens: mount the generic definitions UI.
 *
 * @package Nsol\CustomFields
 */

namespace Nsol\CustomFields\Admin\Pages;

use Nsol\CustomFields\Admin\Admin;
use Nsol\CustomFields\Content\KindRegistry;
use Nsol\CustomFields\Core\Capabilities;
use Nsol\CustomFields\Core\Logger;

defined( 'ABSPATH' ) || exit;

final class DefinitionsPage {

	public static function render( string $kind_slug ): void {
		if ( ! Capabilities::current_user_can_manage() || null === KindRegistry::get( $kind_slug ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nsol-custom-fields' ), 403 );
		}
		printf( '<div class="wrap nsol-cf"><div id="nsol-cf-definitions" data-kind="%s"><p>%s</p></div>', esc_attr( $kind_slug ), esc_html__( 'Loading…', 'nsol-custom-fields' ) );
		echo '<noscript><p>' . esc_html__( 'This screen needs JavaScript.', 'nsol-custom-fields' ) . '</p></noscript></div>';
	}

	public static function enqueue( string $kind_slug ): void {
		$asset_file = NSOL_CF_PATH . 'build/definitions.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			Logger::error( 'build/definitions.js is missing; run npm run build.' );
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_style( 'nsol-cf-builder', NSOL_CF_URL . 'assets/css/builder.css', array( 'wp-components' ), $asset['version'] );
		wp_enqueue_script( 'nsol-cf-definitions', NSOL_CF_URL . 'build/definitions.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'nsol-cf-definitions', 'nsol-custom-fields' );
		wp_add_inline_script(
			'nsol-cf-definitions',
			'window.nsolCfDefinitions = ' . wp_json_encode(
				array(
					'kind'    => $kind_slug,
					'pageUrl' => admin_url( 'admin.php?page=' . Admin::DEFINITIONS_PREFIX . $kind_slug ),
					'fieldGroupsUrl' => admin_url( 'admin.php?page=' . Admin::FIELD_GROUPS_SLUG ),
				)
			) . ';',
			'before'
		);
	}
}
